@props(['rows', 'series' => null])
{{-- Horizontal bars in plain HTML: no chart library, same fonts and colours as the rest of the site.
     $rows: label => count, or label => [series => count] for stacked bars.
     $series: series => Tailwind background class, in stacking order; needed only for stacked bars.
     Each row prints its numbers as text, so the chart reads without colour or a mouse. --}}
@php
    $stacked = $series !== null;
    $totals = collect($rows)->map(fn ($v) => $stacked ? array_sum($v) : $v);
    $max = max(1, $totals->max() ?? 0);
@endphp
@if ($stacked)
    <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-rs-muted" aria-hidden="true">
        @foreach ($series as $name => $class)
            <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-nested {{ $class }}"></span>{{ $name }}</span>
        @endforeach
    </div>
@endif
<ul {{ $attributes->merge(['class' => 'grid gap-1.5']) }}>
    @foreach ($rows as $label => $value)
        @php($total = $totals[$label])
        <li class="grid grid-cols-[minmax(6rem,9rem)_minmax(0,1fr)_2rem] items-center gap-2 text-xs">
            <span class="truncate" title="{{ $label }}">{{ $label }}</span>
            <span class="flex h-3 overflow-hidden rounded-nested bg-rs-canvas" aria-hidden="true">
                @if ($stacked)
                    @foreach ($series as $name => $class)
                        @if (($value[$name] ?? 0) > 0)
                            <span class="{{ $class }} h-full" style="width: {{ $value[$name] / $max * 100 }}%" title="{{ $name }}: {{ $value[$name] }}"></span>
                        @endif
                    @endforeach
                @else
                    <span class="h-full bg-rs-navy" style="width: {{ $value / $max * 100 }}%"></span>
                @endif
            </span>
            <span class="text-right font-semibold tabular-nums">{{ $total }}</span>
            @if ($stacked)
                <span class="sr-only">: {{ collect($series)->keys()->filter(fn ($n) => ($value[$n] ?? 0) > 0)->map(fn ($n) => $value[$n].' '.strtolower($n))->implode(', ') }}</span>
            @endif
        </li>
    @endforeach
</ul>
