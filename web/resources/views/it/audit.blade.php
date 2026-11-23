@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Audit trail" heading="Audit trail"
                  subheading="Every sign-in, change and backup across the system, newest first. Stored in AUDIT_LOG (User database, MySQL).">
    <form method="GET" action="{{ route('it.audit') }}" class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[repeat(5,minmax(0,1fr))_auto] lg:items-end" role="search">
        <div class="field">
            <label for="module">Module</label>
            <select id="module" name="module" class="input">
                <option value="">All modules</option>
                @foreach ($data['modules'] ?? [] as $m)<option value="{{ $m }}" @selected($filters['module'] === $m)>{{ $m }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="action">Action</label>
            <select id="action" name="action" class="input">
                <option value="">All actions</option>
                @foreach ($data['actions'] ?? [] as $a)<option value="{{ $a }}" @selected($filters['action'] === $a)>{{ $a }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="who">Person or record</label>
            <input id="who" name="who" type="search" value="{{ $filters['who'] }}" class="input" placeholder="Name, email, IC or ID">
        </div>
        <div class="field">
            <label for="from">From</label>
            <input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="input">
        </div>
        <div class="field">
            <label for="to">To</label>
            <input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="input">
        </div>
        <div class="flex gap-2">
            <button type="submit" class="btn btn-primary">Filter</button>
            @if (array_filter($filters))<a href="{{ route('it.audit') }}" class="btn btn-outline">Clear</a>@endif
        </div>
    </form>

    <section class="card" aria-label="Audit entries">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($data['entries']->isEmpty())
            <p class="p-8 text-center text-rs-muted">No entries match these filters.</p>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $data['entries']->total() }} audit entries, newest first</caption>
                    <thead><tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">Action</th><th scope="col">Record</th><th scope="col">Details</th><th scope="col">IP address</th></tr></thead>
                    <tbody>
                    @foreach ($data['entries'] as $e)
                        <tr>
                            <td class="whitespace-nowrap">{{ Carbon::parse($e->created_at)->format('j M Y') }}<span class="block text-xs text-rs-muted">{{ Carbon::parse($e->created_at)->format('g:i:s a') }}</span></td>
                            <td class="min-w-40">@if ($e->full_name){{ $e->full_name }}<span class="block text-xs text-rs-muted">{{ $e->role_name }}</span>@else<span class="text-rs-muted">Not signed in</span>@endif</td>
                            <td class="min-w-36">{{ $e->action }}<span class="block text-xs text-rs-muted">{{ $e->module }}</span></td>
                            <td class="id whitespace-nowrap">{{ $e->record_id }}</td>
                            <td class="min-w-56 [overflow-wrap:anywhere]">{{ $e->details }}</td>
                            <td class="whitespace-nowrap text-sm tabular-nums">{{ $e->ip_address }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-rs-line px-4 py-3">{{ $data['entries']->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
