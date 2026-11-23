<x-layouts.public title="Sign in">
    <div class="mx-auto max-w-md px-4 py-10 sm:py-14">
        <h1 class="text-2xl font-bold">Sign in to RoadSafe</h1>
        <div class="lane-line mt-3" aria-hidden="true"></div>
        <p class="mt-4 text-rs-muted">Members of the public, traffic police, road inspectors and IT officers all sign in here.
            You will land on the page for your role.</p>

        <form method="POST" action="{{ route('login') }}" class="card mt-6 grid gap-5 p-5 sm:p-6" data-submitting="Signing in..." novalidate>
            @csrf
            <div class="field">
                <label for="login">Email or IC number</label>
                <input id="login" name="login" type="text" autocomplete="username" required maxlength="150" class="input"
                       placeholder="yourname@gmail.com or 900101-04-5123" value="{{ old('login') }}"
                       aria-describedby="login-help @error('login') login-error @enderror" @error('login') aria-invalid="true" @enderror>
                <p id="login-help" class="field-help">An IC number works with or without dashes.</p>
                @error('login') <p id="login-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="password">Password</label>
                <x-password-input id="password" required :invalid="$errors->has('password')" />
                @error('password') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <label for="remember" class="flex min-h-11 items-center gap-2.5 text-sm">
                <input id="remember" name="remember" type="checkbox" value="1" class="size-5 accent-rs-navy" @checked(old('remember'))>
                Keep me signed in on this device
            </label>
            <button type="submit" class="btn btn-primary w-full"><span data-label>Sign in</span></button>
        </form>

        <p class="mt-5 text-center text-sm">New to RoadSafe?
            <a href="{{ route('register') }}" class="font-semibold text-rs-blue underline">Create a public account</a></p>
    </div>
</x-layouts.public>
