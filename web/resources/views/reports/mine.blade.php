@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="My reports" heading="My reports" subheading="Open a report to see what you sent and how far it has gone.">
    <x-slot:actions>
        {{-- The one amber action for a public account: sending a new report. --}}
        <a href="{{ route('reports.create') }}" class="btn btn-accent"><x-lucide-siren aria-hidden="true" />New report</a>
    </x-slot:actions>
    @if ($caseError)
        <div class="notice notice-info mb-3" role="status">
            <x-lucide-info aria-hidden="true" />
            <p>{{ $caseError }} Case progress is hidden until it is back; report statuses are current.</p>
        </div>
    @endif

    <section class="card" aria-label="Your reports">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($reports->isEmpty())
            <div class="p-5 text-center">
                <p class="font-semibold">You have not sent any reports yet.</p>
                <p class="mt-1 text-sm text-rs-muted">Use New report above; you can follow it here as the traffic police review it.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $reports->count() }} reports, newest first</caption>
                    <thead><tr><th scope="col">Report</th><th scope="col">Type</th><th scope="col">Where</th><th scope="col">Sent</th><th scope="col">Status</th><th scope="col">Case</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
                    <tbody>
                    @foreach ($reports as $report)
                        @php($case = $report->case_id ? $cases->get($report->case_id) : null)
                        <tr>
                            <td class="id">{{ $report->report_id }}</td>
                            <td class="whitespace-nowrap">{{ $report->report_type }}</td>
                            <td class="min-w-48 [overflow-wrap:anywhere]">{{ $report->location_description }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ Carbon::parse($report->date_submitted)->format('j M Y') }}</td>
                            <td><x-status-badge :status="$report->status" /></td>
                            <td class="whitespace-nowrap">{{ $case ? $case->case_status_name : ($report->case_id ? $report->case_id : '-') }}</td>
                            <td class="text-right"><x-open-button :href="route('reports.show', $report->report_id)" :label="$report->report_id" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-layouts.portal>
