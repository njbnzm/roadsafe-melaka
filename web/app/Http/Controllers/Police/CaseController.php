<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Databases;
use App\Support\Identity;
use App\Support\NextId;
use App\Support\People;
use App\Support\Referrals;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Accident case management for traffic police (DFD 3.0).
 * The case itself lives in the Case database (MySQL); the page also reads the
 * original report (SQL Server), officer names (User DB), inspections and violations (PostgreSQL).
 */
class CaseController extends Controller
{
    public const OPEN = 'CST0001';
    public const INVESTIGATING = 'CST0002';
    public const PENDING_EVIDENCE = 'CST0003';
    public const CLOSED = 'CST0004';

    public const ROLES_IN_CASE = ['Lead Investigator', 'Assisting Officer'];
    public const DAMAGE = ['None', 'Minor', 'Moderate', 'Severe', 'Written off'];
    public const STATEMENT_TYPES = ['Driver statement', 'Rider statement', 'Passenger statement', 'Victim statement', 'Witness statement'];
    public const FILE_RULE = ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:20480'];
    /** Evidence types that are video recordings; only the public reporter uploads video. */
    public const VIDEO_TYPES = ['CCTV footage', 'Dashcam footage', 'Video'];

    public function index(Request $request): View
    {
        $user = $request->user();
        $status = $request->query('status', 'active');
        $search = trim((string) $request->query('q', ''));

        [$data, $error] = Databases::attempt('cases', function ($db) use ($user, $status, $search) {
            $query = $db->table('ACCIDENT_CASE as c')
                ->join('CASE_STATUS_LOOKUP as s', 's.case_status_id', '=', 'c.case_status_id')
                ->select(['c.case_id', 'c.case_name', 'c.created_date', 'c.updated_date', 'c.closed_date', 'c.location_id', 's.case_status_name']);

            $query->whereIn('c.case_id', $db->table('CASE_ASSIGNMENT')
                ->where('officer_id', $user->user_id)->whereIn('assignment_status', ['Active', 'Completed'])->select('case_id'));
            if ($status === 'active') {
                $query->where('c.case_status_id', '<>', self::CLOSED);
            } elseif ($status !== 'all') {
                $query->where('c.case_status_id', $status);
            }
            if ($search !== '') {
                $query->where(fn ($q) => $q->where('c.case_id', 'like', "%{$search}%")->orWhere('c.case_name', 'like', "%{$search}%"));
            }

            $cases = $query->orderByDesc('c.updated_date')->paginate(15)->withQueryString();

            $leads = $db->table('CASE_ASSIGNMENT')
                ->whereIn('case_id', $cases->pluck('case_id'))
                ->where('role_in_case', 'Lead Investigator')
                ->orderByDesc('assigned_date')
                ->get(['case_id', 'officer_id'])
                ->unique('case_id')
                ->pluck('officer_id', 'case_id');

            return [
                'cases' => $cases,
                'leads' => $leads,
                'statuses' => $db->table('CASE_STATUS_LOOKUP')->orderBy('case_status_id')->pluck('case_status_name', 'case_status_id'),
            ];
        });

        // Location names are in the Report database (SQL Server); officer names in the User database.
        $locationIds = $data ? $data['cases']->pluck('location_id') : collect();
        [$locations] = $locationIds->isEmpty() ? [collect()] : Databases::attempt('reports', fn ($db) => $db->table('ACCIDENT_LOCATION')
            ->whereIn('location_id', $locationIds)->pluck('location_description', 'location_id'), collect());
        $officers = People::names($data ? $data['leads']->values() : []);

        return view('police.cases.index', compact('data', 'error', 'status', 'search', 'locations', 'officers'));
    }

