{{-- Ranked zone list: the text alternative to the map, and the main reading of it. One card, one row per zone. --}}
@php use Illuminate\Support\Carbon; @endphp
<ol class="card divide-y divide-rs-line">
    @foreach ($zones as $i => $z)
        <li class="px-3 py-2">
            <div class="flex items-center justify-between gap-2">
                <p class="min-w-0 text-sm font-semibold"><span class="font-normal text-rs-muted">#{{ $i + 1 }}</span> {{ $z->zone_label }}
                    <span class="font-normal text-rs-muted">· {{ $z->district }}</span></p>
                <x-severity-badge :level="$z->risk_level" />
            </div>
            <div class="mt-1 flex items-center gap-2">
                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-rs-canvas" aria-hidden="true">
                    <div @class(['h-full rounded-full', 'bg-rs-red' => $z->risk_level === 'Critical', 'bg-rs-orange' => $z->risk_level === 'High',
                        'bg-rs-amber' => $z->risk_level === 'Medium', 'bg-rs-green' => $z->risk_level === 'Low'])
                         style="width: {{ max(3, round($z->risk_score * 100)) }}%"></div>
                </div>
                <span class="w-10 text-right text-sm font-bold tabular-nums">{{ round($z->risk_score * 100) }}%</span>
            </div>
            <p class="text-xs text-rs-muted">{{ $z->accident_count }} verified {{ \Illuminate\Support\Str::plural('accident', $z->accident_count) }}
                within about {{ $z->radius_m }} m · last on {{ Carbon::parse($z->last_accident_date)->format('j M Y') }}</p>
        </li>
    @endforeach
</ol>
