@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Inspector dashboard" heading="Dashboard" subheading="Inspections, hazards and repairs from the Road Inspection database (PostgreSQL).">
    @if ($error)
        <div class="card"><x-db-error :message="$error" /></div>
    @else
        <section aria-label="Open repairs by hazard severity" class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach (['Critical' => 'text-rs-red', 'High' => 'text-rs-orange', 'Medium' => 'text-rs-amber-ink', 'Low' => 'text-rs-green'] as $level => $colour)
                <div class="card p-4">
                    <p class="text-sm font-semibold text-rs-muted">Open repairs, {{ strtolower($level) }} hazards</p>
                    <p class="mt-2 font-display text-3xl font-bold tabular-nums {{ $colour }}">{{ $data['hazardsBySeverity'][$level] ?? 0 }}</p>
                </div>
            @endforeach
        </section>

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
                <div class="card-head"><h2 id="actions-heading">Repairs not finished, most severe first</h2><a href="{{ route('inspector.actions') }}" class="text-sm font-semibold text-rs-blue underline">All repairs</a></div>
                @if ($data['openActions']->isEmpty())
                    <p class="p-6 text-center text-rs-muted">Every recorded hazard has been fixed.</p>
                @else
                    <ul class="px-4 pb-2">
                        @foreach ($data['openActions'] as $action)
                            <li class="border-t border-rs-line py-3 first:border-t-0">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="font-semibold">{{ $action->hazard_type }} <span class="font-normal text-rs-muted">· {{ $action->severity_level }}</span></p>
                                    <x-status-badge :status="$action->action_status" />
                                </div>
                                <p class="text-sm">{{ $action->action_details }}</p>
                                <p class="text-sm text-rs-muted">{{ $action->assigned_agency }} · found {{ Carbon::parse($action->reported_at)->format('j M Y') }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    @endif
</x-layouts.portal>
