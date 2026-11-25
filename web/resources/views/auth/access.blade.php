@php
    $loginTab = $tab === 'login';
    $req = '<span class="text-rs-red" aria-hidden="true">*</span>';
@endphp
<x-layouts.public :title="$loginTab ? 'Sign in' : 'Create account'">
    {{-- Sign in and sign up share one card: one title and one button each. The link under the button swaps forms in place. --}}
    <div class="flex flex-1 items-center bg-rs-navy px-4 py-3">
        <div class="mx-auto w-full max-w-xl rounded-outer bg-white p-4 shadow-[0_20px_50px_rgba(0,0,0,0.35)] sm:p-5" data-auth>
            <h1 class="text-xl font-bold" data-auth-intro="login" @if (! $loginTab) hidden @endif>Sign in to RoadSafe</h1>
            <h1 class="text-xl font-bold" data-auth-intro="register" @if ($loginTab) hidden @endif>Create your RoadSafe account</h1>
            <div class="lane-line mb-3 mt-2" aria-hidden="true"></div>
            <x-flash />

            @if ($errors->any())
                <div class="notice notice-error mb-3" role="alert">
                    <x-lucide-circle-alert aria-hidden="true" />
                    <p>{{ $errors->count() === 1 ? $errors->first() : 'Please fix the fields marked below.' }}</p>
                </div>
            @endif

            {{-- Sign in --}}
            <form method="POST" action="{{ route('login') }}" class="grid gap-3" data-auth-panel="login" @if (! $loginTab) hidden @endif
                  data-submitting="Signing in..." data-no-confirm novalidate>
                @csrf
                <div class="field">
                    <label for="login">Email or IC number</label>
                    <input id="login" name="login" type="text" autocomplete="username" required maxlength="150" class="input"
                           placeholder="yourname@gmail.com or 900101-04-5123" value="{{ old('login') }}"
                           @error('login') aria-invalid="true" aria-describedby="login-error" @enderror>
                    @error('login') <p id="login-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="login-password">Password</label>
                    <x-password-input id="login-password" required :invalid="$loginTab && $errors->has('password')" />
                    @if ($loginTab) @error('password') <p class="field-error">{{ $message }}</p> @enderror @endif
                </div>
                <button type="submit" class="btn btn-primary mt-1 w-full"><span data-label>Sign in</span></button>
                <p class="text-center text-sm text-rs-muted">New to RoadSafe?
                    <a href="{{ route('register') }}" data-auth-tab="register" class="font-semibold text-rs-blue underline">Create an account</a></p>
            </form>

            {{-- Create a public account --}}
            <form method="POST" action="{{ route('register') }}" class="grid gap-3" data-auth-panel="register" @if ($loginTab) hidden @endif
                  data-submitting="Creating account..." data-no-confirm novalidate>
                @csrf
                <div class="field">
                    <label for="full_name">Full name as on your IC {!! $req !!}</label>
                    <input id="full_name" name="full_name" type="text" autocomplete="name" required maxlength="150" class="input"
                           placeholder="Ahmad Faiz bin Rosli" value="{{ old('full_name') }}"
                           @error('full_name') aria-invalid="true" aria-describedby="full_name-error" @enderror>
                    @error('full_name') <p id="full_name-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="field">
                        <label for="ic_number">IC number {!! $req !!}</label>
                        <input id="ic_number" name="ic_number" type="text" inputmode="numeric" autocomplete="off" required maxlength="14" class="input tabular-nums"
                               placeholder="900101-04-5123" value="{{ old('ic_number') }}" data-ic-input
                               @error('ic_number') aria-invalid="true" aria-describedby="ic_number-error" @enderror>
                        @error('ic_number') <p id="ic_number-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="phone_number">Mobile number {!! $req !!}</label>
                        <input id="phone_number" name="phone_number" type="tel" inputmode="numeric" autocomplete="tel" required maxlength="{{ \App\Support\Identity::PHONE_MAX }}" class="input tabular-nums"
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
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="field">
                        <label for="password">Password {!! $req !!}</label>
                        <x-password-input id="password" autocomplete="new-password" required rules="password-rules"
                                          :describedby="! $loginTab && $errors->has('password') ? 'password-error' : null" :invalid="! $loginTab && $errors->has('password')" />
                        @if (! $loginTab) @error('password') <p id="password-error" class="field-error">{{ $message }}</p> @enderror @endif
                    </div>
                    <div class="field">
                        <label for="password_confirmation">Confirm password {!! $req !!}</label>
                        <x-password-input id="password_confirmation" name="password_confirmation" autocomplete="new-password" required />
                    </div>
                </div>
                {{-- Under both boxes, so the checklist does not push one box out of line with the other. --}}
                <x-password-rules id="password-rules" />
                <button type="submit" class="btn btn-primary mt-1 w-full"><span data-label>Create account</span></button>
                <p class="text-center text-sm text-rs-muted">Already have an account?
                    <a href="{{ route('login') }}" data-auth-tab="login" class="font-semibold text-rs-blue underline">Sign in</a></p>
            </form>
        </div>
    </div>
</x-layouts.public>
