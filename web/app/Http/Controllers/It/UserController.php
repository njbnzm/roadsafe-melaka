<?php

namespace App\Http\Controllers\It;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Databases;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * IT officer's list of accounts (DFD 1.0 User Management).
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $role = array_key_exists($request->query('role'), User::ROLE_LABELS) ? $request->query('role') : null;
        $search = trim((string) $request->query('q', ''));

        [$users, $error] = Databases::attempt('users', function ($db) use ($role, $search) {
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
            if ($search !== '') {
                $query->where(fn ($q) => $q->where('u.full_name', 'like', "%{$search}%")
                    ->orWhere('u.email', 'like', "%{$search}%")
                    ->orWhere('u.user_id', 'like', "%{$search}%"));
            }

            return $query->paginate(20)->withQueryString();
        });

        return view('it.users', compact('users', 'error', 'role', 'search'));
    }
}
