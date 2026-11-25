<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Databases;
use App\Support\Identity;
use App\Support\NextId;
use App\Support\Offenders;
use App\Support\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Traffic violations, their evidence and outcomes (DFD 5.0), in the Enforcement database
 * (PostgreSQL on the Ubuntu VM). A violation comes from a patrol (roadside stop) or from an accident case.
 */
class ViolationController extends Controller
{
    public const OUTCOME_TYPES = ['Summons issued', 'Warning', 'Vehicle impounded', 'Referred to court'];
    /**
     * Payment of a summons is handled outside RoadSafe, so officers record only what was done (the outcome type).
     * The outcome_status column is kept for the ERD and always stored as 'Pending'.
     */
    public const OUTCOME_STATUS_STORED = 'Pending';
    public const EVIDENCE_TYPES = ['Photo', 'Speed camera reading', 'Breathalyser result', 'Document'];

    public function index(Request $request): View
    {
        $type = $request->query('type');
        $outcome = in_array($request->query('outcome'), [...self::OUTCOME_TYPES, 'none'], true) ? $request->query('outcome') : null;
        $source = in_array($request->query('source'), ['patrol', 'case'], true) ? $request->query('source') : null;
        $search = trim((string) $request->query('q', ''));

        [$data, $error] = Databases::attempt('enforcement', function ($db) use ($type, $outcome, $source, $search) {
            $query = $db->table('traffic_violation as v')
                ->join('violation_type as t', 't.violation_type_id', '=', 'v.violation_type_id')
                ->leftJoin('enforcement_outcome as o', 'o.violation_id', '=', 'v.violation_id')
                ->leftJoin('enforcement_activity as a', 'a.activity_id', '=', 'v.activity_id')
                ->select(['v.violation_id', 'v.violation_date', 'v.case_id', 'v.activity_id', 'v.identity_id',
                    't.violation_name', 'o.outcome_type', 'a.activity_name'])
                ->orderByDesc('v.violation_date');

            if ($type) {
                $query->where('v.violation_type_id', $type);
            }
            if ($outcome === 'none') {
                $query->whereNull('o.outcome_id');
            } elseif ($outcome) {
                $query->where('o.outcome_type', $outcome);
            }
            if ($source === 'patrol') {
                $query->whereNotNull('v.activity_id');
            } elseif ($source === 'case') {
                $query->whereNotNull('v.case_id');
            }
            if ($search !== '') {
                // Names and plates are in the Case database, so match those there first.
                $people = Offenders::matching($search);
                $query->where(fn ($q) => $q->where('v.violation_id', 'ilike', "%{$search}%")
                    ->orWhere('v.case_id', 'ilike', "%{$search}%")
                    ->orWhereIn('v.identity_id', $people)
                    ->orWhere('a.activity_name', 'ilike', "%{$search}%"));
            }

            $violations = $query->paginate(20)->withQueryString();
            Offenders::attach($violations->items());

            return [
                'violations' => $violations,
                'types' => $db->table('violation_type')->orderBy('violation_type_id')->pluck('violation_name', 'violation_type_id'),
            ];
        });

        return view('police.violations.index', compact('data', 'error', 'type', 'outcome', 'source', 'search'));
    }

