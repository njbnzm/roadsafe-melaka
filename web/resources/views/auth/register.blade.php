<x-layouts.public title="Create account">
    <div class="mx-auto max-w-md px-4 py-10 sm:py-14">
        <h1 class="text-2xl font-bold">Create a public account</h1>
        <div class="lane-line mt-3" aria-hidden="true"></div>
        <p class="mt-4 text-rs-muted">An account lets you send accident reports and follow what the traffic police do with them.
            Police, inspector and IT accounts are set up by the RoadSafe IT officer.</p>

        @if ($errors->any())
            <div class="notice notice-error mt-6" role="alert" tabindex="-1" id="error-summary">
                <x-lucide-circle-alert aria-hidden="true" />
                <div>
                    <p class="font-semibold">Please fix {{ $errors->count() === 1 ? 'this' : 'these '.$errors->count() }} before continuing:</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($errors->keys() as $field)
                            <li><a href="#{{ $field }}" class="underline">{{ $errors->first($field) }}</a></li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <script>document.getElementById('error-summary').focus();</script>
        @endif

        <form method="POST" action="{{ route('register') }}" class="card mt-6 grid gap-5 p-5 sm:p-6" data-submitting="Creating account..." novalidate>
            @csrf
            <div class="field">
                <label for="full_name">Full name as on your IC <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="full_name" name="full_name" type="text" autocomplete="name" required minlength="3" maxlength="150" class="input"
                       placeholder="Ahmad Faiz bin Rosli" value="{{ old('full_name') }}"
                       aria-describedby="full_name-help @error('full_name') full_name-error @enderror" @error('full_name') aria-invalid="true" @enderror>
                <p id="full_name-help" class="field-help">Letters and spaces, up to 150 characters.</p>
                @error('full_name') <p id="full_name-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="ic_number">IC number (MyKad) <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="ic_number" name="ic_number" type="text" inputmode="numeric" autocomplete="off" required maxlength="14" class="input tabular-nums"
                       placeholder="900101-04-5123" value="{{ old('ic_number') }}" data-ic-input
                       aria-describedby="ic_number-help @error('ic_number') ic_number-error @enderror" @error('ic_number') aria-invalid="true" @enderror>
                <p id="ic_number-help" class="field-help">12 digits. The dashes are added for you. You can sign in with this later.</p>
                @error('ic_number') <p id="ic_number-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="email">Email <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="email" name="email" type="email" autocomplete="email" required maxlength="150" class="input"
                       placeholder="yourname@gmail.com" value="{{ old('email') }}"
                       aria-describedby="email-help @error('email') email-error @enderror" @error('email') aria-invalid="true" @enderror>
                <p id="email-help" class="field-help">Gmail, Yahoo, Outlook, iCloud, or a .edu.my or .gov.my address. We email you a link to confirm it.</p>
                @error('email') <p id="email-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="phone_number">Mobile number <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="phone_number" name="phone_number" type="tel" inputmode="tel" autocomplete="tel" required maxlength="13" class="input"
                       placeholder="012-345 6789" value="{{ old('phone_number') }}"
                       aria-describedby="phone_number-help @error('phone_number') phone_number-error @enderror" @error('phone_number') aria-invalid="true" @enderror>
                <p id="phone_number-help" class="field-help">Starts with 01. Traffic police may call this number about your report.</p>
                @error('phone_number') <p id="phone_number-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="password">Password <span class="text-rs-red" aria-hidden="true">*</span></label>
                <x-password-input id="password" autocomplete="new-password" required meter
                                  :describedby="'password-help'.($errors->has('password') ? ' password-error' : '')" :invalid="$errors->has('password')" />
                <p id="password-help" class="field-help">8 to 72 characters, with upper and lower case letters and a number.</p>
                @error('password') <p id="password-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="password_confirmation">Type the password again <span class="text-rs-red" aria-hidden="true">*</span></label>
                <x-password-input id="password_confirmation" name="password_confirmation" autocomplete="new-password" required />
            </div>
            <button type="submit" class="btn btn-primary w-full"><span data-label>Create account</span></button>
        </form>

        <p class="mt-5 text-center text-sm">Already have an account?
            <a href="{{ route('login') }}" class="font-semibold text-rs-blue underline">Sign in</a></p>
    </div>
</x-layouts.public>
