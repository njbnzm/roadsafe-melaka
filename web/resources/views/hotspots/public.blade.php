@php use Illuminate\Support\Carbon; @endphp
<x-layouts.public title="Accident hotspots in Melaka">
    <div class="mx-auto max-w-6xl px-4 py-10">
        <h1 class="text-2xl font-bold sm:text-3xl">Accident hotspots in Melaka</h1>
        <div class="lane-line mt-3" aria-hidden="true"></div>
        <p class="mt-4 max-w-3xl text-rs-muted">Stretches of road where verified accidents keep happening, ranked by how likely another one is
            soon. Take extra care here, especially at night and in the rain.</p>
        <x-risk-window :action="route('hotspots')" :window="$window" class="mt-4" />

        @if ($zonesError)
            <div class="card mt-6"><x-db-error :message="$zonesError" /></div>
        @elseif ($zones->isEmpty())
            <div class="card mt-6 p-8 text-center">
                <x-lucide-map class="mx-auto size-10 text-rs-navy-200" aria-hidden="true" />
                <p class="mt-3 font-semibold">No hotspots have been calculated yet.</p>
                <p class="mt-1 text-rs-muted">The map appears once RoadSafe's prediction model has run on verified reports.</p>
            </div>
        @else
            <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1.5fr)_minmax(300px,1fr)]">
                <section class="card min-w-0 self-start overflow-hidden" aria-labelledby="map-heading">
                    <h2 id="map-heading" class="sr-only">Map of hotspot zones</h2>
                    <div data-hotspot-map class="h-[420px] sm:h-[520px]" role="region"
                         aria-label="Map of Melaka with {{ $zones->count() }} hotspot zones. The ranked list beside the map gives the same information."></div>
                    <x-hotspot-legend />
                </section>
                <section aria-labelledby="list-heading">
                    <h2 id="list-heading" class="mb-3 text-lg font-semibold">Ranked by risk</h2>
                    @include('hotspots._zones')
                </section>
            </div>

            <p class="mt-6 max-w-3xl text-sm text-rs-muted">
                Calculated {{ Carbon::parse($zones->first()->generated_at)->format('j M Y, g:i a') }} from verified reports by RoadSafe's model
                ({{ $zones->first()->model_version }}). A percentage is an estimate from past accidents, not a guarantee: a road with a low score can still be dangerous.
            </p>
        @endif
        <script type="application/json" id="hotspot-data">@json($mapData)</script>
    </div>
</x-layouts.public>
