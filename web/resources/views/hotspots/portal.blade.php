@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Hotspot map" heading="Hotspot map"
                  subheading="Predicted risk zones, accidents in the last 12 months, open road hazards and planned patrols.">
    @foreach ($layerErrors as $layer => $message)
        <div class="notice notice-error mb-3" role="alert"><x-lucide-database aria-hidden="true" /><p><strong>{{ $layer }} not shown.</strong> {{ $message }}</p></div>
    @endforeach

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1.7fr)_minmax(300px,1fr)]">
        <section class="card min-w-0 self-start overflow-hidden" aria-labelledby="map-heading">
            <div class="card-head">
                <h2 id="map-heading">Melaka</h2>
                
            </div>
            <div data-hotspot-map data-layers class="h-[460px] sm:h-[600px]" role="region"
                 aria-label="Map of Melaka with risk zones, accidents, open hazards and planned patrols. Use the layer menu at the top right to show or hide each one."></div>
            <x-hotspot-legend layers />
        </section>

        <section aria-labelledby="list-heading">
            <div class="mb-3 flex items-center justify-between gap-2">
                <h2 id="list-heading" class="text-lg font-semibold">Predicted risk, next 30 days</h2>
                @if (auth()->user()->roleKey() === 'police')
                    <a href="{{ route('police.patrols.create') }}" class="btn btn-outline btn-sm"><x-lucide-calendar-plus aria-hidden="true" />Plan a patrol</a>
                @endif
            </div>
            @if ($zonesError)
                <div class="card"><x-db-error :message="$zonesError" /></div>
            @elseif ($zones->isEmpty())
                <div class="card p-4 text-sm text-rs-muted">
                    <p class="font-semibold text-rs-ink">The prediction model has not run yet.</p>
                    <p class="mt-1">Run <code class="rounded bg-rs-canvas px-1">ai/predict_hotspots.py</code> on the laptop that hosts the website. It reads verified
                        accidents, hazards and patrols, and saves the risk zones for this map.</p>
                </div>
            @else
                @include('hotspots._zones')
                <p class="mt-3 text-sm text-rs-muted">Last calculated {{ Carbon::parse($zones->first()->generated_at)->format('j M Y, g:i a') }}. A zone groups accidents within 400 m of each other; the percentage is the estimated chance of another accident there.</p>
            @endif
        </section>
    </div>
    <script type="application/json" id="hotspot-data">@json($mapData)</script>
</x-layouts.portal>
