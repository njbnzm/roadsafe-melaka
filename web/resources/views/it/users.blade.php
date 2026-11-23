<x-layouts.portal title="Users" heading="Users" subheading="Every account in the User Management database (MySQL, Exabytes).">
    <div class="mb-4 flex justify-end">
        <a href="{{ route('it.users.create') }}" class="btn btn-primary"><x-lucide-user-plus aria-hidden="true" />Add a user</a>
    </div>

    <form method="GET" action="{{ route('it.users') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4" role="search">
        <div class="field min-w-44">
            <label for="role">Role</label>
            <select id="role" name="role" class="input">
                <option value="">All roles</option>
                @foreach (\App\Models\User::ROLE_LABELS as $id => $label)
                    <option value="{{ $id }}" @selected($role === $id)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field min-w-40">
            <label for="status">Status</label>
            <select id="status" name="status" class="input">
                <option value="">Any status</option>
                @foreach (\App\Http\Controllers\It\UserController::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ $s }}</option>@endforeach
            </select>
        </div>
        <div class="field min-w-56 flex-1">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="{{ $search }}" class="input" placeholder="Name, email or IC number">
        </div>
        <button type="submit" class="btn btn-primary"><x-lucide-search aria-hidden="true" />Show users</button>
        @if ($search !== '' || $role || $status)
            <a href="{{ route('it.users') }}" class="btn btn-outline">Clear</a>
        @endif
    </form>

    <section class="card" aria-label="Accounts">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($users->isEmpty())
            <p class="p-8 text-center text-rs-muted">No accounts match these filters.</p>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $users->total() }} accounts</caption>
                    <thead><tr><th scope="col">User</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Agency</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
                    <tbody>
                    @foreach ($users as $u)
                        <tr>
                            <td><span class="block min-w-36 font-semibold">{{ $u->full_name }}</span><span class="block text-xs tabular-nums text-rs-muted">IC {{ $u->ic_number }}</span></td>
                            <td class="[overflow-wrap:anywhere]">{{ $u->email }}</td>
                            <td class="whitespace-nowrap">{{ $u->role_name }}@if ($u->job_title)<span class="block text-xs text-rs-muted">{{ $u->job_title }}</span>@endif</td>
                            <td class="min-w-40">{{ $u->organization_name ?? 'Public' }}</td>
                            <td><x-status-badge :status="$u->account_status" /></td>
                            <td class="text-right"><a href="{{ route('it.users.show', $u->user_id) }}" class="btn btn-outline btn-sm">Open<span class="sr-only"> {{ $u->full_name }}</span></a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-rs-line px-4 py-3">{{ $users->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