    public function show(string $caseId): View
    {
        $db = DB::connection('cases');
        $case = $db->table('ACCIDENT_CASE as c')
            ->join('CASE_STATUS_LOOKUP as s', 's.case_status_id', '=', 'c.case_status_id')
            ->where('c.case_id', $caseId)
            ->first(['c.*', 's.case_status_name']);
        abort_if(! $case, 404, "Case {$caseId} does not exist.");
        $this->requireOfficerOnCase($db, $caseId);

        $assignments = $db->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->orderBy('assigned_date')->get();
        $logs = $db->table('INVESTIGATION_LOG')->where('case_id', $caseId)->orderByDesc('log_date')->get();
        $evidence = $db->table('CASE_EVIDENCE as e')
            ->join('CASE_EVIDENCE_TYPE_LOOKUP as t', 't.evidence_type_id', '=', 'e.evidence_type_id')
            ->where('e.case_id', $caseId)->orderBy('e.upload_date')->get(['e.*', 't.type_name']);
        $vehicles = $db->table('INVOLVED_VEHICLE as v')
            ->join('VEHICLE_TYPE_LOOKUP as t', 't.vehicle_type_id', '=', 'v.vehicle_type_id')
            ->where('v.case_id', $caseId)->orderBy('v.vehicle_plate_number_id')->get(['v.*', 't.vehicle_type_name']);
        $people = $db->table('INVOLVED_PERSON as p')
            ->join('PERSON_ROLE_LOOKUP as r', 'r.person_role_id', '=', 'p.person_role_id')
            ->join('INJURY_STATUS_LOOKUP as i', 'i.injury_status_id', '=', 'p.injury_status_id')
            ->join('LEGAL_STATUS_LOOKUP as l', 'l.legal_status_id', '=', 'p.legal_status_id')
            ->where('p.case_id', $caseId)->orderBy('p.identity_id')
            ->get(['p.*', 'r.role_name', 'i.injury_status_name', 'l.legal_status_name']);
        $statements = $db->table('CASE_STATEMENT as st')
            ->join('INVOLVED_PERSON as p', 'p.identity_id', '=', 'st.identity_id')
            ->where('p.case_id', $caseId)->orderBy('st.recorded_date')->get(['st.*', 'p.full_name']);

        $lookups = [
            'statuses' => $db->table('CASE_STATUS_LOOKUP')->orderBy('case_status_id')->pluck('case_status_name', 'case_status_id'),
            'evidenceTypes' => $db->table('CASE_EVIDENCE_TYPE_LOOKUP')->whereNotIn('type_name', self::VIDEO_TYPES)
                ->orderBy('evidence_type_id')->pluck('type_name', 'evidence_type_id'),
            'vehicleTypes' => $db->table('VEHICLE_TYPE_LOOKUP')->orderBy('vehicle_type_id')->pluck('vehicle_type_name', 'vehicle_type_id'),
            'legalStatuses' => $db->table('LEGAL_STATUS_LOOKUP')->orderBy('legal_status_id')->pluck('legal_status_name', 'legal_status_id'),
            'injuryStatuses' => $db->table('INJURY_STATUS_LOOKUP')->orderBy('injury_status_id')->pluck('injury_status_name', 'injury_status_id'),
            'personRoles' => $db->table('PERSON_ROLE_LOOKUP')->orderBy('person_role_id')->pluck('role_name', 'person_role_id'),
        ];

        // The original public report and its location (SQL Server).
        [$origin, $originError] = Databases::attempt('reports', fn ($r) => $r->table('ACCIDENT_LOCATION as l')
            ->join('ACCIDENT_REPORT as rp', 'rp.report_id', '=', 'l.report_id')
            ->where('l.location_id', $case->location_id)
            ->first(['l.location_description', 'rp.report_id', 'rp.report_type', 'rp.date_submitted', 'rp.reporter_name',
                'rp.reporter_contact', 'rp.statement', 'rp.latitude', 'rp.longitude']));

        // Road inspections for this case (PostgreSQL, Windows). PostgreSQL table names are lowercase.
        [$inspections, $inspectionsError] = Databases::attempt('inspections', fn ($i) => $i->table('inspection_schedule as s')
            ->leftJoin('hazard_record as h', 'h.schedule_id', '=', 's.schedule_id')
            ->where('s.case_id', $caseId)
            ->groupBy('s.schedule_id')
            ->orderBy('s.inspection_date')
            ->get(['s.*', DB::raw('COUNT(h.hazard_id) as hazards')]), collect());

        // Traffic violations recorded against this case (PostgreSQL, Ubuntu VM).
        [$violations, $violationsError] = Databases::attempt('enforcement', fn ($e) => $e->table('traffic_violation as v')
            ->join('violation_type as t', 't.violation_type_id', '=', 'v.violation_type_id')
            ->leftJoin('enforcement_outcome as o', 'o.violation_id', '=', 'v.violation_id')
            ->where('v.case_id', $caseId)
            ->orderBy('v.violation_date')
            ->get(['v.violation_id', 'v.identity_id', 'v.violation_date', 't.violation_name', 'o.outcome_type']), collect());
        [$violationTypes] = Databases::attempt('enforcement', fn ($e) => $e->table('violation_type')
            ->orderBy('violation_type_id')->pluck('violation_name', 'violation_type_id'), collect());

        Referrals::attach($inspections);
        $names = People::names(collect()
            ->merge($assignments->pluck('officer_id'))->merge($logs->pluck('officer_id'))
            ->merge($evidence->pluck('officer_id'))->merge($statements->pluck('officer_id'))
            ->merge($inspections->pluck('inspector_id'))->merge($inspections->pluck('requested_by'))->filter());

        $assignedIds = $assignments->where('assignment_status', 'Active')->pluck('officer_id');
        [$availableOfficers] = Databases::attempt('users', fn ($u) => $u->table('USERS')
            ->where('role_id', User::ROLE_POLICE)->where('account_status', 'Active')
            ->whereNotIn('user_id', $assignedIds)->orderBy('full_name')->pluck('full_name', 'user_id'), collect());

        $personNames = $people->pluck('full_name', 'identity_id');

        return view('police.cases.show', compact(
            'case', 'assignments', 'logs', 'evidence', 'vehicles', 'people', 'statements', 'lookups',
            'origin', 'originError', 'inspections', 'inspectionsError', 'violations', 'violationsError', 'violationTypes',
            'names', 'availableOfficers', 'personNames',
        ));
    }

