@php
    use Illuminate\Support\Carbon;
    use App\Http\Controllers\Inspector\InspectionController as I;
@endphp
<x-layouts.portal title="Maintenance" heading="Maintenance requests"
                  subheading="Repairs sent to agencies, unfinished and most severe first.">
    <section class="card" aria-label="Maintenance requests">
        {{-- Same shape as the inspections list: filters on top, one row per repair, Open on the right. --}}
        <form method="GET" action="{{ route('inspector.actions') }}" class="flex flex-wrap items-end gap-2 border-b border-rs-line p-2" data-autofilter>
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
        </form>

        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($actions->isEmpty())
            <p class="p-4 text-center text-sm text-rs-muted">{{ $status === 'open' ? 'Every maintenance request is finished.' : 'No maintenance requests match.' }}</p>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $actions->total() }} maintenance requests</caption>
                    <thead><tr>
                        <th scope="col">Request</th><th scope="col">Hazard</th><th scope="col">Severity</th><th scope="col">Repair</th>
                        <th scope="col">Repaired by</th><th scope="col">Found</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th>
                    </tr></thead>
                    <tbody>
                    @foreach ($actions as $a)
                        <tr>
                            <td class="id">{{ $a->action_id }}</td>
                            <td class="min-w-32"><span class="font-semibold">{{ $a->hazard_type }}</span>
                                <span class="block text-xs text-rs-muted">{{ $a->location_area }}</span></td>
                            <td><x-severity-badge :level="$a->severity_level" /></td>
                            <td class="min-w-44 [overflow-wrap:anywhere]">{{ $a->action_details }}</td>
                            <td class="min-w-32">{{ $a->assigned_to ?: $a->assigned_agency }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ Carbon::parse($a->reported_at)->format('j M Y') }}
                                @if ($a->completed_at)<span class="block text-xs text-rs-muted">done {{ Carbon::parse($a->completed_at)->format('j M Y') }}</span>@endif</td>
                            <td>
                                <form method="POST" action="{{ route('inspector.actions.update', $a->action_id) }}" class="flex items-center gap-1.5"
                                      data-confirm="Change the status of {{ $a->action_id }}?">
                                    @csrf @method('PATCH')
                                    <label for="status-{{ $a->action_id }}" class="sr-only">Status of {{ $a->action_id }}, {{ strtolower($a->hazard_type) }} at {{ $a->location_area }}</label>
                                    <select id="status-{{ $a->action_id }}" name="action_status" class="input w-auto">
                                        @foreach (I::ACTION_STATUSES as $s)<option value="{{ $s }}" @selected($a->action_status === $s)>{{ $s }}</option>@endforeach
                                    </select>
                                    <button type="submit" class="btn btn-outline btn-sm">Save</button>
                                </form>
                            </td>
                            <td class="text-right"><x-open-button :href="route('inspector.inspections.show', $a->schedule_id).'#hazard-'.$a->hazard_id" :label="$a->action_id" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-rs-line px-4 py-3">{{ $actions->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