    public function show(string $violationId): View
    {
        $db = DB::connection('enforcement');
        $violation = $db->table('traffic_violation as v')
            ->join('violation_type as t', 't.violation_type_id', '=', 'v.violation_type_id')
            ->leftJoin('enforcement_activity as a', 'a.activity_id', '=', 'v.activity_id')
            ->where('v.violation_id', $violationId)
            ->first(['v.*', 't.violation_name', 't.description as type_description', 'a.activity_name', 'a.status as activity_status']);
        abort_if(! $violation, 404, "Violation {$violationId} does not exist.");
        Offenders::attach([$violation]);

        $evidence = $db->table('violation_evidence')->where('violation_id', $violationId)->orderBy('uploaded_at')->get();
        $outcomes = $db->table('enforcement_outcome')->where('violation_id', $violationId)->orderBy('outcome_date')->get();

        // The offender and case come from the Case database (MySQL).
        [$offender, $offenderError] = $violation->identity_id || $violation->case_id
            ? Databases::attempt('cases', fn ($c) => [
                'person' => $violation->identity_id ? $c->table('INVOLVED_PERSON as p')
                    ->join('PERSON_ROLE_LOOKUP as r', 'r.person_role_id', '=', 'p.person_role_id')
                    ->where('p.identity_id', $violation->identity_id)
                    ->first(['p.identity_id', 'p.full_name', 'p.contact_info', 'p.vehicle_plate_number_id', 'r.role_name']) : null,
                'case' => $violation->case_id ? $c->table('ACCIDENT_CASE')->where('case_id', $violation->case_id)->first(['case_id', 'case_name']) : null,
            ])
            : [null, null];

        $names = People::names($outcomes->pluck('recorded_by_traffic_police_id'));

        return view('police.violations.show', compact('violation', 'evidence', 'outcomes', 'offender', 'offenderError', 'names'));
    }

    /** A roadside violation recorded during a patrol. */
    public function storeForPatrol(Request $request, string $activityId): RedirectResponse
    {
        $db = DB::connection('enforcement');
        $activity = $db->table('enforcement_activity')->where('activity_id', $activityId)->first();
        abort_if(! $activity, 404);
        if (! in_array($activity->status, ['Ongoing', 'Completed'], true)) {
            return back()->with('error', "Start {$activityId} before recording violations. It is {$activity->status} now.");
        }

        $plate = strtoupper(preg_replace('/\s+/', ' ', trim((string) $request->input('vehicle_plate'))));
        $request->merge(['vehicle_plate' => $plate ?: null,
            'contact_info' => $request->filled('contact_info') ? Identity::normalisePhone($request->input('contact_info')) : null]);
        $cases = DB::connection('cases');
        $knownVehicle = $plate !== '' && $cases->table('INVOLVED_VEHICLE')->where('vehicle_plate_number_id', $plate)->exists();
        $newVehicle = $plate !== '' && ! $knownVehicle;

        $data = $request->validateWithBag('violation', $this->rules($request) + [
            'offender_name' => ['required', 'string', 'min:3', 'max:150', 'regex:'.Identity::NAME_PATTERN],
            'person_role' => ['required', Rule::in(['Driver', 'Rider', 'Pedestrian'])],
            'contact_info' => ['nullable', 'string', 'max:'.Identity::PHONE_MAX, 'regex:'.Identity::PHONE_PATTERN],
            'vehicle_plate' => [Rule::requiredIf($request->input('person_role') !== 'Pedestrian'), 'nullable', 'string', 'max:20', 'regex:/^[A-Z0-9 ]+$/'],
            'vehicle_type_id' => [Rule::requiredIf($newVehicle), 'nullable', Rule::exists('cases.VEHICLE_TYPE_LOOKUP', 'vehicle_type_id')],
            'vehicle_model' => [Rule::requiredIf($newVehicle), 'nullable', 'string', 'max:100'],
            'violation_date' => ['required', 'date', 'after_or_equal:'.Carbon::parse($activity->start_time)->format('Y-m-d H:i'), 'before_or_equal:now'],
        ], [
            'violation_date.after_or_equal' => 'The time must be during the activity, which started '.Carbon::parse($activity->start_time)->format('j M, g:i a').'.',
            'violation_date.before_or_equal' => 'The time cannot be in the future.',
            'offender_name.required' => 'Enter the name of the person stopped, as on their IC or licence.',
            'offender_name.regex' => 'The name can only have letters, spaces and . \' @ / -',
            'contact_info.regex' => 'Enter a mobile number of 10 to 15 digits, for example 012-3456789.',
            'vehicle_plate.required' => 'Enter the plate of the vehicle they were driving or riding.',
            'vehicle_plate.regex' => 'Use letters, numbers and spaces only, e.g. MCD 4821.',
            'vehicle_model.required' => 'This plate is new to RoadSafe, so enter the vehicle model.',
        ] + self::RULE_MESSAGES);

        // Someone stopped on patrol is not in an accident case, so they (and a vehicle RoadSafe has not
        // seen before) are added to the Case database with no case. The violation then points at them.
        $identityId = $cases->transaction(function ($c) use ($data, $newVehicle, $activity, $activityId) {
            if ($newVehicle) {
                $c->table('INVOLVED_VEHICLE')->insert([
                    'vehicle_plate_number_id' => $data['vehicle_plate'],
                    'vehicle_model' => $data['vehicle_model'],
                    'damage_status' => 'None',
                    'vehicle_type_id' => $data['vehicle_type_id'],
                    'case_id' => null,
                ]);
            }
            $id = NextId::for($c, 'INVOLVED_PERSON', 'identity_id', 'PER');
            $c->table('INVOLVED_PERSON')->insert([
                'identity_id' => $id,
                'full_name' => $data['offender_name'],
                'contact_info' => $data['contact_info'] ?? null,
                'description' => 'Stopped during '.Str::lower($activity->activity_type).' '.$activityId,
                'vehicle_plate_number_id' => $data['vehicle_plate'] ?? null,
                'legal_status_id' => $c->table('LEGAL_STATUS_LOOKUP')->where('legal_status_name', 'Under investigation')->value('legal_status_id'),
                'injury_status_id' => $c->table('INJURY_STATUS_LOOKUP')->where('injury_status_name', 'None')->value('injury_status_id'),
                'person_role_id' => $c->table('PERSON_ROLE_LOOKUP')->where('role_name', $data['person_role'])->value('person_role_id'),
                'case_id' => null,
            ]);

            return $id;
        });

        try {
            $violationId = $this->create($db, $data + ['activity_id' => $activityId, 'case_id' => null, 'identity_id' => $identityId]);
        } catch (\Throwable $e) {
            // The two databases are on different servers; undo the person if the violation could not be saved.
            $cases->table('INVOLVED_PERSON')->where('identity_id', $identityId)->delete();
            if ($newVehicle) {
                $cases->table('INVOLVED_VEHICLE')->where('vehicle_plate_number_id', $data['vehicle_plate'])->whereNull('case_id')->delete();
            }
            throw $e;
        }

        return redirect()->route('police.violations.show', $violationId)
            ->with('success', "{$violationId} recorded. Add evidence and the outcome below.");
    }

