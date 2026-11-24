<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\Identity;
use App\Support\NextId;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AuthController extends Controller
{
    /** Sign in and sign up share one page; the tab shown follows the address (/login or /register). */
    public function showLogin(): View
    {
        return view('auth.access', ['tab' => 'login']);
    }

    /** Sign in with either an email address or a MyKad number. */
    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:255'],
        ], ['login.required' => 'Enter your email or IC number.']);

        $login = trim($data['login']);
        $ic = Identity::normaliseIc($login);
        $field = preg_match(Identity::IC_PATTERN, $ic) ? 'ic_number' : (str_contains($login, '@') ? 'email' : null);

        if (! $field) {
            return back()->withInput($request->only('login', 'remember'))
                ->withErrors(['login' => 'Enter an email address, or a 12-digit IC number such as 900101-04-5123.']);
        }

        $credentials = [$field => $field === 'ic_number' ? $ic : strtolower($login), 'password' => $data['password']];
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            Audit::log('Failed sign-in', 'User Management', null, 'Wrong password or unknown account for '.$login);

            return back()->withInput($request->only('login', 'remember'))
                ->withErrors(['login' => 'That email or IC number and password do not match an account.']);
        }

        $user = Auth::user();
        if ($user->account_status !== 'Active') {
            Audit::log('Blocked sign-in', 'User Management', $user->user_id, "Account is {$user->account_status}", $user->user_id);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withInput($request->only('login'))->withErrors([
                'login' => $user->account_status === 'Suspended'
                    ? 'This account is suspended. Contact the RoadSafe IT officer to restore it.'
                    : 'This account is waiting for approval by the RoadSafe IT officer.',
            ]);
        }

        $request->session()->regenerate();
        Audit::log('Sign in', 'User Management', $user->user_id, 'Signed in with '.($field === 'ic_number' ? 'IC number' : 'email'));

        // Go back to the page that asked for sign-in, but only if this role may open it.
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
        return view('auth.access', ['tab' => 'register']);
    }

    /** Public sign-up. Staff accounts are created by the IT officer, not here. */
    public function register(Request $request): RedirectResponse
    {
        $request->merge([
            'ic_number' => Identity::normaliseIc($request->input('ic_number')),
            'email' => strtolower(trim((string) $request->input('email'))),
            'phone_number' => Identity::normalisePhone($request->input('phone_number')),
        ]);

        $data = $request->validate([
            'full_name' => ['required', 'string', 'min:3', 'max:150', 'regex:'.Identity::NAME_PATTERN],
            'ic_number' => ['required', 'string', 'size:14', Identity::icRule(), 'unique:users.USERS,ic_number'],
            'email' => ['required', 'string', 'max:150', 'email:rfc,dns', Identity::emailDomainRule(), 'unique:users.USERS,email'],
            'phone_number' => ['required', 'string', 'max:12', 'regex:'.Identity::PHONE_PATTERN],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ], [
            'full_name.regex' => 'Use letters only in your name. Spaces and . \' / - @ are fine, e.g. Ahmad bin Ali or Rajesh a/l Kumar.',
            'full_name.min' => 'Enter your full name as on your IC.',
            'ic_number.size' => 'Enter the IC number as 12 digits, for example 900101-04-5123.',
            'ic_number.unique' => 'An account with this IC number already exists. Sign in instead.',
            'email.email' => 'Enter a real email address. We send a link to it to confirm it is yours.',
            'email.unique' => 'An account with this email already exists. Sign in instead.',
            'phone_number.regex' => 'Enter a Malaysian mobile number, for example 012-3456789.',
            'password.max' => 'The password can be at most 72 characters.',
        ]);

        $user = DB::connection('users')->transaction(function ($db) use ($data) {
            return User::create([
                'user_id' => NextId::for($db, 'USERS', 'user_id', 'USR'),
                'full_name' => preg_replace('/\s+/', ' ', trim($data['full_name'])),
                'ic_number' => $data['ic_number'],
                'email' => $data['email'],
                'password' => $data['password'],
                'phone_number' => $data['phone_number'],
                'account_status' => 'Active',
                'created_at' => now(),
                'role_id' => User::ROLE_PUBLIC,
            ]);
        });

        Auth::login($user);
        $request->session()->regenerate();
        Audit::log('Sign up', 'User Management', $user->user_id, 'Public account created');
        event(new Registered($user));   // sends the verification email

        return redirect()->route('verification.notice');
    }

    public function verifyNotice(Request $request): View|RedirectResponse
    {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->route($request->user()->homeRoute())
            : view('auth.verify-email');
    }

    public function verifyEmail(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();
        Audit::log('Verify email', 'User Management', $request->user()->user_id, 'Email address confirmed');

        return redirect()->route('reports.create')->with('success', 'Email confirmed. You can report an accident now.');
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        $request->user()->sendEmailVerificationNotification();

        return back()->with('success', 'A new link is on its way to '.$request->user()->email.'.');
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($id = Auth::id()) {
            Audit::log('Sign out', 'User Management', $id, 'Signed out');
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
