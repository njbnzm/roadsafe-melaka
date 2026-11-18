<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\NextId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'That email and password do not match an account.']);
        }

        $user = Auth::user();
        if ($user->account_status !== 'Active') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withInput($request->only('email'))->withErrors([
                'email' => $user->account_status === 'Suspended'
                    ? 'This account is suspended. Contact the RoadSafe IT officer to restore it.'
                    : 'This account is waiting for approval by the RoadSafe IT officer.',
            ]);
        }

        $request->session()->regenerate();

        // Go back to the page that asked for sign-in, but only if this role may open it.
        // A guest who clicked "Report an accident" and then signs in as police lands on the police portal instead.
        $intended = $request->session()->pull('url.intended');
        if ($intended && $this->roleCanOpen($user, $intended)) {
            return redirect()->to($intended);
        }

        return redirect()->route($user->homeRoute());
    }

    private function roleCanOpen(User $user, string $url): bool
    {
        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        $areas = [
            'police' => ['/police'],
            'inspector' => ['/inspector'],
            'it' => ['/it'],
            'public' => ['/reports', '/my-reports'],
        ];

        foreach ($areas[$user->roleKey()] ?? [] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    /** Public sign-up. Staff accounts are created by the IT officer, not here. */
    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users.USERS,email'],
            'phone_number' => ['required', 'string', 'max:20', 'regex:/^0\d{1,2}-?\d{3,4}\s?\d{4}$/'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'email.unique' => 'An account with this email already exists. Sign in instead.',
            'phone_number.regex' => 'Enter a Malaysian phone number, for example 012-345 6789.',
        ]);

        $user = DB::connection('users')->transaction(function ($db) use ($data) {
            return User::create([
                'user_id' => NextId::for($db, 'USERS', 'user_id', 'USR'),
                'full_name' => $data['full_name'],
                'email' => strtolower($data['email']),
                'password' => $data['password'],
                'phone_number' => $data['phone_number'],
                'account_status' => 'Active',
                'created_at' => now(),
                'role_id' => User::ROLE_PUBLIC,
            ]);
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('reports.create')
            ->with('success', 'Account created. You can report an accident now.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
