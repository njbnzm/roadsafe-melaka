@php
    use Illuminate\Support\Carbon;
    use App\Http\Controllers\It\SystemController as S;
    $heading = fn ($key) => ucfirst(str_replace('_', ' ', $key));
@endphp
<x-layouts.portal title="System overview" heading="System overview"
                  subheading="Each panel calls a stored procedure (MySQL, SQL Server) or function (PostgreSQL) on one member's database.">

    {{-- Accounts to review: the IT officer cannot read reports, so these are account-level signals only. --}}
    <section class="card mb-6" aria-labelledby="review-heading">
        <div class="card-head"><h2 id="review-heading">Accounts to review</h2><span class="source-tag">SQL Server and audit trail</span></div>
        @if ($flags['reportsError'])
            <x-db-error :message="$flags['reportsError']" />
        @endif
        @if ($flags['accounts']->isEmpty() && $flags['failedLogins']->isEmpty())
            <p class="p-4 text-sm text-rs-muted">Nothing unusual. An account appears here when {{ S::REJECTED_LIMIT }} or more of its reports are rejected by police in 30 days,
                when it sends {{ S::BURST_LIMIT }} or more reports in 24 hours, or when someone fails to sign in to it {{ S::FAILED_LOGIN_LIMIT }} times in 24 hours.</p>
        @else
            <ul class="px-4 pb-2">
                @foreach ($flags['accounts'] as $f)
                    <li class="flex flex-wrap items-start justify-between gap-3 border-t border-rs-line py-3 first:border-t-0">
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $f['account']->full_name }} <span class="font-normal text-rs-muted">· IC {{ $f['account']->ic_number }}</span></p>
                            <p class="text-sm text-rs-muted">{{ $f['account']->email }} · {{ $f['account']->account_status }}</p>
                            <ul class="mt-1 list-disc pl-5 text-sm">@foreach ($f['why'] as $why)<li>{{ $why }}</li>@endforeach</ul>
                        </div>
                        <a href="{{ route('it.users.show', $f['user_id']) }}" class="btn btn-outline btn-sm">Open account<span class="sr-only"> of {{ $f['account']->full_name }}</span></a>
                    </li>
                @endforeach
                @foreach ($flags['failedLogins'] as $f)
                    <li class="border-t border-rs-line py-3 first:border-t-0">
                        <p class="font-semibold"><x-lucide-shield-alert class="mr-1 inline size-4 text-rs-red" aria-hidden="true" />{{ $f->total }} failed sign-ins in 24 hours</p>
                        <p class="text-sm text-rs-muted">{{ $f->details }} · last at {{ Carbon::parse($f->last_at)->format('j M, g:i a') }}</p>
                    </li>
                @endforeach
            </ul>
            <p class="border-t border-rs-line px-4 py-3 text-sm text-rs-muted">These are signs to check, not proof. Before suspending a public account, ask the traffic police whether the rejected reports were false or abusive. Write the reason when you suspend.</p>
        @endif
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach ($panels as $connection => $panel)
            <section class="card min-w-0" aria-labelledby="db-{{ $connection }}">
                <div class="card-head">
                    <h2 id="db-{{ $connection }}">{{ $panel['label'] }}</h2>
                    @if ($panel['error'])
                        <span class="badge badge-rejected">Not reachable</span>
                    @else
                        <span class="badge badge-verified">Online · {{ $panel['ms'] }} ms</span>
                    @endif
                </div>
                <p class="px-4 pt-3 text-xs text-rs-muted"><code class="rounded bg-rs-canvas px-1.5 py-0.5">{{ $panel['call'] }}</code></p>
                @if ($panel['error'])
                    <x-db-error :message="$panel['error']" />
                @elseif ($panel['rows']->isEmpty())
                    <p class="p-4 text-sm text-rs-muted">The procedure returned no rows.</p>
                @else
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr>@foreach (array_keys($panel['rows']->first()) as $col)<th scope="col">{{ $heading($col) }}</th>@endforeach</tr></thead>
                            <tbody>
                            @foreach ($panel['rows'] as $row)
                                <tr>@foreach ($row as $value)<td class="tabular-nums">{{ $value ?? '–' }}</td>@endforeach</tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endforeach

        <section class="card min-w-0" aria-labelledby="activity-heading">
            <div class="card-head"><h2 id="activity-heading">Activity in the last 7 days</h2>
                <a href="{{ route('it.audit') }}" class="text-sm font-semibold text-rs-blue underline">Audit trail</a></div>
            <p class="px-4 pt-3 text-xs text-rs-muted"><code class="rounded bg-rs-canvas px-1.5 py-0.5">CALL sp_GetAuditActivity(7)</code></p>
            @if ($activity->isEmpty())
                <p class="p-4 text-sm text-rs-muted">Nothing recorded in the last 7 days.</p>
            @else
                <ul class="grid gap-1 p-4 text-sm">
                    @foreach ($activity as $row)
                        <li class="flex justify-between gap-3"><a href="{{ route('it.audit', ['action' => $row['action']]) }}" class="text-rs-blue underline">{{ $row['action'] }}</a><span class="tabular-nums">{{ $row['total'] }}</span></li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.portal>
