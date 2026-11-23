<x-layouts.public title="Confirm your email">
    <div class="mx-auto max-w-md px-4 py-10 sm:py-14">
        <h1 class="text-2xl font-bold">Confirm your email</h1>
        <div class="lane-line mt-3" aria-hidden="true"></div>
        <div class="mt-6"><x-flash /></div>
        <div class="card grid gap-4 p-5 sm:p-6">
            <p>We sent a link to <strong class="[overflow-wrap:anywhere]">{{ auth()->user()->email }}</strong>. Open it on this device to confirm the
                address is yours. You can report an accident once it is confirmed.</p>
            <p class="text-sm text-rs-muted">Not there after a few minutes? Check the spam folder, or send a new link.</p>
            @if (config('mail.default') === 'log')
                <p class="notice notice-info text-sm">This copy of RoadSafe is in testing mode and does not send real email. The link is written to
                    <code>web/storage/logs/laravel.log</code> instead.</p>
            @endif
            <form method="POST" action="{{ route('verification.send') }}" data-submitting="Sending...">
                @csrf
                <button type="submit" class="btn btn-primary"><span data-label>Send a new link</span></button>
            </form>
        </div>
        <form method="POST" action="{{ route('logout') }}" class="mt-5 text-center">
            @csrf
            <button type="submit" class="inline-flex min-h-11 items-center text-sm font-semibold text-rs-blue underline">Used the wrong email? Sign out</button>
        </form>
    </div>
</x-layouts.public>
