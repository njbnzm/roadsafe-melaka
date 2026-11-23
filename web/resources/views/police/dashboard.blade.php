<x-layouts.portal title="Police dashboard" heading="Dashboard" :subheading="'Melaka · '.now()->format('l, j F Y')">
    {{-- Summary row. Each figure names the database it comes from, which is the point of this system. --}}
    <section aria-label="Summary" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card p-4">
            <p class="flex items-center justify-between text-sm font-semibold text-rs-muted">Reports to verify
                <x-lucide-inbox class="size-5 text-rs-amber-ink" aria-hidden="true" /></p>
            @if ($reportsError)
                <p class="mt-2 text-sm font-semibold text-rs-red">Not available</p>
            @else
                <p class="mt-2 font-display text-3xl font-bold tabular-nums">{{ $reports['pending'] }}</p>
                <p class="text-sm text-rs-muted">{{ $reports['today'] }} sent today</p>
            @endif
            <p class="source-tag mt-2">SQL Server</p>
        </div>
        <div class="card p-4">
            <p class="flex items-center justify-between text-sm font-semibold text-rs-muted">My open cases
                <x-lucide-folder-open class="size-5 text-rs-blue" aria-hidden="true" /></p>
            @if ($casesError)
                <p class="mt-2 text-sm font-semibold text-rs-red">Not available</p>
            @else
                <p class="mt-2 font-display text-3xl font-bold tabular-nums">{{ $cases['open'] }}</p>
                <p class="text-sm text-rs-muted">{{ $cases['awaitingEvidence'] }} waiting for evidence ·
                    <a href="{{ route('police.cases.index') }}" class="font-semibold text-rs-blue underline">view</a></p>
            @endif
            <p class="source-tag mt-2">MySQL, Exabytes</p>
        </div>
        <div class="card p-4">
            <p class="flex items-center justify-between text-sm font-semibold text-rs-muted">Patrols, next 14 days
                <x-lucide-car class="size-5 text-rs-green" aria-hidden="true" /></p>
            @if ($patrolsError)
                <p class="mt-2 text-sm font-semibold text-rs-red">Not available</p>
            @else
                <p class="mt-2 font-display text-3xl font-bold tabular-nums">{{ $patrols->count() }}</p>
                <p class="text-sm text-rs-muted">{{ $patrols->where('status', 'Ongoing')->count() }} under way now</p>
            @endif
            <p class="source-tag mt-2">PostgreSQL, Ubuntu VM</p>
        </div>
        <div class="card p-4">
            <p class="flex items-center justify-between text-sm font-semibold text-rs-muted">High-risk zones
                <x-lucide-flame class="size-5 text-rs-red" aria-hidden="true" /></p>
            @if ($hotspotsError)
                <p class="mt-2 text-sm font-semibold text-rs-red">Not available</p>
            @elseif ($hotspots->isEmpty())
                <p class="mt-2 text-sm font-semibold">No prediction yet</p>
                <p class="text-sm text-rs-muted">The recurrence model has not run.</p>
            @else
                <p class="mt-2 font-display text-3xl font-bold tabular-nums">{{ $hotspots->whereIn('risk_level', ['High', 'Critical'])->count() }}</p>
                <p class="text-sm text-rs-muted">From the AI recurrence model</p>
            @endif
            <p class="source-tag mt-2">MySQL, Exabytes</p>
        </div>
    </section>

    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)]">
        {{-- The main job of this screen: the verification queue, oldest first. --}}
        <section class="card min-w-0" aria-labelledby="queue-heading">
            <div class="card-head">
                <h2 id="queue-heading">Waiting for verification, oldest first</h2>
                <a href="{{ route('police.reports.index') }}" class="text-sm font-semibold text-rs-blue underline">All reports</a>
            </div>
            @if ($reportsError)
                <x-db-error :message="$reportsError" />
            @elseif ($reports['queue']->isEmpty())
                <p class="p-6 text-center text-rs-muted">No reports are waiting. New ones from the public appear here.</p>
            @else
                <div class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th scope="col">Report</th><th scope="col">Location</th><th scope="col">Type</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
                        <tbody>
                        @foreach ($reports['queue'] as $report)
                            <tr>
                                <td><span class="id">{{ $report->report_id }}</span>
                                    <span class="block whitespace-nowrap text-xs text-rs-muted">{{ \Illuminate\Support\Carbon::parse($report->date_submitted)->diffForHumans() }}</span></td>
                                <td class="min-w-48">{{ $report->location_description }}</td>
                                <td class="whitespace-nowrap">{{ $report->report_type }}</td>
                                <td class="text-right">
                                    <a href="{{ route('police.reports.show', $report->report_id) }}" class="btn btn-outline btn-sm">Review</a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="grid content-start gap-6">
            <section class="card" aria-labelledby="risk-heading">
                <div class="card-head"><h2 id="risk-heading">Predicted recurrence risk</h2><a href="{{ route('police.map', ['window' => $window]) }}" class="text-sm font-semibold text-rs-blue underline">Open map</a></div>
                <x-risk-window :action="route('police.dashboard')" :window="$window" class="border-b border-rs-line px-4 py-3" />
                @if ($hotspotsError)
                    <x-db-error :message="$hotspotsError" />
                @elseif ($hotspots->isEmpty())
                    <p class="p-4 text-sm text-rs-muted">The AI model writes its results to the Case database. Once it runs,
                        the roads most likely to see another accident are listed here.</p>
                @else
                    <ul class="px-4 pb-3">
                        @foreach ($hotspots as $zone)
                            <li class="border-t border-rs-line py-3 first:border-t-0">
                                <div class="flex justify-between gap-2 text-sm">
                                    <span>{{ $zone->zone_label }}</span>
                                    <span class="font-semibold tabular-nums">{{ round($zone->risk_score * 100) }}% · {{ $zone->risk_level }}</span>
                                </div>
                                <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-rs-canvas" aria-hidden="true">
                                    <div @class(['h-full rounded-full', 'bg-rs-red' => $zone->risk_level === 'Critical', 'bg-rs-orange' => $zone->risk_level === 'High',
                                        'bg-rs-amber' => $zone->risk_level === 'Medium', 'bg-rs-green' => $zone->risk_level === 'Low'])
                                         style="width: {{ round($zone->risk_score * 100) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card" aria-labelledby="patrol-heading">
                <div class="card-head"><h2 id="patrol-heading">Coming up: patrols and roadblocks</h2><a href="{{ route('police.patrols.index') }}" class="text-sm font-semibold text-rs-blue underline">All patrols</a></div>
                @if ($patrolsError)
                    <x-db-error :message="$patrolsError" />
                @elseif ($patrols->isEmpty())
                    <p class="p-4 text-sm text-rs-muted">Nothing planned for the next 14 days.</p>
                @else
                    <ul class="px-4 pb-3">
                        @foreach ($patrols as $patrol)
                            <li class="border-t border-rs-line py-3 first:border-t-0">
                                <div class="flex items-start justify-between gap-2">
                                    <a href="{{ route('police.patrols.show', $patrol->activity_id) }}" class="font-semibold text-rs-blue underline">{{ $patrol->activity_name }}</a>
                                    <x-status-badge :status="$patrol->status" />
                                </div>
                                <p class="text-sm text-rs-muted">{{ \Illuminate\Support\Carbon::parse($patrol->start_time)->format('D j M, g:i a') }}
                                    · planned by {{ $planners[$patrol->assigned_by_traffic_police_id] ?? $patrol->assigned_by_traffic_police_id }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</x-layouts.portal>
