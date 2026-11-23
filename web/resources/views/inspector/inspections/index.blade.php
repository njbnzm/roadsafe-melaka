@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Inspections" heading="Road inspections" subheading="Inspection schedule from the Road Inspection database (PostgreSQL).">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Which inspections">
            @foreach (['requests' => 'Requests from police', 'upcoming' => 'Scheduled and in progress', 'past' => 'Completed and cancelled', 'all' => 'All'] as $value => $label)
                <a href="{{ route('inspector.inspections.index', array_filter(['view' => $value, 'who' => $mine ? null : 'all'])) }}"
                   @if ($view === $value) aria-current="page" @endif
                   @class(['btn btn-sm', 'btn-primary' => $view === $value, 'btn-outline' => $view !== $value])>{{ $label }}@if ($value === 'requests' && $requestCount)<span class="ml-1 rounded-full bg-rs-red px-1.5 text-xs font-bold text-white tabular-nums">{{ $requestCount }}</span>@endif</a>
            @endforeach
        </div>
        <a href="{{ route('inspector.inspections.create') }}" class="btn btn-primary"><x-lucide-calendar-plus aria-hidden="true" />Schedule an inspection</a>
    </div>

    @if ($view === 'requests')
        <p class="mb-4 text-sm text-rs-muted">Traffic police refer accident cases where the road itself may be to blame. Open one to read the request and book a date; it then becomes yours.</p>
    @else
        <p class="mb-4 text-sm">
            @if ($mine)
                Showing your inspections. <a href="{{ route('inspector.inspections.index', ['view' => $view, 'who' => 'all']) }}" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">Show every inspector's</a>
            @else
                Showing every inspector's. <a href="{{ route('inspector.inspections.index', ['view' => $view]) }}" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">Show only mine</a>
            @endif
        </p>
    @endif

    <section class="card" aria-label="Inspections">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($items->isEmpty())
            <div class="p-8 text-center">
                <p class="font-semibold">{{ match ($view) { 'requests' => 'No requests are waiting.', 'upcoming' => 'Nothing is scheduled.', default => 'No inspections match.' } }}</p>
                <p class="mt-1 text-rs-muted">{{ $view === 'requests' ? 'New referrals from traffic police appear here.' : 'Schedule one for an open accident case, or a routine check of a road.' }}</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $items->total() }} inspections</caption>
                    <thead><tr>
                        <th scope="col">Inspection</th><th scope="col">{{ $view === 'requests' ? 'Requested' : 'When' }}</th><th scope="col">For</th>
                        @if ($view === 'requests')<th scope="col">Referred by</th>@elseif (! $mine)<th scope="col">Inspector</th>@endif
                        <th scope="col">Hazards</th><th scope="col">Status</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($items as $i)
                        <tr>
                            <td><a href="{{ route('inspector.inspections.show', $i->schedule_id) }}" class="block min-w-44 font-semibold text-rs-blue underline">{{ $i->location_area }}</a>
                                <span class="id">{{ $i->schedule_id }}</span></td>
                            <td class="whitespace-nowrap">{{ Carbon::parse($i->inspection_date)->format('D j M Y') }}<span class="block text-xs text-rs-muted">{{ Carbon::parse($i->inspection_date)->format('g:i a') }}</span></td>
                            <td class="min-w-40">@if ($i->case_id)Case {{ $i->case_id }}<span class="block text-xs text-rs-muted">{{ $cases[$i->case_id] ?? '' }}</span>@else<span class="text-rs-muted">Routine check</span>@endif</td>
                            @if ($view === 'requests')
                                <td class="min-w-32">{{ $inspectors[$i->requested_by] ?? 'Traffic police' }}</td>
                            @elseif (! $mine)
                                <td class="min-w-32">{{ $i->inspector_id ? ($inspectors[$i->inspector_id] ?? '') : 'Not taken yet' }}</td>
                            @endif
                            <td class="tabular-nums">{{ $i->hazards }}</td>
                            <td><x-status-badge :status="$i->status" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-rs-line px-4 py-3">{{ $items->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
