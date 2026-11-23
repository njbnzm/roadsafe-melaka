@php use Illuminate\Support\Carbon; @endphp
<x-layouts.portal title="Violations" heading="Traffic violations" subheading="From patrols and accident cases, stored in the Traffic Enforcement database (PostgreSQL, Ubuntu VM).">
    <form method="GET" action="{{ route('police.violations.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4" role="search">
        <div class="field min-w-48">
            <label for="type">Offence</label>
            <select id="type" name="type" class="input">
                <option value="">All offences</option>
                @foreach ($data['types'] ?? [] as $id => $name)<option value="{{ $id }}" @selected($type === $id)>{{ $name }}</option>@endforeach
            </select>
        </div>
        <div class="field min-w-44">
            <label for="outcome">Outcome</label>
            <select id="outcome" name="outcome" class="input">
                <option value="">Any outcome</option>
                <option value="none" @selected($outcome === 'none')>Not recorded yet</option>
                @foreach (\App\Http\Controllers\Police\ViolationController::OUTCOME_TYPES as $s)<option value="{{ $s }}" @selected($outcome === $s)>{{ $s }}</option>@endforeach
            </select>
        </div>
        <div class="field min-w-44">
            <label for="source">Found during</label>
            <select id="source" name="source" class="input">
                <option value="">Patrols and cases</option>
                <option value="patrol" @selected($source === 'patrol')>Patrols and roadblocks</option>
                <option value="case" @selected($source === 'case')>Accident cases</option>
            </select>
        </div>
        <div class="field min-w-52 flex-1">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="{{ $search }}" class="input" placeholder="Name, IC, plate, case ID or road">
        </div>
        <button type="submit" class="btn btn-primary"><x-lucide-search aria-hidden="true" />Show violations</button>
        @if ($type || $outcome || $source || $search !== '')
            <a href="{{ route('police.violations.index') }}" class="btn btn-outline">Clear</a>
        @endif
    </form>

    <section class="card" aria-label="Violations">
        @if ($error)
            <x-db-error :message="$error" />
        @elseif ($data['violations']->isEmpty())
            <p class="p-8 text-center text-rs-muted">No violations match these filters.</p>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <caption class="sr-only">{{ $data['violations']->total() }} violations, newest first</caption>
                    <thead><tr><th scope="col">Violation</th><th scope="col">Offender</th><th scope="col">Date</th><th scope="col">Found during</th><th scope="col">Outcome</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
                    <tbody>
                    @foreach ($data['violations'] as $v)
                        <tr>
                            <td><span class="id">{{ $v->violation_id }}</span><span class="block min-w-40">{{ $v->violation_name }}</span></td>
                            <td class="min-w-40">{{ $v->offender_name }}@if ($v->vehicle_plate)<span class="block text-xs text-rs-muted">{{ $v->vehicle_plate }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ Carbon::parse($v->violation_date)->format('j M Y') }}</td>
                            <td class="min-w-48">
                                @if ($v->case_id)
                                    Case {{ $v->case_id }}
                                @else
                                    {{ $v->activity_name ?? $v->activity_id }}
                                @endif
                            </td>
                            <td>@if ($v->outcome_type){{ $v->outcome_type }}@else<span class="text-rs-muted">Not recorded</span>@endif</td>
                            <td class="text-right"><a href="{{ route('police.violations.show', $v->violation_id) }}" class="btn btn-outline btn-sm">Open<span class="sr-only"> {{ $v->violation_id }}</span></a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-rs-line px-4 py-3">{{ $data['violations']->links() }}</div>
        @endif
    </section>
</x-layouts.portal>
