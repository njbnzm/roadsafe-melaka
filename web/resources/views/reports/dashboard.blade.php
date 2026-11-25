@php
    $mine = $stats['mine'] ?? collect();
    // The workflow from the DFD, with how many of this person's reports sit at each step.
    $steps = [
        ['Pending', 'You send the report', 'It reaches the traffic police queue straight away.', $mine['Pending'] ?? 0],
        ['Verified', 'Police check it', 'They confirm the accident and place, or reject a duplicate or false report.', $mine['Verified'] ?? 0],
        ['Under Investigation', 'A case is opened', 'An officer records vehicles, people and evidence; inspectors check the road.', null],
        ['Closed', 'The case is closed', 'Each step shows on the report under My reports.', null],
    ];
@endphp
<x-layouts.portal title="Dashboard" heading="Dashboard" subheading="Your reports and road accidents across Melaka.">
    @if ($statsError)
        <div class="card mb-3"><x-db-error :message="$statsError" /></div>
    @else
        <section class="card mb-3" aria-labelledby="journey-heading">
            <div class="card-head">
                <h2 id="journey-heading">What happens to your report</h2>
                <a href="{{ route('reports.mine') }}" class="text-sm font-semibold text-rs-blue underline">My reports ({{ $mine->sum() }})</a>
            </div>
            <ol class="grid divide-y divide-rs-line sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4 lg:divide-x">
                @foreach ($steps as $i => [$status, $title, $text, $count])
                    <li class="px-3 py-2">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-sm font-semibold"><span class="text-rs-muted">{{ $i + 1 }}.</span> {{ $title }}</p>
                            @if ($count !== null)
                                <span class="text-xs text-rs-muted"><strong class="tabular-nums text-rs-ink">{{ $count }}</strong> of yours</span>
                            @endif
                        </div>
                        <p class="text-xs text-rs-muted">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1.6fr)_minmax(280px,1fr)]">
        <section class="card min-w-0 overflow-hidden" aria-labelledby="map-heading">
            <div class="card-head"><h2 id="map-heading">Accident hotspots</h2><span class="source-tag">Chance of another accident, next 30 days</span></div>
            @if ($map['zonesError'])
                <x-db-error :message="$map['zonesError']" />
            @elseif ($map['zones']->isEmpty())
                <p class="p-3 text-sm text-rs-muted">No hotspots have been calculated yet. The map appears once RoadSafe's prediction model has run on verified reports.</p>
            @else
                <div data-hotspot-map class="h-72 lg:h-[calc(100dvh-20rem)] lg:min-h-72" role="region"
                     aria-label="Map of Melaka with {{ $map['zones']->count() }} hotspot zones, numbered by risk. The list beside the map names the riskiest ones."></div>
                <x-hotspot-legend />
                <script type="application/json" id="hotspot-data">@json($map['mapData'])</script>
            @endif
        </section>

        <div class="grid content-start gap-3">
            @unless ($statsError)
                <section class="card" aria-labelledby="numbers-heading">
                    <div class="card-head"><h2 id="numbers-heading">Reports across Melaka</h2></div>
                    {{-- 8px in from the card edge, so the tiles take the 4px inner radius. --}}
                    <dl class="grid grid-cols-3 gap-2 p-2">
                        @foreach (['Received, 30 days' => $stats['received'], 'Verified, 30 days' => $stats['verified'], 'Waiting for police' => $stats['pending']] as $label => $value)
                            <div class="tile">
                                <dt class="text-xs text-rs-muted">{{ $label }}</dt>
                                <dd class="font-display text-xl font-bold tabular-nums">{{ number_format($value) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <div class="border-t border-rs-line px-3 py-2">
                        <h3 class="text-[13px] font-semibold">Verified accidents by district, last 12 months</h3>
                        @php($max = max(1, ...array_values($stats['districts'])))
                        @if (array_sum($stats['districts']) === 0)
                            <p class="mt-1 text-sm text-rs-muted">No verified accidents in the last 12 months yet.</p>
                        @else
                            <ul class="mt-1.5 grid gap-1.5">
                                @foreach ($stats['districts'] as $district => $count)
                                    <li>
                                        <div class="flex justify-between text-xs"><span>{{ $district }}</span><span class="font-semibold tabular-nums">{{ $count }}</span></div>
                                        <div class="mt-0.5 h-1.5 overflow-hidden rounded-full bg-rs-canvas" aria-hidden="true">
                                            <div class="h-full rounded-full bg-rs-navy" style="width: {{ round($count / $max * 100) }}%"></div>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </section>
            @endunless

            @if (! $map['zonesError'] && $map['zones']->isNotEmpty())
                <section class="card" aria-labelledby="zones-heading">
                    <div class="card-head"><h2 id="zones-heading">Riskiest roads</h2></div>
                    <ol class="row-list">
                        @foreach ($map['zones']->take(4) as $i => $z)
                            <li>
                                <span class="min-w-0"><span class="text-rs-muted">#{{ $i + 1 }}</span> {{ $z->zone_label }}</span>
                                <span class="whitespace-nowrap font-semibold tabular-nums">{{ round($z->risk_score * 100) }}%</span>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif
        </div>
    </div>
</x-layouts.portal>
