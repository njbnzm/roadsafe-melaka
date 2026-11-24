@php
    use Illuminate\Support\Carbon;
    use App\Http\Controllers\Inspector\InspectionController as I;
@endphp
<x-layouts.portal title="Maintenance" heading="Maintenance requests"
                  subheading="Repairs sent to agencies, unfinished and most severe first.">
    <form method="GET" action="{{ route('inspector.actions') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
        <div class="field min-w-44">
            <label for="status">Status</label>
            <select id="status" name="status" class="input">
                <option value="open" @selected($status === 'open')>Not finished</option>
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
            <p class="p-8 text-center text-rs-muted">{{ match ($status) { 'open' => 'Every maintenance request is finished.', default => 'No maintenance requests match.' } }}</p>
        @else
            <ul class="px-4">
                @foreach ($actions as $a)
                    <li class="border-t border-rs-line py-4 first:border-t-0">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p><a href="{{ route('inspector.inspections.show', $a->schedule_id) }}#hazard-{{ $a->hazard_id }}" class="font-semibold text-rs-blue underline">{{ $a->hazard_type }} at {{ $a->location_area }}</a>
                                    <x-severity-badge :level="$a->severity_level" class="ml-1 align-middle" /></p>
                                @if ($a->hazard_description)<p class="text-sm text-rs-muted">{{ $a->hazard_description }}</p>@endif
                                <p class="mt-1">{{ $a->action_details }}</p>
                                <dl class="mt-1 grid gap-x-6 gap-y-0.5 text-sm sm:grid-cols-2">
                                    <div><dt class="inline text-rs-muted">Repaired by:</dt> <dd class="inline">{{ $a->assigned_to ?: 'Not named' }}, {{ $a->assigned_agency }}</dd></div>
                                    <div><dt class="inline text-rs-muted">Hazard found:</dt> <dd class="inline">{{ Carbon::parse($a->reported_at)->format('j M Y, g:i a') }}</dd></div>
                                    <div><dt class="inline text-rs-muted">Finished:</dt> <dd class="inline">@if ($a->completed_at){{ Carbon::parse($a->completed_at)->format('j M Y, g:i a') }}@else Not yet @endif</dd></div>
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
