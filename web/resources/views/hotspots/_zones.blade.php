{{-- Ranked zone list: the text alternative to the map, and the main reading of it. --}}
@php use Illuminate\Support\Carbon; @endphp
<ol class="grid gap-3">
    @foreach ($zones as $i => $z)
        <li class="card p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm text-rs-muted">#{{ $i + 1 }} · {{ $z->district }}</p>
                    <p class="font-semibold">{{ $z->zone_label }}</p>
                </div>
                <x-severity-badge :level="$z->risk_level" />
            </div>
            <div class="mt-3 flex items-center gap-3">
                <div class="h-2.5 flex-1 overflow-hidden rounded-full bg-rs-canvas" aria-hidden="true">
                    <div @class(['h-full rounded-full', 'bg-rs-red' => $z->risk_level === 'Critical', 'bg-rs-orange' => $z->risk_level === 'High',
                        'bg-rs-amber' => $z->risk_level === 'Medium', 'bg-rs-green' => $z->risk_level === 'Low'])
                         style="width: {{ max(3, round($z->risk_score * 100)) }}%"></div>
                </div>
                <span class="w-12 text-right font-display font-bold tabular-nums">{{ round($z->risk_score * 100) }}%</span>
            </div>
            <p class="mt-2 text-sm text-rs-muted">{{ $z->accident_count }} verified {{ \Illuminate\Support\Str::plural('accident', $z->accident_count) }}
                within about {{ $z->radius_m }} m · last on {{ Carbon::parse($z->last_accident_date)->format('j M Y') }}</p>
        </li>
    @endforeach
</ol>
