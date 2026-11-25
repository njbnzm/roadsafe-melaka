@props(['title'])

<!doctype html>
<html lang="en">
<head>
    <x-head :title="$title" />
</head>
<body class="flex min-h-dvh flex-col">
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:font-semibold">Skip to content</a>

<header class="border-b border-rs-line bg-white">
    <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-2">
        <a href="{{ route('home') }}" class="shrink-0">
            <img src="{{ asset('images/logo.svg') }}" alt="RoadSafe Melaka, home" width="182" height="45" class="h-9 w-auto">
        </a>

        <button type="button" class="btn btn-outline btn-sm md:hidden" data-nav-toggle aria-controls="public-nav" aria-expanded="false">
            <x-lucide-menu aria-hidden="true" /> Menu
        </button>

        <nav id="public-nav" aria-label="Main" class="hidden w-full md:block md:w-auto">
            <ul class="flex flex-col gap-1 pb-2 md:flex-row md:items-center md:gap-2 md:pb-0">
                <li><a href="{{ route('hotspots') }}" class="flex min-h-11 items-center rounded-md px-3 font-semibold text-rs-navy hover:bg-rs-canvas"
                       @if (request()->routeIs('hotspots')) aria-current="page" @endif>Accident hotspots</a></li>
                @guest
                    <li><a href="{{ route('login') }}" class="flex min-h-11 items-center rounded-md px-3 font-semibold text-rs-navy hover:bg-rs-canvas">Sign in</a></li>
                    <li><a href="{{ route('register') }}" class="flex min-h-11 items-center rounded-md px-3 font-semibold text-rs-navy hover:bg-rs-canvas">Create account</a></li>
                @else
                    <li><a href="{{ route(auth()->user()->homeRoute()) }}" class="flex min-h-11 items-center rounded-md px-3 font-semibold text-rs-navy hover:bg-rs-canvas">{{ auth()->user()->roleKey() === 'public' ? 'My dashboard' : 'Open '.auth()->user()->roleLabel().' portal' }}</a></li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}" data-no-confirm>
                            @csrf
                            <button type="submit" class="flex min-h-11 w-full items-center rounded-md px-3 font-semibold text-rs-muted hover:bg-rs-canvas hover:text-rs-ink">Sign out</button>
                        </form>
                    </li>
                @endguest
            </ul>
        </nav>
    </div>
</header>

<main id="main" class="flex flex-1 flex-col">
    {{ $slot }}
</main>

<footer class="border-t border-rs-line bg-white">
    <p class="mx-auto max-w-6xl px-4 py-2.5 text-xs text-rs-muted">RoadSafe Melaka · BITU3923 Workshop II, Group 14, UTeM</p>
</footer>
<x-confirm />
</body>
</html>
