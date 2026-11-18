@php
    use Illuminate\Support\Carbon;
    use App\Http\Controllers\Police\ViolationController as V;
@endphp
<x-layouts.portal :title="$violation->violation_id" :heading="$violation->violation_name"
                  :subheading="$violation->violation_id.' · '.Carbon::parse($violation->violation_date)->format('D j M Y, g:i a')">
    <p class="-mt-3 mb-5"><a href="{{ route('police.violations.index') }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-rs-blue underline">
        <x-lucide-arrow-left class="size-4" aria-hidden="true" />Back to violations</a></p>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1.5fr)_minmax(300px,1fr)]">
        <div class="grid content-start gap-6">
            <section class="card" aria-labelledby="outcome-heading">
                <div class="card-head">
                    <h2 id="outcome-heading">Outcome</h2>
                    <button type="button" class="btn btn-sm {{ $outcomes->isEmpty() ? 'btn-primary' : 'btn-outline' }}" data-dialog-open="outcome-dialog">
                        <x-lucide-gavel aria-hidden="true" />{{ $outcomes->isEmpty() ? 'Record outcome' : 'Add another outcome' }}</button>
                </div>
                @if ($outcomes->isEmpty())
                    <p class="p-4 text-sm text-rs-muted">No outcome yet. Record whether a summons was issued, a warning given, the vehicle impounded or the case sent to court.</p>
                @else
                    <ul class="px-4">
                        @foreach ($outcomes as $o)
                            <li class="border-t border-rs-line py-3 first:border-t-0">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p class="font-semibold">{{ $o->outcome_type }} <span class="font-normal text-rs-muted">· {{ $o->outcome_id }}</span></p>
                                        <p class="text-sm text-rs-muted">{{ Carbon::parse($o->outcome_date)->format('j M Y') }} · recorded by {{ $names[$o->recorded_by_traffic_police_id] ?? $o->recorded_by_traffic_police_id }}</p>
                                        @if ($o->description)<p class="text-sm">{{ $o->description }}</p>@endif
                                    </div>
                                    <x-status-badge :status="$o->outcome_status" />
                                </div>
                                <form method="POST" action="{{ route('police.violations.outcomes.update', [$violation->violation_id, $o->outcome_id]) }}" class="mt-2 flex flex-wrap items-end gap-3">
                                    @csrf @method('PATCH')
                                    <div class="field">
                                        <label for="status-{{ $o->outcome_id }}">Update status</label>
                                        <select id="status-{{ $o->outcome_id }}" name="outcome_status" class="input">
                                            @foreach (V::OUTCOME_STATUSES as $s)<option value="{{ $s }}" @selected($o->outcome_status === $s)>{{ $s }}</option>@endforeach
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn-outline">Save<span class="sr-only"> {{ $o->outcome_id }}</span></button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card" aria-labelledby="evidence-heading">
                <div class="card-head">
                    <h2 id="evidence-heading">Evidence</h2>
                    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="evidence-dialog"><x-lucide-upload aria-hidden="true" />Upload</button>
                </div>
                @if ($evidence->isEmpty())
                    <p class="p-4 text-sm text-rs-muted">No evidence yet, such as a photo, speed camera reading or breathalyser result.</p>
                @else
                    <ul class="grid gap-2 p-4 text-sm">
                        @foreach ($evidence as $e)
                            <li>
                                <a href="{{ route('police.violations.evidence.file', [$violation->violation_id, $e->violation_evidence_id]) }}" target="_blank" rel="noopener"
                                   class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">{{ $e->violation_evidence_id }}: {{ $e->evidence_type }}<span class="sr-only"> (opens in a new tab)</span></a>
                                <span class="block text-rs-muted">{{ $e->description ?: 'No description' }} · {{ Carbon::parse($e->uploaded_at)->format('j M Y') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <div class="grid content-start gap-6">
            <section class="card p-4" aria-labelledby="details-heading">
                <h2 id="details-heading" class="font-semibold">Details</h2>
                <dl class="mt-3 grid gap-3 text-sm">
                    <div><dt class="text-rs-muted">Offence</dt><dd>{{ $violation->violation_name }}@if ($violation->type_description)<span class="block text-rs-muted">{{ $violation->type_description }}</span>@endif</dd></div>
                    @if ($violation->description)<div><dt class="text-rs-muted">What happened</dt><dd class="[overflow-wrap:anywhere]">{{ $violation->description }}</dd></div>@endif
                    @if ($violation->activity_id)
                        <div><dt class="text-rs-muted">Found during</dt>
                            <dd><a href="{{ route('police.patrols.show', $violation->activity_id) }}" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">{{ $violation->activity_id }}: {{ $violation->activity_name }}</a></dd></div>
                    @endif
                </dl>
            </section>

            @if ($violation->case_id || $violation->identity_id)
                <section class="card p-4" aria-labelledby="case-heading">
                    <div class="flex items-center justify-between gap-2"><h2 id="case-heading" class="font-semibold">Accident case</h2><span class="source-tag">Case DB, MySQL</span></div>
                    @if ($offenderError)
                        <p class="mt-2 text-sm text-rs-red">{{ $offenderError }} Showing IDs only: case {{ $violation->case_id }}, person {{ $violation->identity_id }}.</p>
                    @else
                        <dl class="mt-3 grid gap-3 text-sm">
                            @if ($offender['case'])
                                <div><dt class="text-rs-muted">Case</dt>
                                    <dd><a href="{{ route('police.cases.show', $offender['case']->case_id) }}" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">{{ $offender['case']->case_id }}: {{ $offender['case']->case_name }}</a></dd></div>
                            @endif
                            @if ($offender['person'])
                                <div><dt class="text-rs-muted">Offender</dt>
                                    <dd><span class="font-semibold">{{ $offender['person']->full_name }}</span> ({{ $offender['person']->identity_id }})
                                        <span class="block text-rs-muted">{{ $offender['person']->role_name }}@if ($offender['person']->vehicle_plate_number_id), {{ $offender['person']->vehicle_plate_number_id }}@endif @if ($offender['person']->contact_info) · {{ $offender['person']->contact_info }}@endif</span></dd></div>
                            @endif
                        </dl>
                    @endif
                </section>
            @endif
        </div>
    </div>

    <x-dialog id="outcome-dialog" title="Record the outcome of {{ $violation->violation_id }}" bag="outcome">
        <form method="POST" action="{{ route('police.violations.outcomes', $violation->violation_id) }}" class="grid gap-4 p-5" data-submitting="Saving...">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="field">
                    <label for="outcome_type">Outcome</label>
                    <select id="outcome_type" name="outcome_type" autofocus class="input">
                        @foreach (V::OUTCOME_TYPES as $t)<option value="{{ $t }}" @selected(old('outcome_type') === $t)>{{ $t }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="outcome_status">Status</label>
                    <select id="outcome_status" name="outcome_status" class="input">
                        @foreach (V::OUTCOME_STATUSES as $s)<option value="{{ $s }}" @selected(old('outcome_status', 'Pending') === $s)>{{ $s }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="outcome-description">Notes</label>
                <input id="outcome-description" name="description" type="text" maxlength="500" class="input" value="{{ old('description') }}" placeholder="e.g. Summons number, court date">
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Save outcome</span></button>
            </div>
        </form>
    </x-dialog>

    <x-dialog id="evidence-dialog" title="Upload evidence for {{ $violation->violation_id }}" bag="evidence">
        <form method="POST" action="{{ route('police.violations.evidence', $violation->violation_id) }}" enctype="multipart/form-data" class="grid gap-4 p-5" data-submitting="Uploading...">
            @csrf
            <div class="field">
                <label for="v-evidence-file">File <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="v-evidence-file" name="file" type="file" required autofocus accept=".jpg,.jpeg,.png,.webp,.pdf,.mp4" class="input py-2"
                       aria-describedby="v-evidence-help @error('file', 'evidence') v-evidence-error @enderror" @error('file', 'evidence') aria-invalid="true" @enderror>
                <p id="v-evidence-help" class="field-help">Photo, PDF or MP4 video, up to 20 MB.</p>
                @error('file', 'evidence') <p id="v-evidence-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="v-evidence-type">Type</label>
                <select id="v-evidence-type" name="evidence_type" class="input">
                    @foreach (V::EVIDENCE_TYPES as $t)<option value="{{ $t }}" @selected(old('evidence_type') === $t)>{{ $t }}</option>@endforeach
                </select>
            </div>
            <div class="field">
                <label for="v-evidence-description">Description</label>
                <input id="v-evidence-description" name="description" type="text" maxlength="500" class="input" value="{{ old('description') }}">
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Upload</span></button>
            </div>
        </form>
    </x-dialog>
</x-layouts.portal>
