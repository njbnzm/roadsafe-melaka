@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Inspector dashboard" heading="Dashboard" subheading="Inspections, hazards and maintenance from the Road Inspection database (PostgreSQL).">
    @if ($error)
        <div class="card"><x-db-error :message="$error" /></div>
    @else
        <section aria-label="Open repairs by hazard severity" class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach (['Critical' => 'text-rs-red', 'High' => 'text-rs-orange', 'Medium' => 'text-rs-amber-ink', 'Low' => 'text-rs-green'] as $level => $colour)
                <div class="card p-4">
                    <p class="text-sm font-semibold text-rs-muted">Open maintenance, {{ strtolower($level) }} hazards</p>
                    <p class="mt-2 font-display text-3xl font-bold tabular-nums {{ $colour }}">{{ $data['hazardsBySeverity'][$level] ?? 0 }}</p>
                </div>
            @endforeach
        </section>

        @if ($data['overdue'])
            <p class="mt-4 rounded-md border-l-4 border-l-rs-red bg-rs-red-100 p-3 text-sm font-semibold" role="status">
                {{ $data['overdue'] }} {{ Str::plural('maintenance request', $data['overdue']) }} past the deadline.
                <a href="{{ route('inspector.actions', ['status' => 'overdue']) }}" class="inline-flex min-h-11 items-center text-rs-blue underline">See which</a></p>
        @endif

        @if ($data['requests']->isNotEmpty())
            <section class="card mt-6 border-l-4 border-l-rs-amber" aria-labelledby="requests-heading">
                <div class="card-head"><h2 id="requests-heading">Requests from traffic police</h2>
                    <a href="{{ route('inspector.inspections.index', ['view' => 'requests']) }}" class="text-sm font-semibold text-rs-blue underline">All requests</a></div>
                <ul class="px-4 pb-2">
                    @foreach ($data['requests'] as $item)
                        <li class="border-t border-rs-line py-3 first:border-t-0">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('inspector.inspections.show', $item->schedule_id) }}" class="font-semibold text-rs-blue underline">{{ $item->location_area }}</a>
                                    <p class="text-sm">"{{ $item->request_note }}"</p>
                                    <p class="text-sm text-rs-muted">{{ $officers[$item->requested_by] ?? 'Traffic police' }} · {{ Carbon::parse($item->inspection_date)->diffForHumans() }}@if ($item->case_id) · case {{ $item->case_id }}@endif</p>
                                </div>
                                <a href="{{ route('inspector.inspections.show', $item->schedule_id) }}" class="btn btn-outline btn-sm">Review<span class="sr-only"> request for {{ $item->location_area }}</span></a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div class="mt-6 grid gap-6 xl:grid-cols-2">
            <section class="card" aria-labelledby="upcoming-heading">
                <div class="card-head"><h2 id="upcoming-heading">Inspections today and coming up</h2><a href="{{ route('inspector.inspections.create') }}" class="text-sm font-semibold text-rs-blue underline">Schedule one</a></div>
                @if ($data['upcoming']->isEmpty())
                    <p class="p-6 text-center text-rs-muted">No inspections are scheduled.</p>
                @else
                    <ul class="px-4 pb-2">
                        @foreach ($data['upcoming'] as $item)
                            <li class="border-t border-rs-line py-3 first:border-t-0">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <a href="{{ route('inspector.inspections.show', $item->schedule_id) }}" class="font-semibold text-rs-blue underline">{{ $item->location_area }}</a>
                                        <p class="text-sm text-rs-muted">{{ $item->schedule_id }} · {{ Carbon::parse($item->inspection_date)->format('D j M, g:i a') }}</p>
                                        @if ($item->case_id)
                                            <p class="text-sm">For case {{ $item->case_id }}@if (isset($cases[$item->case_id])): {{ $cases[$item->case_id] }}@endif</p>
                                        @else
                                            <p class="text-sm text-rs-muted">Routine inspection</p>
                                        @endif
                                    </div>
                                    <x-status-badge :status="$item->status" />
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card" aria-labelledby="actions-heading">
                <div class="card-head"><h2 id="actions-heading">Maintenance not finished</h2><a href="{{ route('inspector.actions') }}" class="text-sm font-semibold text-rs-blue underline">All maintenance</a></div>
                @if ($data['openActions']->isEmpty())
                    <p class="p-6 text-center text-rs-muted">Every recorded hazard has been fixed.</p>
                @else
                    <ul class="px-4 pb-2">
                        @foreach ($data['openActions'] as $action)
                            @php($overdue = Carbon::parse($action->due_at)->isPast())
                            <li class="border-t border-rs-line py-3 first:border-t-0">
                                <div class="flex items-start justify-between gap-3">
                                    <a href="{{ route('inspector.inspections.show', $action->schedule_id) }}#hazard-{{ $action->hazard_id }}" class="font-semibold text-rs-blue underline">{{ $action->hazard_type }} at {{ $action->location_area }}</a>
                                    <x-severity-badge :level="$action->severity_level" />
                                </div>
                                <p class="text-sm">{{ $action->action_details }}</p>
                                <p class="text-sm text-rs-muted">{{ $action->assigned_to ?: $action->assigned_agency }} · {{ $action->action_status }} ·
                                    <span @class(['font-semibold text-rs-red' => $overdue])>{{ $overdue ? 'overdue since' : 'due' }} {{ Carbon::parse($action->due_at)->format('j M, g:i a') }}</span></p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    @endif
</x-layouts.portal>