    public function updateStatus(Request $request, string $caseId): RedirectResponse
    {
        $db = DB::connection('cases');
        $case = $this->findCase($db, $caseId);
        $data = $request->validate([
            'case_status_id' => ['required', Rule::exists('cases.CASE_STATUS_LOOKUP', 'case_status_id')],
        ]);

        if ($data['case_status_id'] === $case->case_status_id) {
            return back()->with('success', 'The status was already '.$this->statusName($db, $case->case_status_id).'.');
        }

        $closing = $data['case_status_id'] === self::CLOSED;
        $reopening = $case->case_status_id === self::CLOSED;
        $db->transaction(function () use ($db, $caseId, $data, $closing, $reopening) {
            $db->table('ACCIDENT_CASE')->where('case_id', $caseId)->update([
                'case_status_id' => $data['case_status_id'],
                'closed_date' => $closing ? now() : null,
                'updated_date' => now(),
            ]);
            // Closing completes everyone still on the case; reopening brings those same officers back.
            if ($closing) {
                $db->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('assignment_status', 'Active')
                    ->update(['assignment_status' => 'Completed']);
            } elseif ($reopening) {
                $db->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('assignment_status', 'Completed')
                    ->update(['assignment_status' => 'Active']);
            }
        });

        $name = $this->statusName($db, $data['case_status_id']);

        return back()->with('success', match (true) {
            $closing => "Case {$caseId} closed. Officers on it are marked as completed.",
            $reopening => "Case {$caseId} reopened as {$name}. Its officers are active again.",
            default => "Case {$caseId} is now {$name}.",
        });
    }

