@props(['layers' => false, 'planned' => 'Planned patrol'])

{{-- Legend in words and shapes, so the map does not rely on colour alone. --}}
<div class="flex flex-wrap gap-x-4 gap-y-1 border-t border-rs-line px-3 py-2 text-xs">
    <span class="font-semibold">Risk zones:</span>
    @foreach (['Critical' => '#b3261e', 'High' => '#c2410c', 'Medium' => '#dca604', 'Low' => '#15803d'] as $level => $colour)
        <span class="inline-flex items-center gap-1.5"><span class="size-3.5 rounded-full border-2" style="border-color: {{ $colour }}; background: {{ $colour }}40" aria-hidden="true"></span>{{ $level }}</span>
    @endforeach
    @if ($layers)
        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-rs-navy" aria-hidden="true"></span>Accident</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rotate-45 border-2 border-white bg-rs-orange outline outline-1 outline-rs-orange" aria-hidden="true"></span>Open hazard</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm border-2 border-rs-navy bg-rs-amber" aria-hidden="true"></span>{{ $planned }}</span>
    @endif
</div>
