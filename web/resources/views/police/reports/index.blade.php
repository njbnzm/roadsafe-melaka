<x-layouts.portal title="Accident reports" heading="Accident reports" subheading="Reports from the public, stored in the Accident Report database (SQL Server).">
    <form method="GET" action="{{ route('police.reports.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4" role="search">
        <div class="field min-w-40">
            <label for="status">Status</label>
            <select id="status" name="status" class="input">
                @foreach (['Pending', 'Verified', 'Rejected', 'All'] as $option)
                    <option value="{{ $option }}" @selected($status === $option)>{{ $option === 'Pending' ? 'Waiting for verification' : $option }}</option>
                @endforeach
            </select>
        </div>
        <div class="field min-w-56 flex-1">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="{{ $search }}" class="input" placeholder="Report ID, road or reporter name">
        </div>
        <button type="submit" class="btn btn-primary"><x-lucide-search aria-hidden="true" />Show reports</button>
        @if ($search !== '' || $status !== 'Pending')
            <a href="{{ route('police.reports.index') }}" class="btn btn-outline">Clear</a>
        @endif
    </form>

    <section class="card" aria-label="Reports">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($reports->isEmpty())
            <div class="p-8 text-center">
                <p class="font-semibold">No reports match.</p>
                <p class="mt-1 text-rs-muted">
                    @if ($search !== '')
                        Nothing matches "{{ $search }}". Check the spelling or clear the search.
                    @elseif ($status === 'Pending')
                        The queue is empty. New reports from the public appear here.
                    @else
                        There are no {{ strtolower($status) }} reports yet.
                    @endif
                </p>
            </div>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $reports->total() }} reports, {{ $status === 'Pending' ? 'oldest first' : 'newest first' }}</caption>
                    <thead>
                    <tr>
                        <th scope="col">Report</th><th scope="col">Location</th><th scope="col">Type</th>
                        <th scope="col">Reporter</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($reports as $report)
                        <tr>
                            <td><span class="id">{{ $report->report_id }}</span>
                                <span class="block whitespace-nowrap text-xs text-rs-muted">{{ \Illuminate\Support\Carbon::parse($report->date_submitted)->format('j M Y, g:i a') }}</span></td>
                            <td class="min-w-48">{{ $report->location_description }}</td>
                            <td class="whitespace-nowrap">{{ $report->report_type }}</td>
                            <td class="min-w-36">{{ $report->reporter_name }}</td>
                            <td><x-status-badge :status="$report->status" /></td>
                            <td class="text-right">
                                <a href="{{ route('police.reports.show', $report->report_id) }}" class="btn btn-outline btn-sm">
                                    {{ $report->status === 'Pending' ? 'Review' : 'View' }}<span class="sr-only"> {{ $report->report_id }}</span>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-rs-line px-4 py-3">{{ $reports->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