    public function addLog(Request $request, string $caseId): RedirectResponse
    {
        $db = DB::connection('cases');
        $case = $this->findCase($db, $caseId);
        $data = $request->validateWithBag('log', [
            'findings' => ['required', 'string', 'min:5', 'max:1000'],
        ], ['findings.required' => 'Write what you found before saving.']);

        $moved = false;
        $db->transaction(function () use ($db, $case, $data, $request, &$moved) {
            $db->table('INVESTIGATION_LOG')->insert([
                'log_id' => NextId::for($db, 'INVESTIGATION_LOG', 'log_id', 'LOG'),
                'findings' => $data['findings'],
                'log_date' => now(),
                'case_id' => $case->case_id,
                'officer_id' => $request->user()->user_id,
            ]);
            // The first finding on an open case means the investigation has started.
            $moved = $case->case_status_id === self::OPEN;
            $this->touch($db, $case->case_id, $moved ? self::INVESTIGATING : null);
        });

        return back()->with('success', 'Finding added to the log.'.($moved ? ' The case is now Under Investigation.' : ''));
    }

    /** Adds one or more officers to help on the case. The officer who verified the report stays the lead. */
    public function addOfficer(Request $request, string $caseId): RedirectResponse
    {
        $db = DB::connection('cases');
        $case = $this->findCase($db, $caseId);
        // The dropdown's empty "Choose an officer" option arrives as ''; drop it so "required" catches it.
        $request->merge(['officer_ids' => array_values(array_filter((array) $request->input('officer_ids')))]);
        $data = $request->validateWithBag('officer', [
            'officer_ids' => ['required', 'array', 'min:1'],
            'officer_ids.*' => ['string'],
        ], ['officer_ids.required' => 'Choose an officer to add.']);
        $ids = array_values(array_unique($data['officer_ids']));

        // Officers live in the User database, so check there before writing to the Case database.
        $valid = DB::connection('users')->table('USERS')
            ->whereIn('user_id', $ids)->where('role_id', User::ROLE_POLICE)->where('account_status', 'Active')->count();
        if ($valid !== count($ids)) {
            return back()->withErrors(['officer_ids' => 'Choose active traffic police officers only.'], 'officer');
        }
        $already = $db->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->whereIn('officer_id', $ids)
            ->whereIn('assignment_status', ['Active', 'Completed'])->exists();
        if ($already) {
            return back()->withErrors(['officer_ids' => 'One of those officers is already on this case.'], 'officer');
        }

        $db->transaction(function () use ($db, $case, $ids) {
            foreach ($ids as $officer) {
                $db->table('CASE_ASSIGNMENT')->insert([
                    'case_assignment_id' => NextId::for($db, 'CASE_ASSIGNMENT', 'case_assignment_id', 'ASG'),
                    'role_in_case' => 'Assisting Officer',
                    'assigned_date' => now(),
                    'assignment_status' => $case->case_status_id === self::CLOSED ? 'Completed' : 'Active',
                    'officer_id' => $officer,
                    'case_id' => $case->case_id,
                ]);
            }
            $this->touch($db, $case->case_id);
        });

        $names = People::names($ids)->values()->implode(', ');
        Audit::log('Add officers', 'Accident Case', $caseId, $names);

        return back()->with('success', "Added to the case: {$names}.");
    }

