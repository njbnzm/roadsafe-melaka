<!doctype html>
<html lang="en">
<head>
    <x-head title="Database not reachable" />
</head>
<body class="grid min-h-dvh place-items-center px-4">
<main class="card max-w-lg p-6">
    <img src="{{ asset('images/logo.svg') }}" alt="RoadSafe Melaka" width="182" height="45" class="h-10 w-auto">
    <h1 class="mt-6 text-2xl font-bold">{{ $database }} is not reachable</h1>
    <div class="lane-line mt-3" aria-hidden="true"></div>
    <p class="mt-4">This page needs that database, and it did not answer within 5 seconds. Usually the member's laptop or
        virtual machine is off, or it has dropped off ZeroTier.</p>
    <ul class="mt-3 list-disc pl-5 text-sm text-rs-muted">
        <li>Check that the machine is on and its database service is running.</li>
        <li>Check that ZeroTier shows it as online, or for Exabytes, that Remote MySQL allows this laptop's IP.</li>
    </ul>
    <div class="mt-6 flex flex-wrap gap-3">
        <a href="{{ url()->current() }}" class="btn btn-primary">Try again</a>
        <a href="{{ route('home') }}" class="btn btn-outline">Go to the home page</a>
    </div>
</main>
</body>
</html>
