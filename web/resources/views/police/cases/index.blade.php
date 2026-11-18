@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Cases" heading="Accident cases" subheading="Cases opened from verified reports, stored in the Case database (MySQL, Exabytes).">
    {{-- "Mine" first: an officer's own caseload is the common question; "all" is one tap away. --}}
    <div class="mb-4 flex flex-wrap gap-2" role="group" aria-label="Whose cases">
        @foreach (['mine' => 'Assigned to me', 'all' => 'All cases'] as $value => $label)
            <a href="{{ route('police.cases.index', array_filter(['scope' => $value, 'status' => $status !== 'active' ? $status : null, 'q' => $search ?: null])) }}"
               @if ($scope === $value) aria-current="page" @endif
               @class(['btn btn-sm', 'btn-primary' => $scope === $value, 'btn-outline' => $scope !== $value])>{{ $label }}</a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('police.cases.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4" role="search">
        <input type="hidden" name="scope" value="{{ $scope }}">
        <div class="field min-w-48">
            <label for="status">Status</label>
            <select id="status" name="status" class="input">
                <option value="active" @selected($status === 'active')>Not closed</option>
                @foreach ($data['statuses'] ?? [] as $id => $name)
                    <option value="{{ $id }}" @selected($status === $id)>{{ $name }}</option>
                @endforeach
                <option value="all" @selected($status === 'all')>Any status</option>
            </select>
        </div>
        <div class="field min-w-56 flex-1">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="{{ $search }}" class="input" placeholder="Case ID or case name">
        </div>
        <button type="submit" class="btn btn-primary"><x-lucide-search aria-hidden="true" />Show cases</button>
        @if ($search !== '' || $status !== 'active')
            <a href="{{ route('police.cases.index', ['scope' => $scope]) }}" class="btn btn-outline">Clear</a>
        @endif
    </form>

    <section class="card" aria-label="Cases">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($data['cases']->isEmpty())
            <div class="p-8 text-center">
                <p class="font-semibold">No cases match.</p>
                <p class="mt-1 text-rs-muted">
                    @if ($scope === 'mine' && $search === '' && $status === 'active')
                        You have no open cases. Cases are assigned to you when you verify a report, or when another officer adds you.
                    @else
                        Try another status, or <a href="{{ route('police.cases.index', ['scope' => 'all']) }}" class="font-semibold text-rs-blue underline">show all cases</a>.
                    @endif
                </p>
            </div>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $data['cases']->total() }} cases, most recently updated first</caption>
                    <thead>
                    <tr>
                        <th scope="col">Case</th><th scope="col">Location</th><th scope="col">Lead investigator</th>
                        <th scope="col">Last update</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($data['cases'] as $case)
                        @php($lead = $data['leads'][$case->case_id] ?? null)
                        <tr>
                            <td><span class="id">{{ $case->case_id }}</span><span class="block min-w-44 font-semibold">{{ $case->case_name }}</span></td>
                            <td class="min-w-44">{{ $locations[$case->location_id] ?? $case->location_id }}</td>
                            <td class="min-w-36">{{ $lead ? ($officers[$lead] ?? $lead) : 'None' }}</td>
                            <td class="whitespace-nowrap">{{ Carbon::parse($case->updated_date)->format('j M Y') }}</td>
                            <td><x-status-badge :status="$case->case_status_name" /></td>
                            <td class="text-right"><a href="{{ route('police.cases.show', $case->case_id) }}" class="btn btn-outline btn-sm">Open<span class="sr-only"> {{ $case->case_id }}</span></a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-rs-line px-4 py-3">{{ $data['cases']->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