    /** A violation found while investigating an accident case; the offender is a person in that case. */
    public function storeForCase(Request $request, string $caseId): RedirectResponse
    {
        // The case and the person live in the Case database (MySQL); check both before writing to PostgreSQL.
        $cases = DB::connection('cases');
        abort_unless($cases->table('ACCIDENT_CASE')->where('case_id', $caseId)->exists(), 404);
        abort_unless($cases->table('CASE_ASSIGNMENT')->where('case_id', $caseId)->where('officer_id', $request->user()->user_id)
            ->where('assignment_status', 'Active')->exists(), 403, "Case {$caseId} is assigned to other officers.");

        $data = $request->validateWithBag('caseViolation', $this->rules($request) + [
            'identity_id' => ['required', Rule::exists('cases.INVOLVED_PERSON', 'identity_id')->where('case_id', $caseId)],
            'violation_date' => ['required', 'date', 'before_or_equal:now'],
        ], ['identity_id.exists' => 'Choose a person recorded in this case.'] + self::RULE_MESSAGES);

        $violationId = $this->create(DB::connection('enforcement'), $data + [
            'activity_id' => null, 'case_id' => $caseId,
            'offender_name' => $cases->table('INVOLVED_PERSON')->where('identity_id', $data['identity_id'])->value('full_name'),
        ]);

        return redirect()->route('police.violations.show', $violationId)
            ->with('success', "{$violationId} recorded against case {$caseId}. Add the outcome below.");
    }

