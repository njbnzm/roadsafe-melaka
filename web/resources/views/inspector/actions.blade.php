@php
    use Illuminate\Support\Carbon;
    use App\Http\Controllers\Inspector\InspectionController as I;
    $took = function ($from, $to) {
        $mins = (int) round(Carbon::parse($from)->diffInMinutes(Carbon::parse($to)));
        return $mins < 60 ? $mins.' min' : (intdiv($mins, 60) < 48 ? intdiv($mins, 60).' h '.($mins % 60).' min' : round($mins / 1440, 1).' days');
    };
@endphp
<x-layouts.portal title="Maintenance" heading="Maintenance requests"
                  subheading="Repairs sent to agencies, overdue and most severe first. Critical hazards must be made safe within 24 hours. From the Road Inspection database (PostgreSQL).">
    <form method="GET" action="{{ route('inspector.actions') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
        <div class="field min-w-44">
            <label for="status">Status</label>
            <select id="status" name="status" class="input">
                <option value="open" @selected($status === 'open')>Not finished</option>
                <option value="overdue" @selected($status === 'overdue')>Overdue</option>
                @foreach (I::ACTION_STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ $s }}</option>@endforeach
                <option value="all" @selected($status === 'all')>Any status</option>
            </select>
        </div>
        <div class="field min-w-56">
            <label for="agency">Agency</label>
            <select id="agency" name="agency" class="input">
                <option value="">All agencies</option>
                @foreach (I::AGENCIES as $a)<option value="{{ $a }}" @selected($agency === $a)>{{ $a }}</option>@endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-outline">Filter</button>
    </form>

    <section class="card" aria-label="Maintenance requests">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($actions->isEmpty())
            <p class="p-8 text-center text-rs-muted">{{ match ($status) { 'open' => 'Every maintenance request is finished.', 'overdue' => 'Nothing is overdue.', default => 'No maintenance requests match.' } }}</p>
        @else
            <ul class="px-4">
                @foreach ($actions as $a)
                    @php($overdue = $a->action_status !== 'Completed' && Carbon::parse($a->due_at)->isPast())
                    <li @class(['border-t border-rs-line py-4 first:border-t-0', 'border-l-4 border-l-rs-red pl-3' => $overdue])>
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p><a href="{{ route('inspector.inspections.show', $a->schedule_id) }}#hazard-{{ $a->hazard_id }}" class="font-semibold text-rs-blue underline">{{ $a->hazard_type }} at {{ $a->location_area }}</a>
                                    <x-severity-badge :level="$a->severity_level" class="ml-1 align-middle" />
                                    @if ($overdue)<span class="ml-1 align-middle text-sm font-bold text-rs-red">Overdue</span>@endif</p>
                                @if ($a->location_description)<p class="text-sm text-rs-muted">{{ $a->location_description }}</p>@endif
                                <p class="mt-1">{{ $a->action_details }}</p>
                                <dl class="mt-1 grid gap-x-6 gap-y-0.5 text-sm sm:grid-cols-2">
                                    <div><dt class="inline text-rs-muted">Repaired by:</dt> <dd class="inline">{{ $a->assigned_to ?: 'Not named' }}, {{ $a->assigned_agency }}@if ($a->workers_needed) ({{ $a->workers_needed }} {{ Str::plural('worker', $a->workers_needed) }})@endif</dd></div>
                                    <div><dt class="inline text-rs-muted">Due:</dt> <dd @class(['inline', 'font-semibold text-rs-red' => $overdue])>{{ Carbon::parse($a->due_at)->format('j M Y, g:i a') }}</dd></div>
                                    <div><dt class="inline text-rs-muted">Started:</dt> <dd class="inline">{{ $a->start_at ? Carbon::parse($a->start_at)->format('j M Y, g:i a') : 'Not yet' }}</dd></div>
                                    <div><dt class="inline text-rs-muted">Finished:</dt> <dd class="inline">@if ($a->completed_at){{ Carbon::parse($a->completed_at)->format('j M Y, g:i a') }}@if ($a->start_at) · took {{ $took($a->start_at, $a->completed_at) }}@endif @else Not yet @endif</dd></div>
                                </dl>
                                <p class="mt-1 text-xs text-rs-muted">Requested by {{ $names[$a->user_id] ?? 'an inspector' }}</p>
                            </div>
                            <form method="POST" action="{{ route('inspector.actions.update', $a->action_id) }}" class="flex items-end gap-2">
                                @csrf @method('PATCH')
                                <div class="field">
                                    <label for="status-{{ $a->action_id }}" class="sr-only">Status of the {{ strtolower($a->hazard_type) }} repair at {{ $a->location_area }}</label>
                                    <select id="status-{{ $a->action_id }}" name="action_status" class="input">
                                        @foreach (I::ACTION_STATUSES as $s)<option value="{{ $s }}" @selected($a->action_status === $s)>{{ $s }}</option>@endforeach
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-outline">Save</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="border-t border-rs-line px-4 py-3">{{ $actions->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
