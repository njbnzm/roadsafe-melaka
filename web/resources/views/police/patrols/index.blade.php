@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Patrols" heading="Patrols and roadblocks" subheading="Enforcement activities, stored in the Traffic Enforcement database (PostgreSQL, Ubuntu VM).">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Which activities">
            @foreach (['upcoming' => 'Planned and ongoing', 'past' => 'Completed and cancelled', 'all' => 'All'] as $value => $label)
                <a href="{{ route('police.patrols.index', array_filter(['view' => $value, 'type' => $type])) }}"
                   @if ($view === $value) aria-current="page" @endif
                   @class(['btn btn-sm', 'btn-primary' => $view === $value, 'btn-outline' => $view !== $value])>{{ $label }}</a>
            @endforeach
        </div>
        <a href="{{ route('police.patrols.create') }}" class="btn btn-primary"><x-lucide-calendar-plus aria-hidden="true" />Plan an activity</a>
    </div>

    <form method="GET" action="{{ route('police.patrols.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
        <input type="hidden" name="view" value="{{ $view }}">
        <div class="field min-w-52">
            <label for="type">Type</label>
            <select id="type" name="type" class="input">
                <option value="">All types</option>
                @foreach (\App\Http\Controllers\Police\PatrolController::TYPES as $t)
                    <option value="{{ $t }}" @selected($type === $t)>{{ $t }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-outline">Filter</button>
    </form>

    <section class="card" aria-label="Activities">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($patrols->isEmpty())
            <div class="p-8 text-center">
                <p class="font-semibold">{{ $view === 'upcoming' ? 'Nothing is planned.' : 'No activities match.' }}</p>
                <p class="mt-1 text-rs-muted">Plan a patrol, roadblock or speed trap where accidents keep happening.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $patrols->total() }} activities</caption>
                    <thead><tr><th scope="col">Activity</th><th scope="col">When</th><th scope="col">Planned by</th><th scope="col">Violations</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
                    <tbody>
                    @foreach ($patrols as $p)
                        @php($start = Carbon::parse($p->start_time))
                        <tr>
                            <td><span class="id">{{ $p->activity_id }}</span><span class="block min-w-48 font-semibold">{{ $p->activity_name }}</span></td>
                            <td class="whitespace-nowrap">{{ $start->format('D j M Y') }}<span class="block text-xs text-rs-muted">{{ $start->format('g:i a') }} to {{ Carbon::parse($p->end_time)->format('g:i a') }}</span></td>
                            <td class="min-w-36">{{ $planners[$p->assigned_by_traffic_police_id] ?? $p->assigned_by_traffic_police_id }}</td>
                            <td class="tabular-nums">{{ $p->violations }}</td>
                            <td><x-status-badge :status="$p->status" /></td>
                            <td class="text-right"><a href="{{ route('police.patrols.show', $p->activity_id) }}" class="btn btn-outline btn-sm">Open<span class="sr-only"> {{ $p->activity_id }}</span></a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-rs-line px-4 py-3">{{ $patrols->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
