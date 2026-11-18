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
                <label for="full_name">Full name <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="full_name" name="full_name" type="text" autocomplete="name" required maxlength="150" class="input"
                       value="{{ old('full_name') }}" @error('full_name') aria-invalid="true" aria-describedby="full_name-error" @enderror>
                @error('full_name') <p id="full_name-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="email">Email <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="email" name="email" type="email" autocomplete="email" required maxlength="150" class="input"
                       value="{{ old('email') }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                @error('email') <p id="email-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="phone_number">Phone number <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="phone_number" name="phone_number" type="tel" autocomplete="tel" required maxlength="20" class="input"
                       placeholder="012-345 6789" value="{{ old('phone_number') }}"
                       aria-describedby="phone_number-help @error('phone_number') phone_number-error @enderror" @error('phone_number') aria-invalid="true" @enderror>
                <p id="phone_number-help" class="field-help">Traffic police may call this number about your report.</p>
                @error('phone_number') <p id="phone_number-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="password">Password <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8" class="input"
                       aria-describedby="password-help @error('password') password-error @enderror" @error('password') aria-invalid="true" @enderror>
                <p id="password-help" class="field-help">At least 8 characters.</p>
                @error('password') <p id="password-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="password_confirmation">Type the password again <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="input">
            </div>
            <button type="submit" class="btn btn-primary w-full"><span data-label>Create account</span></button>
        </form>

        <p class="mt-5 text-center text-sm">Already have an account?
            <a href="{{ route('login') }}" class="font-semibold text-rs-blue underline">Sign in</a></p>
    </div>
</x-layouts.public>
