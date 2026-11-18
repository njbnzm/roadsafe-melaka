<?php

namespace App\Http\Controllers\It;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Databases;
use App\Support\NextId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * IT officer's account management (DFD 1.0 User Management), in the User database (MySQL, Exabytes).
 */
class UserController extends Controller
{
    public const EMPLOYMENT = ['Active', 'On Leave', 'Inactive'];
    public const STATUSES = ['Active', 'Pending', 'Suspended'];

    public function index(Request $request): View
    {
        $role = array_key_exists($request->query('role'), User::ROLE_LABELS) ? $request->query('role') : null;
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : null;
        $search = trim((string) $request->query('q', ''));

        [$users, $error] = Databases::attempt('users', function ($db) use ($role, $status, $search) {
            $query = $db->table('USERS as u')
                ->join('ROLE as r', 'r.role_id', '=', 'u.role_id')
                ->leftJoin('STAFF as s', 's.user_id', '=', 'u.user_id')
                ->leftJoin('ORGANIZATION as o', 'o.organization_id', '=', 's.organization_id')
                ->select(['u.user_id', 'u.full_name', 'u.email', 'u.phone_number', 'u.account_status', 'u.created_at',
                    'r.role_name', 's.job_title', 'o.organization_name'])
                ->orderBy('u.user_id');

            if ($role) {
                $query->where('u.role_id', $role);
            }
            if ($status) {
                $query->where('u.account_status', $status);
            }
            if ($search !== '') {
                $query->where(fn ($q) => $q->where('u.full_name', 'like', "%{$search}%")
                    ->orWhere('u.email', 'like', "%{$search}%")
                    ->orWhere('u.user_id', 'like', "%{$search}%"));
            }

            return $query->paginate(20)->withQueryString();
        });

        return view('it.users', compact('users', 'error', 'role', 'status', 'search'));
    }

