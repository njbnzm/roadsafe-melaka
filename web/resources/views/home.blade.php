<x-layouts.public title="Report a road accident in Melaka">
    {{-- One screen, one job: send a report. Everything else lives in the signed-in dashboard. --}}
    <section class="flex flex-1 items-center bg-rs-navy text-white">
        <div class="mx-auto w-full max-w-6xl px-4 py-8">
            <h1 class="max-w-2xl text-3xl font-bold sm:text-4xl">Report a road accident in Melaka</h1>
            <div class="lane-line mt-3" aria-hidden="true"></div>
            <p class="mt-4 max-w-xl text-[#d5deeb]">Pin where it happened and say what you saw. Traffic police review every report,
                and you can follow yours until the case is closed.</p>
            <div class="mt-5 flex flex-wrap items-center gap-3">
                @if (auth()->guest() || auth()->user()->roleKey() === 'public')
                    <a href="{{ route('reports.create') }}" class="btn btn-accent"><x-lucide-siren aria-hidden="true" />Report an accident</a>
                @else
                    <a href="{{ route(auth()->user()->homeRoute()) }}" class="btn btn-accent">Open the {{ auth()->user()->roleLabel() }} portal</a>
                @endif
            </div>
        </div>
    </section>
</x-layouts.public>
