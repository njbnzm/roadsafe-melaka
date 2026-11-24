<x-layouts.public title="Report a road accident in Melaka">
    {{-- Hero: one job, sending a report. The emergency number comes before anything else. --}}
    <section class="bg-rs-navy text-white">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-12 md:grid-cols-[1.4fr_1fr] md:items-center md:py-16">
            <div>
                <h1 class="text-3xl font-bold sm:text-4xl">Report a road accident in Melaka</h1>
                <div class="lane-line mt-4" aria-hidden="true"></div>
                <p class="mt-5 max-w-xl text-lg text-[#d5deeb]">Tell the traffic police where it happened and what you saw.
                    Your report goes straight to the team that verifies it, opens a case, and sends road inspectors
                    when the road itself is part of the problem.</p>
                <div class="mt-7 flex flex-wrap gap-3">
                    @if (auth()->guest() || auth()->user()->roleKey() === 'public')
                        <a href="{{ route('reports.create') }}" class="btn btn-accent"><x-lucide-siren aria-hidden="true" />Report an accident</a>
                    @else
                        <a href="{{ route(auth()->user()->homeRoute()) }}" class="btn btn-accent">Open the {{ auth()->user()->roleLabel() }} portal</a>
                    @endif
                    @guest
                        <a href="{{ route('login') }}" class="btn border-white/30 text-white hover:bg-white/10">Sign in to follow your reports</a>
                    @endguest
                </div>
            </div>

            <aside class="rounded-[10px] bg-white p-5 text-rs-ink" aria-labelledby="emergency-heading">
                <div class="flex items-start gap-3">
                    <x-lucide-phone class="mt-0.5 size-6 shrink-0 text-rs-red" aria-hidden="true" />
                    <div>
                        <h2 id="emergency-heading" class="text-lg font-semibold">Is anyone hurt?</h2>
                        <p class="mt-1">Call <a href="tel:999" class="font-bold text-rs-red underline">999</a> first.
                            This form is not watched around the clock and cannot send an ambulance.</p>
                    </div>
                </div>
                <h3 class="mt-5 border-t border-rs-line pt-4 text-sm font-semibold">Have these ready</h3>
                <ul class="mt-2 grid gap-1.5 text-sm">
                    <li class="flex gap-2"><x-lucide-map-pin class="size-4 shrink-0 translate-y-0.5 text-rs-navy" aria-hidden="true" />The road and the spot, which you can pin on a map</li>
                    <li class="flex gap-2"><x-lucide-car class="size-4 shrink-0 translate-y-0.5 text-rs-navy" aria-hidden="true" />What happened and the vehicles involved</li>
                    <li class="flex gap-2"><x-lucide-camera class="size-4 shrink-0 translate-y-0.5 text-rs-navy" aria-hidden="true" />A photo, if it is safe to take one</li>
                </ul>
            </aside>
        </div>
    </section>

    {{-- The real workflow from the DFD, shown with the same status labels people will see on their report. --}}
    <section class="mx-auto max-w-6xl px-4 py-12" aria-labelledby="journey-heading">
        <h2 id="journey-heading" class="text-2xl font-bold">What happens to your report</h2>
        <ol class="mt-6 grid gap-4 md:grid-cols-4">
            <li class="card p-4">
                <x-status-badge status="Pending" />
                <p class="mt-3 font-semibold">You send the report</p>
                <p class="mt-1 text-sm text-rs-muted">It reaches the traffic police queue straight away.</p>
            </li>
            <li class="card p-4">
                <x-status-badge status="Verified" />
                <p class="mt-3 font-semibold">Traffic police check it</p>
                <p class="mt-1 text-sm text-rs-muted">They confirm the accident and the location, or reject a duplicate or false report.</p>
            </li>
            <li class="card p-4">
                <x-status-badge status="Under Investigation" />
                <p class="mt-3 font-semibold">A case is opened</p>
                <p class="mt-1 text-sm text-rs-muted">An officer records the vehicles, people and evidence. Road inspectors check for hazards at the spot.</p>
            </li>
            <li class="card p-4">
                <x-status-badge status="Closed" />
                <p class="mt-3 font-semibold">The case is closed</p>
                <p class="mt-1 text-sm text-rs-muted">You can see each step under My reports.</p>
            </li>
        </ol>
    </section>

    <section class="border-t border-rs-line bg-white" aria-labelledby="numbers-heading">
        <div class="mx-auto max-w-6xl px-4 py-12">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="numbers-heading" class="text-2xl font-bold">Reports across Melaka</h2>
                    <p class="mt-1 text-sm text-rs-muted">Live from reports sent through RoadSafe.</p>
                </div>
                <a href="{{ route('hotspots') }}" class="btn btn-outline"><x-lucide-map aria-hidden="true" />See where accidents keep happening</a>
            </div>

            @if ($statsError)
                <x-db-error :message="$statsError" class="mx-0 mt-6" />
            @else
                <div class="mt-6 grid gap-6 md:grid-cols-[1fr_1.4fr]">
                    <dl class="grid grid-cols-3 gap-3 md:grid-cols-1">
                        <div class="rounded-[10px] bg-rs-canvas p-4">
                            <dt class="text-sm text-rs-muted">Received, last 30 days</dt>
                            <dd class="mt-1 font-display text-3xl font-bold tabular-nums">{{ number_format($stats['received']) }}</dd>
                        </div>
                        <div class="rounded-[10px] bg-rs-canvas p-4">
                            <dt class="text-sm text-rs-muted">Verified, last 30 days</dt>
                            <dd class="mt-1 font-display text-3xl font-bold tabular-nums">{{ number_format($stats['verified']) }}</dd>
                        </div>
                        <div class="rounded-[10px] bg-rs-canvas p-4">
                            <dt class="text-sm text-rs-muted">Waiting for police review</dt>
                            <dd class="mt-1 font-display text-3xl font-bold tabular-nums">{{ number_format($stats['pending']) }}</dd>
                        </div>
                    </dl>

                    <div>
                        <h3 class="font-semibold">Verified accidents by district, last 12 months</h3>
                        @php($max = max(1, ...array_values($stats['districts'])))
                        @if (array_sum($stats['districts']) === 0)
                            <p class="mt-4 rounded-[10px] bg-rs-canvas p-4 text-rs-muted">No verified accidents in the last 12 months yet.</p>
                        @else
                            <ul class="mt-4 grid gap-4">
                                @foreach ($stats['districts'] as $district => $count)
                                    <li>
                                        <div class="flex justify-between text-sm">
                                            <span>{{ $district }}</span>
                                            <span class="font-semibold tabular-nums">{{ $count }}</span>
                                        </div>
                                        <div class="mt-1.5 h-3 overflow-hidden rounded-full bg-rs-canvas" aria-hidden="true">
                                            <div class="h-full rounded-full bg-rs-navy" style="width: {{ round($count / $max * 100) }}%"></div>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </section>
</x-layouts.public>
