@php
    $loginTab = $tab === 'login';
    $req = '<span class="text-rs-red" aria-hidden="true">*</span>';
@endphp
<x-layouts.public :title="$loginTab ? 'Sign in' : 'Create account'">
    {{-- Sign in and sign up share one card. The switch swaps forms in place (and the address, so reloads and links keep the tab). --}}
    <div class="bg-rs-navy px-4 py-10 sm:py-14">
        <div class="mx-auto grid max-w-4xl overflow-hidden rounded-[14px] bg-white shadow-[0_20px_50px_rgba(0,0,0,0.35)] md:grid-cols-[2fr_3fr]" data-auth>
            <aside class="flex flex-col items-center justify-center gap-3 bg-[#0d1d36] px-8 py-7 text-center md:py-10 text-white">
                <img src="{{ asset('images/logo-mark.svg') }}" alt="" width="64" height="64" class="size-16">
                <div data-auth-intro="login" @if (! $loginTab) hidden @endif>
                    <h1 class="text-2xl font-bold">Secure access</h1>
                    <p class="mt-2 text-sm text-[#d5deeb]">Sign in to report accidents, or to open your RoadSafe portal.</p>
                </div>
                <div data-auth-intro="register" @if ($loginTab) hidden @endif>
                    <h1 class="text-2xl font-bold">Join RoadSafe</h1>
                    <p class="mt-2 text-sm text-[#d5deeb]">Create an account to report accidents in Melaka and follow what happens next.</p>
                </div>
                <div class="lane-line mt-2" aria-hidden="true"></div>
            </aside>

            <div class="p-6 sm:p-8">
                <nav aria-label="Sign in or create an account" class="grid grid-cols-2 gap-1 rounded-[10px] bg-rs-canvas p-1">
                    @foreach (['login' => 'Sign in', 'register' => 'Create account'] as $key => $label)
                        <a href="{{ route($key) }}" data-auth-tab="{{ $key }}" @if ($tab === $key) aria-current="page" @endif
                           class="flex min-h-11 items-center justify-center rounded-md font-semibold transition-colors aria-[current=page]:bg-rs-navy aria-[current=page]:text-white text-rs-navy hover:bg-white">{{ $label }}</a>
                    @endforeach
                </nav>

                @if ($errors->any())
                    <div class="notice notice-error mt-5" role="alert">
                        <x-lucide-circle-alert aria-hidden="true" />
                        <p>{{ $errors->count() === 1 ? $errors->first() : 'Please fix the fields marked below.' }}</p>
                    </div>
                @endif
                <x-flash />

                {{-- Sign in --}}
                <form method="POST" action="{{ route('login') }}" class="mt-5 grid gap-4" data-auth-panel="login" @if (! $loginTab) hidden @endif
                      data-submitting="Signing in..." novalidate>
                    @csrf
                    <div class="field">
                        <label for="login">Email or IC number</label>
                        <input id="login" name="login" type="text" autocomplete="username" required maxlength="150" class="input"
                               placeholder="yourname@gmail.com" value="{{ old('login') }}"
                               @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
                        @error('login') <p id="login-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="login-password">Password</label>
                        <x-password-input id="login-password" required :invalid="$loginTab && $errors->has('password')" />
                        @if ($loginTab) @error('password') <p class="field-error">{{ $message }}</p> @enderror @endif
                    </div>
                    <label for="remember" class="flex min-h-11 items-center gap-2.5 text-sm">
                        <input id="remember" name="remember" type="checkbox" value="1" class="size-5 accent-rs-navy" @checked(old('remember'))>
                        Keep me signed in on this device
                    </label>
                    <button type="submit" class="btn btn-primary min-h-12 w-full"><span data-label>Sign in</span></button>
                </form>

                {{-- Create a public account --}}
                <form method="POST" action="{{ route('register') }}" class="mt-5 grid gap-4" data-auth-panel="register" @if ($loginTab) hidden @endif
                      data-submitting="Creating account..." novalidate>
                    @csrf
                    <div class="field">
                        <label for="full_name">Full name as on your IC {!! $req !!}</label>
                        <input id="full_name" name="full_name" type="text" autocomplete="name" required maxlength="150" class="input"
                               placeholder="Ahmad Faiz bin Rosli" value="{{ old('full_name') }}"
                               @error('full_name') aria-invalid="true" aria-describedby="full_name-error" @enderror>
                        @error('full_name') <p id="full_name-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="field">
                            <label for="ic_number">IC number {!! $req !!}</label>
                            <input id="ic_number" name="ic_number" type="text" inputmode="numeric" autocomplete="off" required maxlength="14" class="input tabular-nums"
                                   placeholder="900101-04-5123" value="{{ old('ic_number') }}" data-ic-input
                                   @error('ic_number') aria-invalid="true" aria-describedby="ic_number-error" @enderror>
                            @error('ic_number') <p id="ic_number-error" class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="field">
                            <label for="phone_number">Mobile number {!! $req !!}</label>
                            <input id="phone_number" name="phone_number" type="tel" inputmode="numeric" autocomplete="tel" required maxlength="12" class="input tabular-nums"
                                   placeholder="012-3456789" value="{{ old('phone_number') }}" data-phone-input
                                   @error('phone_number') aria-invalid="true" aria-describedby="phone_number-error" @enderror>
                            @error('phone_number') <p id="phone_number-error" class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="field">
                        <label for="email">Email {!! $req !!}</label>
                        <input id="email" name="email" type="email" autocomplete="email" required maxlength="150" class="input"
                               placeholder="yourname@gmail.com" value="{{ old('email') }}"
                               @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                        @error('email') <p id="email-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="field">
                            <label for="password">Password {!! $req !!}</label>
                            <x-password-input id="password" autocomplete="new-password" required meter
                                              :describedby="! $loginTab && $errors->has('password') ? 'password-error' : null" :invalid="! $loginTab && $errors->has('password')" />
                            @if (! $loginTab) @error('password') <p id="password-error" class="field-error">{{ $message }}</p> @enderror @endif
                        </div>
                        <div class="field">
                            <label for="password_confirmation">Confirm password {!! $req !!}</label>
                            <x-password-input id="password_confirmation" name="password_confirmation" autocomplete="new-password" required />
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary min-h-12 w-full"><span data-label>Create account</span></button>
                    <p class="text-center text-xs text-rs-muted">Police, inspector and IT accounts are set up by the RoadSafe IT officer.</p>
                </form>
            </div>
        </div>
    </div>
</x-layouts.public>