    public function create(): View
    {
        return view('it.user-form', ['user' => null, 'staff' => null, 'organizations' => $this->organizations()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + [
            'email' => ['required', 'email', 'max:150', 'unique:users.USERS,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], $this->messages());

        $db = DB::connection('users');
        $userId = $db->transaction(function ($db) use ($data) {
            $id = NextId::for($db, 'USERS', 'user_id', 'USR');
            User::create([
                'user_id' => $id,
                'full_name' => $data['full_name'],
                'email' => strtolower($data['email']),
                'password' => $data['password'],
                'phone_number' => $data['phone_number'] ?? null,
                'account_status' => 'Active',
                'created_at' => now(),
                'role_id' => $data['role_id'],
            ]);
            $this->saveStaff($db, $id, $data);

            return $id;
        });

        return redirect()->route('it.users.show', $userId)
            ->with('success', "{$userId} created. Give {$data['full_name']} the password you set, and ask them to keep it private.");
    }

    public function show(string $userId): View
    {
        $user = User::findOrFail($userId);
        $staff = DB::connection('users')->table('STAFF')->where('user_id', $userId)->first();

        return view('it.user-form', [
            'user' => $user,
            'staff' => $staff,
            'organizations' => $this->organizations(),
            'activity' => $this->activity($user),
        ]);
    }

    public function update(Request $request, string $userId): RedirectResponse
    {
        $user = User::findOrFail($userId);
        $data = $request->validate($this->rules() + [
            'email' => ['required', 'email', 'max:150', Rule::unique('users.USERS', 'email')->ignore($userId, 'user_id')],
        ], $this->messages());

        if ($user->role_id !== $data['role_id'] && ($problem = $this->wouldLoseAccess($request, $user))) {
            return back()->withInput()->withErrors(['role_id' => $problem]);
        }

        DB::connection('users')->transaction(function ($db) use ($user, $data) {
            $user->update([
                'full_name' => $data['full_name'],
                'email' => strtolower($data['email']),
                'phone_number' => $data['phone_number'] ?? null,
                'role_id' => $data['role_id'],
            ]);
            $this->saveStaff($db, $user->user_id, $data);
        });

        return back()->with('success', "{$userId} saved.");
    }

    public function updateStatus(Request $request, string $userId): RedirectResponse
    {
        $user = User::findOrFail($userId);
        $data = $request->validate(['account_status' => ['required', Rule::in(['Active', 'Suspended'])]]);

        if ($data['account_status'] === 'Suspended' && ($problem = $this->wouldLoseAccess($request, $user))) {
            return back()->with('error', $problem);
        }

        // Clearing the remember-me token ends "keep me signed in" on every device.
        $user->forceFill(['account_status' => $data['account_status'], 'remember_token' => null])->save();

        return back()->with('success', $data['account_status'] === 'Suspended'
            ? "{$user->full_name} is suspended and is signed out on their next click."
            : "{$user->full_name} can sign in again.");
    }

    public function resetPassword(Request $request, string $userId): RedirectResponse
    {
        $user = User::findOrFail($userId);
        $request->validateWithBag('password', ['password' => ['required', 'confirmed', Password::min(8)]]);

        $user->forceFill(['password' => Hash::make($request->input('password')), 'remember_token' => null])->save();

        return back()->with('success', "Password for {$user->full_name} changed. Give it to them in person or by phone, not by email.");
    }

    private function rules(): array
    {
        $staffRule = fn () => Rule::requiredIf(fn () => request('role_id') !== User::ROLE_PUBLIC);

        return [
            'full_name' => ['required', 'string', 'max:150'],
            'phone_number' => ['nullable', 'string', 'max:20', 'regex:/^0\d{1,2}-?\d{3,4}\s?\d{4}$/'],
            'role_id' => ['required', Rule::in(array_keys(User::ROLE_LABELS))],
            'job_title' => [$staffRule(), 'nullable', 'string', 'max:100'],
            'organization_id' => [$staffRule(), 'nullable', Rule::exists('users.ORGANIZATION', 'organization_id')],
            'employment_status' => ['nullable', Rule::in(self::EMPLOYMENT)],   // defaults to Active
        ];
    }

    private function messages(): array
    {
        return [
            'email.unique' => 'Another account already uses this email.',
            'phone_number.regex' => 'Enter a Malaysian phone number, for example 012-345 6789.',
            'job_title.required' => 'Staff accounts need a job title.',
            'organization_id.required' => 'Choose the agency this person works for.',
        ];
    }

    /** Staff rows exist only for police, inspectors and IT officers. */
    private function saveStaff($db, string $userId, array $data): void
    {
        if ($data['role_id'] === User::ROLE_PUBLIC) {
            $db->table('STAFF')->where('user_id', $userId)->delete();

            return;
        }
        $db->table('STAFF')->updateOrInsert(['user_id' => $userId], [
            'job_title' => $data['job_title'],
            'organization_id' => $data['organization_id'],
            'employment_status' => $data['employment_status'] ?? 'Active',
        ]);
    }

    /** Stops an IT officer locking themselves, or everyone, out of user management. */
    private function wouldLoseAccess(Request $request, User $user): ?string
    {
        if ($user->role_id !== User::ROLE_IT) {
            return null;
        }
        if ($user->user_id === $request->user()->user_id) {
            return 'You cannot remove your own IT officer access. Ask another IT officer to do it.';
        }
        $otherActiveIt = User::where('role_id', User::ROLE_IT)->where('account_status', 'Active')
            ->where('user_id', '<>', $user->user_id)->count();

        return $otherActiveIt === 0 ? 'This is the last active IT officer. Make someone else an IT officer first.' : null;
    }

    private function organizations()
    {
        return DB::connection('users')->table('ORGANIZATION')->orderBy('organization_name')->pluck('organization_name', 'organization_id');
    }

    /**
     * What this person has done in the other members' databases. Each line reads one database,
     * so this panel is a small demonstration of the integration.
     */
    private function activity(User $user): array
    {
        $id = $user->user_id;

        return match ($user->roleKey()) {
            'public' => [
                'Reports sent (SQL Server)' => Databases::attempt('reports', fn ($db) => $db->table('ACCIDENT_REPORT')->where('user_id', $id)->count()),
            ],
            'police' => [
                'Active case assignments (MySQL)' => Databases::attempt('cases', fn ($db) => $db->table('CASE_ASSIGNMENT')
                    ->where('officer_id', $id)->where('assignment_status', 'Active')->count()),
                'Investigation log entries (MySQL)' => Databases::attempt('cases', fn ($db) => $db->table('INVESTIGATION_LOG')->where('officer_id', $id)->count()),
                'Patrols and roadblocks (PostgreSQL, Ubuntu)' => Databases::attempt('enforcement', fn ($db) => $db->table('enforcement_assignment')
                    ->where('traffic_police_id', $id)->count()),
            ],
            'inspector' => [
                'Inspections (PostgreSQL)' => Databases::attempt('inspections', fn ($db) => $db->table('inspection_schedule')->where('inspector_id', $id)->count()),
                'Repair orders raised (PostgreSQL)' => Databases::attempt('inspections', fn ($db) => $db->table('corrective_action')->where('user_id', $id)->count()),
            ],
            default => [],
        };
    }
}