    public function addEvidence(Request $request, string $violationId): RedirectResponse
    {
        $db = DB::connection('enforcement');
        abort_unless($db->table('traffic_violation')->where('violation_id', $violationId)->exists(), 404);
        $data = $request->validateWithBag('evidence', [
            'evidence_type' => ['required', Rule::in(self::EVIDENCE_TYPES)],
            'description' => ['nullable', 'string', 'max:500'],
            'file' => CaseController::FILE_RULE,
        ], ['file.max' => 'The file must be 20 MB or smaller.', 'file.mimes' => 'Upload a photo (JPG, PNG, WebP) or a PDF.']);

        $evidenceId = NextId::for($db, 'violation_evidence', 'violation_evidence_id', 'VEV');
        $path = $request->file('file')->storeAs("violations/{$violationId}", $evidenceId.'.'.$request->file('file')->extension(), 'local');

        try {
            $db->table('violation_evidence')->insert([
                'violation_evidence_id' => $evidenceId,
                'violation_id' => $violationId,
                'description' => $data['description'] ?? null,
                'file_path' => $path,
                'evidence_type' => $data['evidence_type'],
                'uploaded_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return back()->with('success', "Evidence {$evidenceId} uploaded.");
    }

    public function evidenceFile(string $violationId, string $evidenceId): StreamedResponse
    {
        $item = DB::connection('enforcement')->table('violation_evidence')
            ->where('violation_id', $violationId)->where('violation_evidence_id', $evidenceId)->first();
        abort_if(! $item || ! Storage::disk('local')->exists($item->file_path), 404, 'This evidence file is not on this server.');

        return Storage::disk('local')->response($item->file_path);
    }

    public function addOutcome(Request $request, string $violationId): RedirectResponse
    {
        $db = DB::connection('enforcement');
        abort_unless($db->table('traffic_violation')->where('violation_id', $violationId)->exists(), 404);
        $data = $request->validateWithBag('outcome', [
            'outcome_type' => ['required', Rule::in(self::OUTCOME_TYPES)],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $outcomeId = NextId::for($db, 'enforcement_outcome', 'outcome_id', 'OUT');
        $db->table('enforcement_outcome')->insert($data + [
            'outcome_id' => $outcomeId,
            'outcome_status' => self::OUTCOME_STATUS_STORED,
            'outcome_date' => now(),
            'recorded_by_traffic_police_id' => $request->user()->user_id,
            'violation_id' => $violationId,
        ]);

        Audit::log('Record outcome', 'Traffic Enforcement', $violationId, $data['outcome_type']);

        return back()->with('success', "Outcome recorded: {$data['outcome_type']}.");
    }

    /** The catch-all offence type: its description must say what the offence was. */
    public const OTHERS = 'Others';

    private function rules(Request $request): array
    {
        $others = DB::connection('enforcement')->table('violation_type')->where('violation_name', self::OTHERS)->value('violation_type_id');

        return [
            'violation_type_id' => ['required', Rule::exists('enforcement.violation_type', 'violation_type_id')],
            'description' => [Rule::requiredIf($others && $request->input('violation_type_id') === $others), 'nullable', 'string', 'max:500'],
        ];
    }

    private const RULE_MESSAGES = ['description.required' => 'Describe the offence: it is required when the offence is Others.'];

    private function create($db, array $data): string
    {
        $id = $db->transaction(function ($db) use ($data) {
            $id = NextId::for($db, 'traffic_violation', 'violation_id', 'VIO');
            $db->table('traffic_violation')->insert([
                'violation_id' => $id,
                'case_id' => $data['case_id'],
                'violation_type_id' => $data['violation_type_id'],
                'identity_id' => $data['identity_id'],
                'activity_id' => $data['activity_id'],
                'violation_date' => Carbon::parse($data['violation_date']),
                'description' => $data['description'] ?? null,
            ]);

            return $id;
        });
        Audit::log('Record violation', 'Traffic Enforcement', $id, $data['offender_name']);

        return $id;
    }
}
