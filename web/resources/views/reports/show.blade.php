@php
    use Illuminate\Support\Carbon;
    $at = fn ($v, $f = 'j M Y, g:i a') => $v ? Carbon::parse($v)->format($f) : null;
    // Read-only progress, the same steps as the dashboard.
    $progress = [
        ['Sent', $at($report->date_submitted), true],
        [$report->status === 'Rejected' ? 'Rejected by police' : 'Verified by police', $at($report->verification_date), $report->status !== 'Pending'],
        ['Case '.($case->case_status_name ?? 'opened'), $case ? $at($case->updated_date) : null, (bool) $case],
    ];
@endphp
<x-layouts.portal :title="$report->report_id" :heading="'Report '.$report->report_id"
                  :subheading="$report->report_type.' · sent '.$at($report->date_submitted)">
    <nav aria-label="Breadcrumb" class="-mt-1 mb-2 text-sm"><a href="{{ route('reports.mine') }}" class="font-semibold text-rs-blue underline">My reports</a>
        <span class="text-rs-muted">/ {{ $report->report_id }}</span></nav>

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
        <div class="grid content-start gap-3">
            <section class="card" aria-labelledby="said-heading">
                <div class="card-head"><h2 id="said-heading">What you reported</h2><x-status-badge :status="$report->status" /></div>
                <div class="p-3">
                    <p class="whitespace-pre-line [overflow-wrap:anywhere]">{{ $report->statement }}</p>
                    <p class="mt-2 text-sm text-rs-muted">{{ $report->location_description }}</p>
                </div>
            </section>

            <section class="card" aria-labelledby="progress-heading">
                <div class="card-head"><h2 id="progress-heading">Progress</h2></div>
                <ol class="row-list">
                    @foreach ($progress as [$step, $when, $done])
                        <li>
                            <span @class(['flex items-center gap-2 font-semibold', 'text-rs-muted' => ! $done])>
                                @if ($done)<x-lucide-circle-check class="size-4 text-rs-green" aria-hidden="true" />@else<x-lucide-circle class="size-4" aria-hidden="true" />@endif
                                {{ $step }}<span class="sr-only">{{ $done ? ', done' : ', not yet' }}</span>
                            </span>
                            <span class="tabular-nums text-rs-muted">{{ $when ?? 'Waiting' }}</span>
                        </li>
                    @endforeach
                </ol>
            </section>

            <section class="card" aria-labelledby="media-heading">
                <div class="card-head"><h2 id="media-heading">Your photos and videos</h2></div>
                @if ($mediaError)
                    <x-db-error :message="$mediaError" />
                @elseif ($media->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">You did not attach a photo or video.</p>
                @else
                    {{-- 8px in from the card edge: 4px corners. --}}
                    <ul class="grid grid-cols-2 gap-2 p-2 sm:grid-cols-3">
                        @foreach ($media as $item)
                            @php($isVideo = preg_match('/\.(mp4|mov|webm)$/i', $item->file_path))
                            <li class="overflow-hidden rounded-inner border border-rs-line">
                                @if ($isVideo)
                                    <video controls preload="metadata" class="aspect-video w-full bg-rs-ink" src="{{ route('reports.media', $item->evidence_id) }}"></video>
                                @else
                                    <a href="{{ route('reports.media', $item->evidence_id) }}" target="_blank" rel="noopener">
                                        <img src="{{ route('reports.media', $item->evidence_id) }}" alt="{{ $item->description }}" width="240" height="180" loading="lazy"
                                             class="aspect-[4/3] w-full bg-rs-canvas object-cover"><span class="sr-only">(opens full size in a new tab)</span></a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <section class="card self-start overflow-hidden" aria-labelledby="map-heading">
            <div class="card-head"><h2 id="map-heading">Where you pinned it</h2></div>
            <div data-point-map data-lat="{{ $report->latitude }}" data-lng="{{ $report->longitude }}" class="h-64 lg:h-80" role="region"
                 aria-label="Map pin at {{ $report->location_description }}"></div>
        </section>
    </div>
    <p class="mt-3 text-xs text-rs-muted">Reports cannot be changed after they are sent. If something is wrong, send a new report and mention {{ $report->report_id }}.</p>
</x-layouts.portal>
