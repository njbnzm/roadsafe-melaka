@php
    use Illuminate\Support\Carbon;
    use App\Http\Controllers\Police\ViolationController as V;
@endphp
<x-layouts.portal :title="$violation->violation_id" :heading="$violation->violation_name"
                  :subheading="$violation->violation_id.' · '.Carbon::parse($violation->violation_date)->format('D j M Y, g:i a')">
    <nav aria-label="Breadcrumb" class="-mt-1 mb-2 text-sm"><a href="{{ route('police.violations.index') }}" class="font-semibold text-rs-blue underline">Violations</a>
        <span class="text-rs-muted">/ {{ $violation->violation_id }}</span></nav>

    <div class="grid gap-3 xl:grid-cols-[minmax(0,1.5fr)_minmax(300px,1fr)]">
        <div class="grid content-start gap-3">
            <section class="card" aria-labelledby="outcome-heading">
                <div class="card-head">
                    <h2 id="outcome-heading">Outcome</h2>
                    <button type="button" class="btn btn-sm {{ $outcomes->isEmpty() ? 'btn-primary' : 'btn-outline' }}" data-dialog-open="outcome-dialog">
                        <x-lucide-gavel aria-hidden="true" />{{ $outcomes->isEmpty() ? 'Record outcome' : 'Add another outcome' }}</button>
                </div>
                @if ($outcomes->isEmpty())
                    <p class="p-3 text-sm text-rs-muted">No outcome yet. Record whether a summons was issued, a warning given, the vehicle impounded or the case sent to court.</p>
                @else
                    <ul class="px-3">
                        @foreach ($outcomes as $o)
                            <li class="border-t border-rs-line py-2 first:border-t-0">
                                <p class="font-semibold">{{ $o->outcome_type }}</p>
                                <p class="text-sm text-rs-muted">{{ Carbon::parse($o->outcome_date)->format('j M Y') }} · recorded by {{ $names[$o->recorded_by_traffic_police_id] ?? 'an officer' }}</p>
                                @if ($o->description)<p class="mt-1 text-sm">{{ $o->description }}</p>@endif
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
                    <p class="p-3 text-sm text-rs-muted">No evidence yet, such as a photo, speed camera reading or breathalyser result.</p>
                @else
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th scope="col">Type</th><th scope="col">Description</th><th scope="col">Added</th><th scope="col"><span class="sr-only">File</span></th></tr></thead>
                            <tbody>
                            @foreach ($evidence as $e)
                                <tr>
                                    <td class="whitespace-nowrap font-semibold">{{ $e->evidence_type }}</td>
                                    <td class="min-w-40 [overflow-wrap:anywhere]">{{ $e->description ?: '-' }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ Carbon::parse($e->uploaded_at)->format('j M Y') }}</td>
                                    <td class="text-right"><x-open-button :href="route('police.violations.evidence.file', [$violation->violation_id, $e->violation_evidence_id])" new-tab :label="$e->violation_evidence_id" /></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <div class="grid content-start gap-3">
            <section class="card p-3" aria-labelledby="details-heading">
                <h2 id="details-heading" class="font-semibold">Details</h2>
                <dl class="mt-3 grid gap-3 text-sm">
                    <div><dt class="text-rs-muted">Offender</dt>
                        <dd><span class="font-semibold">{{ $violation->offender_name }}</span>
                            @if ($violation->vehicle_plate)<span class="block text-rs-muted">Plate {{ $violation->vehicle_plate }}</span>@endif</dd></div>
                    <div><dt class="text-rs-muted">Offence</dt><dd>{{ $violation->violation_name }}@if ($violation->type_description)<span class="block text-rs-muted">{{ $violation->type_description }}</span>@endif</dd></div>
                    @if ($violation->description)<div><dt class="text-rs-muted">Description</dt><dd class="[overflow-wrap:anywhere]">{{ $violation->description }}</dd></div>@endif
                    @if ($violation->activity_id)
                        <div><dt class="text-rs-muted">Found during</dt>
                            <dd><a href="{{ route('police.patrols.show', $violation->activity_id) }}" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">{{ $violation->activity_id }}: {{ $violation->activity_name }}</a></dd></div>
                    @endif
                </dl>
            </section>

            @if ($violation->case_id || $violation->identity_id)
                <section class="card p-3" aria-labelledby="case-heading">
                    <div class="flex items-center justify-between gap-2"><h2 id="case-heading" class="font-semibold">Accident case</h2></div>
                    @if ($offenderError)
                        <p class="mt-2 text-sm text-rs-red">{{ $offenderError }} Case {{ $violation->case_id }}.</p>
                    @else
                        <dl class="mt-3 grid gap-3 text-sm">
                            @if ($offender['case'])
                                <div><dt class="text-rs-muted">Case</dt>
                                    <dd><a href="{{ route('police.cases.show', $offender['case']->case_id) }}" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">{{ $offender['case']->case_id }}: {{ $offender['case']->case_name }}</a></dd></div>
                            @endif
                            @if ($offender['person'])
                                <div><dt class="text-rs-muted">Offender</dt>
                                    <dd><span class="font-semibold">{{ $offender['person']->full_name }}</span>
                                        <span class="block text-rs-muted">{{ $offender['person']->role_name }}@if ($offender['person']->vehicle_plate_number_id), {{ $offender['person']->vehicle_plate_number_id }}@endif @if ($offender['person']->contact_info) · {{ $offender['person']->contact_info }}@endif</span></dd></div>
                            @endif
                        </dl>
                    @endif
                </section>
            @endif
        </div>
    </div>

    <x-dialog id="outcome-dialog" title="Record the outcome of {{ $violation->violation_id }}" bag="outcome">
        <form method="POST" action="{{ route('police.violations.outcomes', $violation->violation_id) }}" class="grid gap-3 p-4" data-submitting="Saving...">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="field">
                    <label for="outcome_type">Outcome</label>
                    <select id="outcome_type" name="outcome_type" autofocus class="input">
                        @foreach (V::OUTCOME_TYPES as $t)<option value="{{ $t }}" @selected(old('outcome_type') === $t)>{{ $t }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="outcome-description">Notes</label>
                <input id="outcome-description" name="description" type="text" maxlength="500" class="input" value="{{ old('description') }}" placeholder="e.g. Summons no. MLK123456, or Ayer Keroh Magistrate's Court, 12 Jan 2027">
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Save outcome</span></button>
            </div>
        </form>
    </x-dialog>

    <x-dialog id="evidence-dialog" title="Upload evidence for {{ $violation->violation_id }}" bag="evidence">
        <form method="POST" action="{{ route('police.violations.evidence', $violation->violation_id) }}" enctype="multipart/form-data" class="grid gap-3 p-4" data-submitting="Uploading...">
            @csrf
            <div class="field">
                <label for="v-evidence-file">File <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="v-evidence-file" name="file" type="file" required autofocus accept=".jpg,.jpeg,.png,.webp,.pdf" class="input py-2"
                       aria-describedby="v-evidence-help @error('file', 'evidence') v-evidence-error @enderror" @error('file', 'evidence') aria-invalid="true" @enderror>
                <p id="v-evidence-help" class="field-help">A photo (JPG, PNG, WebP) or a PDF, up to 20 MB.</p>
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
