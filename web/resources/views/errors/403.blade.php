<x-layouts.public title="Not available for this account">
    <div class="mx-auto max-w-lg px-4 py-14">
        <h1 class="text-2xl font-bold">This page is not part of your account</h1>
        <div class="lane-line mt-3" aria-hidden="true"></div>
        <p class="mt-4">{{ $exception->getMessage() ?: 'Your role does not include this page.' }}
            @auth You are signed in as {{ auth()->user()->full_name }} ({{ auth()->user()->roleLabel() }}). @endauth</p>
        <div class="mt-6 flex flex-wrap gap-3">
            @auth
                <a href="{{ route(auth()->user()->homeRoute()) }}" class="btn btn-primary">Go to my page</a>
            @else
                <a href="{{ route('login') }}" class="btn btn-primary">Sign in</a>
            @endauth
            <a href="{{ route('home') }}" class="btn btn-outline">Home page</a>
        </div>
    </div>
</x-layouts.public>