    /**
     * Refers the case to road inspectors (DFD: Accident Hotspot Data to 4.0 Road Inspection).
     * Writes a request to the Inspection database, and the reason to this case's investigation log,
     * where the inspectors read it (see App\Support\Referrals).
     */
    public function referToInspection(Request $request, string $caseId): RedirectResponse
    {
        $cases = DB::connection('cases');
        $case = $this->findCase($cases, $caseId);
        $data = $request->validateWithBag('referral', [
            'location_area' => ['required', 'string', 'min:3', 'max:200'],
            'request_note' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'location_area.required' => 'Say which stretch of road the inspectors should check.',
            'request_note.required' => 'Say what the inspectors should look at.',
            'request_note.min' => 'Describe the road problem in at least 10 characters.',
        ]);

        $inspections = DB::connection('inspections');
        $open = $inspections->table('inspection_schedule')->where('case_id', $caseId)
            ->whereIn('status', ['Requested', 'Scheduled', 'In Progress'])->value('schedule_id');
        if ($open) {
            return back()->with('error', "This case already has an open road inspection ({$open}).");
        }

        $scheduleId = $inspections->transaction(function ($db) use ($caseId, $data) {
            $id = NextId::for($db, 'inspection_schedule', 'schedule_id', 'SCH');
            $db->table('inspection_schedule')->insert([
                'schedule_id' => $id,
                'inspection_date' => now(),
                'location_area' => $data['location_area'],
                'status' => 'Requested',
                'case_id' => $caseId,
                'inspector_id' => null,
            ]);

            return $id;
        });

        $cases->transaction(function () use ($cases, $case, $data, $scheduleId, $request) {
            $cases->table('INVESTIGATION_LOG')->insert([
                'log_id' => NextId::for($cases, 'INVESTIGATION_LOG', 'log_id', 'LOG'),
                'findings' => Referrals::findings($scheduleId, $data['request_note']),
                'log_date' => now(),
                'case_id' => $case->case_id,
                'officer_id' => $request->user()->user_id,
            ]);
            $this->touch($cases, $case->case_id);
        });
        Audit::log('Refer to road inspection', 'Accident Case', $caseId, "Inspection request {$scheduleId}");

        return back()->with('success', "Referred to road inspectors as {$scheduleId}. Their findings will appear in the investigation log.");
    }

    public function removeOfficer(Request $request, string $caseId, string $assignmentId): RedirectResponse
    {
        $db = DB::connection('cases');
        $this->findCase($db, $caseId);
        $assignment = $db->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('case_assignment_id', $assignmentId)->first();
        abort_if(! $assignment, 404);

        $activeCount = $db->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('assignment_status', 'Active')->count();
        if ($assignment->assignment_status === 'Active' && $activeCount <= 1) {
            return back()->with('error', 'A case needs at least one officer. Add another officer before removing this one.');
        }

        $db->table('CASE_ASSIGNMENT')->where('case_assignment_id', $assignmentId)->update(['assignment_status' => 'Reassigned']);
        $this->touch($db, $caseId);

        return back()->with('success', 'Officer taken off the case. The assignment stays in the history as Reassigned.');
    }

