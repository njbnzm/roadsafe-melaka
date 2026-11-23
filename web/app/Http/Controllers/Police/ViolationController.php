<?php

namespace App\Http\Controllers\Police;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Databases;
use App\Support\Identity;
use App\Support\NextId;
use App\Support\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
                    'v.offender_name', 'v.offender_ic', 'v.vehicle_plate', 't.violation_name', 'o.outcome_type', 'a.activity_name'])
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
                $query->where(fn ($q) => $q->where('v.violation_id', 'ilike', "%{$search}%")
                    ->orWhere('v.case_id', 'ilike', "%{$search}%")
                    ->orWhere('v.offender_name', 'ilike', "%{$search}%")
                    ->orWhere('v.offender_ic', 'ilike', "%{$search}%")
                    ->orWhere('v.vehicle_plate', 'ilike', "%{$search}%")
                    ->orWhere('a.activity_name', 'ilike', "%{$search}%"));
            }

            return [
                'violations' => $query->paginate(20)->withQueryString(),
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

        $request->merge(['offender_ic' => Identity::normaliseIc($request->input('offender_ic')) ?: null,
            'vehicle_plate' => strtoupper(trim((string) $request->input('vehicle_plate'))) ?: null]);
        $data = $request->validateWithBag('violation', $this->rules() + [
            'offender_name' => ['required', 'string', 'min:3', 'max:150', 'regex:'.Identity::NAME_PATTERN],
            'vehicle_plate' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9 ]+$/'],
            'violation_date' => ['required', 'date', 'after_or_equal:'.Carbon::parse($activity->start_time)->format('Y-m-d H:i'), 'before_or_equal:now'],
        ], [
            'violation_date.after_or_equal' => 'The time must be during the activity, which started '.Carbon::parse($activity->start_time)->format('j M, g:i a').'.',
            'violation_date.before_or_equal' => 'The time cannot be in the future.',
            'offender_name.required' => 'Enter the name of the person stopped, as on their IC or licence.',
            'offender_name.regex' => 'The name can only have letters, spaces and . \' @ / -',
            'vehicle_plate.regex' => 'Use letters, numbers and spaces only, e.g. MCD 4821.',
        ]);

        $violationId = $this->create($db, $data + ['activity_id' => $activityId, 'case_id' => null, 'identity_id' => null]);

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

        $request->merge(['offender_ic' => Identity::normaliseIc($request->input('offender_ic')) ?: null]);
        $data = $request->validateWithBag('caseViolation', $this->rules() + [
            'identity_id' => ['required', Rule::exists('cases.INVOLVED_PERSON', 'identity_id')->where('case_id', $caseId)],
            'violation_date' => ['required', 'date', 'before_or_equal:now'],
        ], ['identity_id.exists' => 'Choose a person recorded in this case.']);

        $person = $cases->table('INVOLVED_PERSON')->where('identity_id', $data['identity_id'])->first(['full_name', 'vehicle_plate_number_id']);
        $violationId = $this->create(DB::connection('enforcement'), $data + [
            'activity_id' => null, 'case_id' => $caseId,
            'offender_name' => $person->full_name, 'vehicle_plate' => $person->vehicle_plate_number_id,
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

    private function rules(): array
    {
        return [
            'violation_type_id' => ['required', Rule::exists('enforcement.violation_type', 'violation_type_id')],
            'description' => ['nullable', 'string', 'max:500'],
            'offender_ic' => ['nullable', 'string', 'size:14', Identity::icRule()],
        ];
    }

    private function create($db, array $data): string
    {
        $id = $db->transaction(function ($db) use ($data) {
            $id = NextId::for($db, 'traffic_violation', 'violation_id', 'VIO');
            $db->table('traffic_violation')->insert([
                'violation_id' => $id,
                'case_id' => $data['case_id'],
                'violation_type_id' => $data['violation_type_id'],
                'identity_id' => $data['identity_id'],
                'offender_name' => $data['offender_name'],
                'offender_ic' => $data['offender_ic'] ?? null,
                'vehicle_plate' => $data['vehicle_plate'] ?? null,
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
