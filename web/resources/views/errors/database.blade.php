<!doctype html>
<html lang="en">
<head>
    <x-head title="Temporarily unavailable" />
</head>
<body class="grid min-h-dvh place-items-center px-4">
<main class="card max-w-lg p-4">
    <img src="{{ asset('images/logo.svg') }}" alt="RoadSafe Melaka" width="182" height="45" class="h-10 w-auto">
    <h1 class="mt-4 text-2xl font-bold">{{ $database }} can't be loaded right now</h1>
    <div class="lane-line mt-3" aria-hidden="true"></div>
    <p class="mt-4">This part of RoadSafe is temporarily unavailable. Nothing you saved before is lost.
        Try again in a few minutes. If it keeps happening, tell the RoadSafe IT officer.</p>
    <div class="mt-4 flex flex-wrap gap-3">
        <a href="{{ url()->current() }}" class="btn btn-primary">Try again</a>
        <a href="{{ route('home') }}" class="btn btn-outline">Go to the home page</a>
    </div>
</main>
</body>
</html>