    public function addEvidence(Request $request, string $caseId): RedirectResponse
    {
        $db = DB::connection('cases');
        $case = $this->findCase($db, $caseId);
        $data = $request->validateWithBag('evidence', [
            'evidence_type_id' => ['required', Rule::exists('cases.CASE_EVIDENCE_TYPE_LOOKUP', 'evidence_type_id')
                ->whereNotIn('type_name', self::VIDEO_TYPES)],
            'description' => ['nullable', 'string', 'max:500'],
            'file' => self::FILE_RULE,
        ], ['file.max' => 'The file must be 20 MB or smaller.', 'file.mimes' => 'Upload a photo (JPG, PNG, WebP) or a PDF.']);

        $evidenceId = NextId::for($db, 'CASE_EVIDENCE', 'evidence_id', 'EVD');
        $path = $request->file('file')->storeAs("evidence/{$caseId}", $evidenceId.'.'.$request->file('file')->extension(), 'local');

        try {
            $db->transaction(function () use ($db, $case, $data, $request, $evidenceId, $path) {
                $db->table('CASE_EVIDENCE')->insert([
                    'evidence_id' => $evidenceId,
                    'file_path' => $path,
                    'description' => $data['description'] ?? null,
                    'upload_date' => now(),
                    'evidence_stage' => 'Investigation',
                    'report_id' => null,
                    'case_id' => $case->case_id,
                    'officer_id' => $request->user()->user_id,
                    'evidence_type_id' => $data['evidence_type_id'],
                ]);
                $this->touch($db, $case->case_id);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return back()->with('success', "Evidence {$evidenceId} uploaded.");
    }

    public function addVehicle(Request $request, string $caseId): RedirectResponse
    {
        $db = DB::connection('cases');
        $case = $this->findCase($db, $caseId);
        $request->merge(['vehicle_plate_number_id' => strtoupper(preg_replace('/\s+/', ' ', trim((string) $request->input('vehicle_plate_number_id'))))]);
        $data = $request->validateWithBag('vehicle', [
            'vehicle_plate_number_id' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9 ]+$/'],
            'vehicle_model' => ['required', 'string', 'max:100'],
            'damage_status' => ['required', Rule::in(self::DAMAGE)],
            'vehicle_type_id' => ['required', Rule::exists('cases.VEHICLE_TYPE_LOOKUP', 'vehicle_type_id')],
        ], ['vehicle_plate_number_id.regex' => 'Use letters, numbers and spaces only, for example MCD 4821.']);

        // The ERD makes the plate the key, so a plate can only be in one case. A vehicle stopped
        // on patrol has no case yet, so it is moved into this one with the details given here.
        $existing = $db->table('INVOLVED_VEHICLE')->where('vehicle_plate_number_id', $data['vehicle_plate_number_id'])->first(['case_id']);
        if ($existing && $existing->case_id) {
            return back()->withInput()->withErrors(['vehicle_plate_number_id' => "{$data['vehicle_plate_number_id']} is already recorded in case {$existing->case_id}."], 'vehicle');
        }

        $db->transaction(function () use ($db, $case, $data, $existing) {
            $existing
                ? $db->table('INVOLVED_VEHICLE')->where('vehicle_plate_number_id', $data['vehicle_plate_number_id'])->update($data + ['case_id' => $case->case_id])
                : $db->table('INVOLVED_VEHICLE')->insert($data + ['case_id' => $case->case_id]);
            $this->touch($db, $case->case_id);
        });

        return back()->with('success', "Vehicle {$data['vehicle_plate_number_id']} added.");
    }

    public function addPerson(Request $request, string $caseId): RedirectResponse
    {
        $db = DB::connection('cases');
        $case = $this->findCase($db, $caseId);
        $request->merge(['ic_number' => $request->filled('ic_number') ? Identity::normaliseIc($request->input('ic_number')) : null]);
        $data = $request->validateWithBag('person', [
            'full_name' => ['required', 'string', 'max:150'],
            'ic_number' => ['nullable', 'string', 'size:14', Identity::icRule()],
            'contact_info' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:500'],
            'person_role_id' => ['required', Rule::exists('cases.PERSON_ROLE_LOOKUP', 'person_role_id')],
            'injury_status_id' => ['required', Rule::exists('cases.INJURY_STATUS_LOOKUP', 'injury_status_id')],
            'legal_status_id' => ['required', Rule::exists('cases.LEGAL_STATUS_LOOKUP', 'legal_status_id')],
            'vehicle_plate_number_id' => ['nullable', Rule::exists('cases.INVOLVED_VEHICLE', 'vehicle_plate_number_id')->where('case_id', $caseId)],
        ], [
            'vehicle_plate_number_id.exists' => 'Choose a vehicle that is recorded in this case.',
            'ic_number.size' => 'Enter the IC number as 12 digits, for example 900101-04-5123.',
        ]);

        $identityId = NextId::for($db, 'INVOLVED_PERSON', 'identity_id', 'PER');
        $db->transaction(function () use ($db, $case, $data, $identityId) {
            $db->table('INVOLVED_PERSON')->insert($data + ['identity_id' => $identityId, 'case_id' => $case->case_id]);
            $this->touch($db, $case->case_id);
        });

        return back()->with('success', "{$data['full_name']} added as {$identityId}.");
    }

    public function updatePerson(Request $request, string $caseId, string $identityId): RedirectResponse
    {
        $db = DB::connection('cases');
        $this->findCase($db, $caseId);
        abort_unless($db->table('INVOLVED_PERSON')->where('case_id', $caseId)->where('identity_id', $identityId)->exists(), 404);
        // Each person has their own edit dialog; edited_id tells the page which one to reopen if this fails.
        $request->merge(['ic_number' => $request->filled('ic_number') ? Identity::normaliseIc($request->input('ic_number')) : null]);
        $data = $request->validateWithBag('editPerson', [
            'ic_number' => ['nullable', 'string', 'size:14', Identity::icRule()],
            'contact_info' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:500'],
            'legal_status_id' => ['required', Rule::exists('cases.LEGAL_STATUS_LOOKUP', 'legal_status_id')],
            'injury_status_id' => ['required', Rule::exists('cases.INJURY_STATUS_LOOKUP', 'injury_status_id')],
        ], ['ic_number.size' => 'Enter the IC number as 12 digits, for example 900101-04-5123.']);

        $db->table('INVOLVED_PERSON')->where('identity_id', $identityId)->update($data);
        $this->touch($db, $caseId);
        $name = $db->table('INVOLVED_PERSON')->where('identity_id', $identityId)->value('full_name');

        return back()->with('success', "{$name}'s details saved.");
    }

    public function addStatement(Request $request, string $caseId): RedirectResponse
    {
        $db = DB::connection('cases');
        $this->findCase($db, $caseId);
        $data = $request->validateWithBag('statement', [
            'identity_id' => ['required', Rule::exists('cases.INVOLVED_PERSON', 'identity_id')->where('case_id', $caseId)],
            'statement_type' => ['required', Rule::in(self::STATEMENT_TYPES)],
            'file' => self::FILE_RULE,
        ], ['identity_id.exists' => 'Choose a person recorded in this case.', 'file.max' => 'The file must be 20 MB or smaller.']);

        $statementId = NextId::for($db, 'CASE_STATEMENT', 'case_statement_id', 'STM');
        $path = $request->file('file')->storeAs("statements/{$caseId}", $statementId.'.'.$request->file('file')->extension(), 'local');

        try {
            $db->transaction(function () use ($db, $caseId, $data, $request, $statementId, $path) {
                $db->table('CASE_STATEMENT')->insert([
                    'case_statement_id' => $statementId,
                    'file_path' => $path,
                    'recorded_date' => now(),
                    'statement_type' => $data['statement_type'],
                    'identity_id' => $data['identity_id'],
                    'officer_id' => $request->user()->user_id,
                ]);
                $this->touch($db, $caseId);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return back()->with('success', "Statement {$statementId} recorded.");
    }

    public function statementFile(string $caseId, string $statementId): StreamedResponse
    {
        $this->requireOfficerOnCase(DB::connection('cases'), $caseId);
        $item = DB::connection('cases')->table('CASE_STATEMENT as st')
            ->join('INVOLVED_PERSON as p', 'p.identity_id', '=', 'st.identity_id')
            ->where('p.case_id', $caseId)->where('st.case_statement_id', $statementId)->first(['st.file_path']);
        abort_if(! $item || ! Storage::disk('local')->exists($item->file_path), 404, 'This statement file is not on this server.');

        return Storage::disk('local')->response($item->file_path);
    }

    private function findCase(ConnectionInterface $db, string $caseId): object
    {
        $case = $db->table('ACCIDENT_CASE')->where('case_id', $caseId)->first();
        abort_if(! $case, 404, "Case {$caseId} does not exist.");
        $this->requireOfficerOnCase($db, $caseId);

        return $case;
    }

    /**
     * A case is open only to the officers assigned to it, now or before it closed.
     * Officers taken off a case (Reassigned) lose access, and others cannot read or write to it.
     */
    private function requireOfficerOnCase(ConnectionInterface $db, string $caseId): void
    {
        $onCase = $db->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('officer_id', auth()->id())
            ->whereIn('assignment_status', ['Active', 'Completed'])->exists();
        abort_unless($onCase, 403, "Case {$caseId} is assigned to other officers. Ask its lead investigator to add you if you need it.");
    }

    private function touch(ConnectionInterface $db, string $caseId, ?string $status = null): void
    {
        $db->table('ACCIDENT_CASE')->where('case_id', $caseId)
            ->update(['updated_date' => now()] + ($status ? ['case_status_id' => $status] : []));
    }

    private function statusName(ConnectionInterface $db, string $statusId): string
    {
        return (string) $db->table('CASE_STATUS_LOOKUP')->where('case_status_id', $statusId)->value('case_status_name');
    }
}
