@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Inspections" heading="Road inspections" subheading="Inspection schedule from the Road Inspection database (PostgreSQL).">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Which inspections">
            @foreach (['upcoming' => 'Scheduled and in progress', 'past' => 'Completed and cancelled', 'all' => 'All'] as $value => $label)
                <a href="{{ route('inspector.inspections.index', array_filter(['view' => $value, 'who' => $mine ? null : 'all'])) }}"
                   @if ($view === $value) aria-current="page" @endif
                   @class(['btn btn-sm', 'btn-primary' => $view === $value, 'btn-outline' => $view !== $value])>{{ $label }}</a>
            @endforeach
        </div>
        <a href="{{ route('inspector.inspections.create') }}" class="btn btn-primary"><x-lucide-calendar-plus aria-hidden="true" />Schedule an inspection</a>
    </div>

    <p class="mb-4 text-sm">
        @if ($mine)
            Showing your inspections. <a href="{{ route('inspector.inspections.index', ['view' => $view, 'who' => 'all']) }}" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">Show every inspector's</a>
        @else
            Showing every inspector's. <a href="{{ route('inspector.inspections.index', ['view' => $view]) }}" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">Show only mine</a>
        @endif
    </p>

    <section class="card" aria-label="Inspections">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($items->isEmpty())
            <div class="p-8 text-center">
                <p class="font-semibold">{{ $view === 'upcoming' ? 'Nothing is scheduled.' : 'No inspections match.' }}</p>
                <p class="mt-1 text-rs-muted">Schedule one for an open accident case, or a routine check of a road.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $items->total() }} inspections</caption>
                    <thead><tr><th scope="col">Inspection</th><th scope="col">When</th><th scope="col">For</th>@unless ($mine)<th scope="col">Inspector</th>@endunless<th scope="col">Hazards</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
                    <tbody>
                    @foreach ($items as $i)
                        <tr>
                            <td><span class="id">{{ $i->schedule_id }}</span><span class="block min-w-44 font-semibold">{{ $i->location_area }}</span></td>
                            <td class="whitespace-nowrap">{{ Carbon::parse($i->inspection_date)->format('D j M Y') }}<span class="block text-xs text-rs-muted">{{ Carbon::parse($i->inspection_date)->format('g:i a') }}</span></td>
                            <td class="min-w-40">@if ($i->case_id)Case {{ $i->case_id }}<span class="block text-xs text-rs-muted">{{ $cases[$i->case_id] ?? '' }}</span>@else<span class="text-rs-muted">Routine check</span>@endif</td>
                            @unless ($mine)<td class="min-w-32">{{ $inspectors[$i->inspector_id] ?? $i->inspector_id }}</td>@endunless
                            <td class="tabular-nums">{{ $i->hazards }}</td>
                            <td><x-status-badge :status="$i->status" /></td>
                            <td class="text-right"><a href="{{ route('inspector.inspections.show', $i->schedule_id) }}" class="btn btn-outline btn-sm">Open<span class="sr-only"> {{ $i->schedule_id }}</span></a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-rs-line px-4 py-3">{{ $items->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
