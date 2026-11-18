@php
    use Illuminate\Support\Carbon;
    use App\Http\Controllers\Inspector\InspectionController as I;
@endphp
<x-layouts.portal title="Repairs" heading="Repair orders" subheading="Corrective actions sent to agencies, most severe first. From the Road Inspection database (PostgreSQL).">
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

    <section class="card" aria-label="Repair orders">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($actions->isEmpty())
            <p class="p-8 text-center text-rs-muted">{{ $status === 'open' ? 'Every repair order is finished.' : 'No repair orders match.' }}</p>
        @else
            <ul class="px-4">
                @foreach ($actions as $a)
                    <li class="border-t border-rs-line py-4 first:border-t-0">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold">{{ $a->hazard_type }} <x-severity-badge :level="$a->severity_level" class="ml-1 align-middle" /></p>
                                <p class="mt-1">{{ $a->action_details }}</p>
                                <p class="text-sm text-rs-muted">{{ $a->action_id }} · {{ $a->assigned_agency }} · found {{ Carbon::parse($a->reported_at)->format('j M Y') }} at
                                    <a href="{{ route('inspector.inspections.show', $a->schedule_id) }}" class="font-semibold text-rs-blue underline">{{ $a->location_area }}</a></p>
                            </div>
                            <form method="POST" action="{{ route('inspector.actions.update', $a->action_id) }}" class="flex items-end gap-2">
                                @csrf @method('PATCH')
                                <div class="field">
                                    <label for="status-{{ $a->action_id }}" class="sr-only">Status of {{ $a->action_id }}</label>
                                    <select id="status-{{ $a->action_id }}" name="action_status" class="input">
                                        @foreach (I::ACTION_STATUSES as $s)<option value="{{ $s }}" @selected($a->action_status === $s)>{{ $s }}</option>@endforeach
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-outline">Save<span class="sr-only"> {{ $a->action_id }}</span></button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="border-t border-rs-line px-4 py-3">{{ $actions->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
