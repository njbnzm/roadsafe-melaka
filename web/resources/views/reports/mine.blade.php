<x-layouts.public title="My reports">
    <div class="mx-auto max-w-5xl px-4 py-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold sm:text-3xl">My reports</h1>
                <div class="lane-line mt-3" aria-hidden="true"></div>
            </div>
        </div>

        <div class="mt-6"><x-flash /></div>

        @if ($error)
            <div class="card"><x-db-error :message="$error" /></div>
        @elseif ($reports->isEmpty())
            <div class="card p-8 text-center">
                <x-lucide-file-warning class="mx-auto size-10 text-rs-navy-200" aria-hidden="true" />
                <p class="mt-3 font-semibold">You have not sent any reports yet.</p>
                <p class="mt-1 text-rs-muted">When you report an accident, you can follow it here as the traffic police review it.</p>
                <a href="{{ route('reports.create') }}" class="btn btn-accent mt-5"><x-lucide-siren aria-hidden="true" />Report an accident</a>
            </div>
        @else
            @if ($caseError)
                <div class="notice notice-info mb-4" role="status">
                    <x-lucide-info aria-hidden="true" />
                    <p>{{ $caseError }} Case progress is hidden until it is back; report statuses below are current.</p>
                </div>
            @endif

            <ul class="grid gap-3">
                @foreach ($reports as $report)
                    @php($case = $report->case_id ? $cases->get($report->case_id) : null)
                    <li class="card p-4 sm:p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-bold tabular-nums text-rs-navy">{{ $report->report_id }}</p>
                                <p class="mt-0.5 font-semibold">{{ $report->report_type }}</p>
                                <p class="text-sm text-rs-muted [overflow-wrap:anywhere]">{{ $report->location_description }}</p>
                            </div>
                            <x-status-badge :status="$report->status" />
                        </div>
                        <ol class="mt-4 grid gap-2 border-t border-rs-line pt-3 text-sm sm:grid-cols-3">
                            <li><span class="text-rs-muted">Sent</span><br>{{ \Illuminate\Support\Carbon::parse($report->date_submitted)->format('j M Y, g:i a') }}</li>
                            <li>
                                <span class="text-rs-muted">Police review</span><br>
                                @if ($report->status === 'Pending')
                                    Waiting
                                @else
                                    {{ $report->status }} on {{ \Illuminate\Support\Carbon::parse($report->verification_date)->format('j M Y') }}
                                @endif
                            </li>
                            <li>
                                <span class="text-rs-muted">Case</span><br>
                                @if ($case)
                                    {{ $case->case_id }} · {{ $case->case_status_name }}
                                @elseif ($report->case_id)
                                    {{ $report->case_id }}
                                @elseif ($report->status === 'Rejected')
                                    No case opened
                                @else
                                    Opens after verification
                                @endif
                            </li>
                        </ol>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts.public>
