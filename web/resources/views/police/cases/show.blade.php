@php
    use Illuminate\Support\Carbon;
    $closed = $case->case_status_id === \App\Http\Controllers\Police\CaseController::CLOSED;
    $date = fn ($value, $format = 'j M Y') => $value ? Carbon::parse($value)->format($format) : '';
    $person = fn ($id) => $names[$id] ?? $id;
@endphp
<x-layouts.portal :title="$case->case_id" :heading="$case->case_name" :subheading="$case->case_id.' · opened '.$date($case->created_date, 'j M Y, g:i a')">
    <p class="-mt-3 mb-5"><a href="{{ route('police.cases.index') }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-rs-blue underline">
        <x-lucide-arrow-left class="size-4" aria-hidden="true" />Back to cases</a></p>

    {{-- Status bar: the one decision an officer makes most often on this page. --}}
    <section class="card mb-6 flex flex-wrap items-end justify-between gap-4 p-4" aria-labelledby="status-heading">
        <div>
            <h2 id="status-heading" class="text-sm font-semibold text-rs-muted">Case status</h2>
            <div class="mt-1.5 flex flex-wrap items-center gap-3">
                <x-status-badge :status="$case->case_status_name" class="text-sm" />
                <span class="text-sm text-rs-muted">Updated {{ Carbon::parse($case->updated_date)->diffForHumans() }}@if ($closed) · closed {{ $date($case->closed_date) }}@endif</span>
            </div>
        </div>
        <form method="POST" action="{{ route('police.cases.status', $case->case_id) }}" class="flex flex-wrap items-end gap-3" data-submitting="Saving...">
            @csrf
            <div class="field">
                <label for="case_status_id">Change status to</label>
                <select id="case_status_id" name="case_status_id" class="input min-w-52">
                    @foreach ($lookups['statuses'] as $id => $name)
                        <option value="{{ $id }}" @selected($case->case_status_id === $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><span data-label>Save status</span></button>
        </form>
    </section>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1.7fr)_minmax(300px,1fr)]">
        <div class="grid content-start gap-6">

            {{-- Investigation log --}}
            <section class="card" aria-labelledby="log-heading">
                <div class="card-head"><h2 id="log-heading">Investigation log</h2><span class="source-tag">{{ $logs->count() }} {{ Str::plural('entry', $logs->count()) }}</span></div>
                <form method="POST" action="{{ route('police.cases.logs', $case->case_id) }}" class="grid gap-3 border-b border-rs-line p-4" data-submitting="Adding...">
                    @csrf
                    <div class="field">
                        <label for="findings">Add a finding</label>
                        <textarea id="findings" name="findings" rows="3" maxlength="1000" class="input"
                                  placeholder="Site visit, statements taken, CCTV requested..."
                                  @error('findings', 'log') aria-invalid="true" aria-describedby="findings-error" @enderror>{{ old('findings') }}</textarea>
                        @error('findings', 'log') <p id="findings-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div><button type="submit" class="btn btn-primary"><span data-label>Add to log</span></button></div>
                </form>
                @if ($logs->isEmpty())
                    <p class="p-4 text-sm text-rs-muted">No findings yet. The first one moves an Open case to Under Investigation.</p>
                @else
                    <ol class="px-4 pb-2">
                        @foreach ($logs as $log)
                            <li class="border-t border-rs-line py-3 first:border-t-0">
                                <p class="text-sm text-rs-muted">{{ $date($log->log_date, 'j M Y, g:i a') }} · {{ $person($log->officer_id) }} · {{ $log->log_id }}</p>
                                <p class="mt-0.5 whitespace-pre-line [overflow-wrap:anywhere]">{{ $log->findings }}</p>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            {{-- People --}}
            <section class="card" aria-labelledby="people-heading">
                <div class="card-head">
                    <h2 id="people-heading">People involved</h2>
                    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="person-dialog">Add person</button>
                </div>
                @if ($people->isEmpty())
                    <p class="p-4 text-sm text-rs-muted">No drivers, riders, passengers or witnesses recorded yet.</p>
                @else
                    <ul class="px-4 pb-2">
                        @foreach ($people as $p)
                            <li class="border-t border-rs-line py-3 first:border-t-0">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-semibold">{{ $p->full_name }} <span class="font-normal text-rs-muted">· {{ $p->role_name }}@if ($p->vehicle_plate_number_id), {{ $p->vehicle_plate_number_id }}@endif</span></p>
                                        <p class="text-sm text-rs-muted">{{ $p->identity_id }}@if ($p->contact_info) · {{ $p->contact_info }}@endif</p>
                                        @if ($p->description)<p class="text-sm">{{ $p->description }}</p>@endif
                                    </div>
                                    <p class="text-sm">Injury: <strong>{{ $p->injury_status_name }}</strong><br>Legal: <strong>{{ $p->legal_status_name }}</strong></p>
                                </div>
                                <details class="mt-1 text-sm">
                                    <summary class="inline-flex min-h-11 items-center font-semibold text-rs-blue">Update injury or legal status</summary>
                                    <form method="POST" action="{{ route('police.cases.people.update', [$case->case_id, $p->identity_id]) }}" class="mt-2 flex flex-wrap items-end gap-3">
                                        @csrf @method('PATCH')
                                        <div class="field">
                                            <label for="injury-{{ $p->identity_id }}">Injury</label>
                                            <select id="injury-{{ $p->identity_id }}" name="injury_status_id" class="input">
                                                @foreach ($lookups['injuryStatuses'] as $id => $name)<option value="{{ $id }}" @selected($p->injury_status_id === $id)>{{ $name }}</option>@endforeach
                                            </select>
                                        </div>
                                        <div class="field">
                                            <label for="legal-{{ $p->identity_id }}">Legal status</label>
                                            <select id="legal-{{ $p->identity_id }}" name="legal_status_id" class="input">
                                                @foreach ($lookups['legalStatuses'] as $id => $name)<option value="{{ $id }}" @selected($p->legal_status_id === $id)>{{ $name }}</option>@endforeach
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-outline">Save {{ $p->identity_id }}</button>
                                    </form>
                                </details>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Vehicles --}}
            <section class="card" aria-labelledby="vehicles-heading">
                <div class="card-head">
                    <h2 id="vehicles-heading">Vehicles</h2>
                    <button type="button" class="btn btn-outline btn-sm" data-dialog-open="vehicle-dialog">Add vehicle</button>
                </div>
                @if ($vehicles->isEmpty())
                    <p class="p-4 text-sm text-rs-muted">No vehicles recorded yet. Add them before linking a driver or rider.</p>
                @else
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th scope="col">Plate</th><th scope="col">Vehicle</th><th scope="col">Type</th><th scope="col">Damage</th></tr></thead>
                            <tbody>
                            @foreach ($vehicles as $v)
                                <tr><td class="id">{{ $v->vehicle_plate_number_id }}</td><td>{{ $v->vehicle_model }}</td><td>{{ $v->vehicle_type_name }}</td><td>{{ $v->damage_status }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Evidence and statements --}}
            <section class="card" aria-labelledby="evidence-heading">
                <div class="card-head">
                    <h2 id="evidence-heading">Evidence and statements</h2>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="btn btn-outline btn-sm" data-dialog-open="evidence-dialog">Upload evidence</button>
                        <button type="button" class="btn btn-outline btn-sm" data-dialog-open="statement-dialog" @disabled($people->isEmpty())
                                @if ($people->isEmpty()) title="Add a person first" @endif>Record statement</button>
                    </div>
                </div>
                <div class="grid gap-4 p-4 md:grid-cols-2">
                    <div>
                        <h3 class="text-sm font-semibold">Evidence ({{ $evidence->count() }})</h3>
                        @if ($evidence->isEmpty())
                            <p class="mt-1 text-sm text-rs-muted">None yet.</p>
                        @else
                            <ul class="mt-2 grid gap-2 text-sm">
                                @foreach ($evidence as $e)
                                    <li>
                                        <a href="{{ route('police.evidence', $e->evidence_id) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">{{ $e->evidence_id }}: {{ $e->type_name }}<span class="sr-only"> (opens in a new tab)</span></a>
                                        <span class="block text-rs-muted">{{ $e->description ?: 'No description' }} · {{ $e->evidence_stage }} · {{ $date($e->upload_date) }}{{ $e->officer_id ? ' · '.$person($e->officer_id) : ' · from reporter' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold">Statements ({{ $statements->count() }})</h3>
                        @if ($statements->isEmpty())
                            <p class="mt-1 text-sm text-rs-muted">None yet.</p>
                        @else
                            <ul class="mt-2 grid gap-2 text-sm">
                                @foreach ($statements as $s)
                                    <li>
                                        <a href="{{ route('police.cases.statements.file', [$case->case_id, $s->case_statement_id]) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">{{ $s->case_statement_id }}: {{ $s->statement_type }}<span class="sr-only"> (opens in a new tab)</span></a>
                                        <span class="block text-rs-muted">{{ $s->full_name }} · {{ $date($s->recorded_date) }} · taken by {{ $person($s->officer_id) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </section>
        </div>

        <div class="grid content-start gap-6">
            {{-- Officers --}}
            <section class="card" aria-labelledby="officers-heading">
                <div class="card-head"><h2 id="officers-heading">Officers</h2></div>
                <ul class="px-4">
                    @foreach ($assignments as $a)
                        <li class="flex items-center justify-between gap-2 border-t border-rs-line py-3 first:border-t-0">
                            <div class="min-w-0">
                                <p @class(['font-semibold', 'text-rs-muted line-through' => $a->assignment_status === 'Reassigned'])>{{ $person($a->officer_id) }}</p>
                                <p class="text-sm text-rs-muted">{{ $a->role_in_case }} · since {{ $date($a->assigned_date) }} · {{ $a->assignment_status }}</p>
                            </div>
                            @if ($a->assignment_status === 'Active')
                                <form method="POST" action="{{ route('police.cases.officers.remove', [$case->case_id, $a->case_assignment_id]) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-outline btn-sm">Remove<span class="sr-only"> {{ $person($a->officer_id) }}</span></button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($availableOfficers->isNotEmpty())
                    <form method="POST" action="{{ route('police.cases.officers', $case->case_id) }}" class="grid gap-3 border-t border-rs-line p-4" data-submitting="Adding...">
                        @csrf
                        <div class="field">
                            <label for="officer_id">Add an officer</label>
                            <select id="officer_id" name="officer_id" class="input" @error('officer_id', 'officer') aria-invalid="true" aria-describedby="officer_id-error" @enderror>
                                @foreach ($availableOfficers as $id => $name)<option value="{{ $id }}">{{ $name }} ({{ $id }})</option>@endforeach
                            </select>
                            @error('officer_id', 'officer') <p id="officer_id-error" class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="field">
                            <label for="role_in_case">Role</label>
                            <select id="role_in_case" name="role_in_case" class="input">
                                <option value="Assisting Officer">Assisting Officer</option>
                                <option value="Lead Investigator">Lead Investigator (replaces the current lead)</option>
                            </select>
                        </div>
                        <div><button type="submit" class="btn btn-outline"><span data-label>Add officer</span></button></div>
                    </form>
                @endif
            </section>

            {{-- Original report, from SQL Server --}}
            <section class="card overflow-hidden" aria-labelledby="origin-heading">
                <div class="card-head"><h2 id="origin-heading">Original report</h2><span class="source-tag">SQL Server</span></div>
                @if ($originError)
                    <x-db-error :message="$originError" />
                @elseif (! $origin)
                    <p class="p-4 text-sm text-rs-muted">Location {{ $case->location_id }} was not found in the Accident Report database.</p>
                @else
                    <div data-point-map data-lat="{{ $origin->latitude }}" data-lng="{{ $origin->longitude }}" class="h-48" role="region"
                         aria-label="Map pin at {{ $origin->location_description }}"></div>
                    <div class="p-4 text-sm">
                        <p class="font-semibold">{{ $origin->location_description }}</p>
                        <p class="text-rs-muted"><a href="{{ route('police.reports.show', $origin->report_id) }}" class="font-semibold text-rs-blue underline">{{ $origin->report_id }}</a>
                            · {{ $origin->report_type }} · {{ $date($origin->date_submitted, 'j M Y, g:i a') }}</p>
                        <p class="mt-2 [overflow-wrap:anywhere]">"{{ $origin->statement }}"</p>
                        <p class="mt-2 text-rs-muted">Reported by {{ $origin->reporter_name }}, {{ $origin->reporter_contact }}</p>
                    </div>
                @endif
            </section>

            {{-- Road inspections, from PostgreSQL on Windows --}}
            <section class="card" aria-labelledby="inspections-heading">
                <div class="card-head"><h2 id="inspections-heading">Road inspections</h2><span class="source-tag">PostgreSQL</span></div>
                @if ($inspectionsError)
                    <x-db-error :message="$inspectionsError" />
                @elseif ($inspections->isEmpty())
                    <p class="p-4 text-sm text-rs-muted">No road inspection is linked to this case yet. Road inspectors schedule these from their portal.</p>
                @else
                    <ul class="px-4 pb-2">
                        @foreach ($inspections as $i)
                            <li class="border-t border-rs-line py-3 text-sm first:border-t-0">
                                <div class="flex items-start justify-between gap-2"><p class="font-semibold">{{ $i->schedule_id }} · {{ $date($i->inspection_date) }}</p><x-status-badge :status="$i->status" /></div>
                                <p class="text-rs-muted">{{ $person($i->inspector_id) }} · {{ $i->hazards }} {{ Str::plural('hazard', $i->hazards) }} found</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Traffic violations, from PostgreSQL on the Ubuntu VM --}}
            <section class="card" aria-labelledby="violations-heading">
                <div class="card-head">
                    <h2 id="violations-heading">Traffic violations</h2>
                    <span class="source-tag">PostgreSQL, Ubuntu VM</span>
                </div>
                @if ($violationsError)
                    <x-db-error :message="$violationsError" />
                @else
                    @if ($violations->isEmpty())
                        <p class="px-4 pt-4 text-sm text-rs-muted">No violations are recorded against this case.</p>
                    @endif
                    @if ($people->isNotEmpty() && $violationTypes->isNotEmpty())
                        <div class="px-4 pt-3"><button type="button" class="btn btn-outline btn-sm" data-dialog-open="case-violation-dialog"><x-lucide-ticket aria-hidden="true" />Record a violation</button></div>
                    @elseif ($people->isEmpty())
                        <p class="px-4 pt-2 text-sm text-rs-muted">Add the people involved first, then record a violation against the driver or rider at fault.</p>
                    @endif
                    <ul class="px-4 pb-2 pt-1">
                        @foreach ($violations as $v)
                            <li class="border-t border-rs-line py-3 text-sm first:border-t-0">
                                <p><a href="{{ route('police.violations.show', $v->violation_id) }}" class="inline-flex min-h-11 items-center font-semibold text-rs-blue underline">{{ $v->violation_name }} · {{ $v->violation_id }}</a></p>
                                <p class="text-rs-muted">{{ $v->identity_id ? ($personNames[$v->identity_id] ?? $v->identity_id).' · ' : '' }}{{ $date($v->violation_date) }}@if ($v->outcome_type) · {{ $v->outcome_type }}, {{ strtolower($v->outcome_status) }}@endif</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>

    {{-- Dialogs --}}
    @if ($people->isNotEmpty() && $violationTypes->isNotEmpty())
        {{-- Writes to the Enforcement database (PostgreSQL, Ubuntu VM); the offender is a person from this case (MySQL). --}}
        <x-dialog id="case-violation-dialog" title="Record a violation for {{ $case->case_id }}" bag="caseViolation">
            <form method="POST" action="{{ route('police.cases.violations', $case->case_id) }}" class="grid gap-4 p-5" data-submitting="Recording...">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="field">
                        <label for="cv-person">Offender</label>
                        <select id="cv-person" name="identity_id" autofocus class="input" @error('identity_id', 'caseViolation') aria-invalid="true" aria-describedby="cv-person-error" @enderror>
                            @foreach ($people as $p)<option value="{{ $p->identity_id }}" @selected(old('identity_id') === $p->identity_id)>{{ $p->full_name }} ({{ $p->role_name }})</option>@endforeach
                        </select>
                        @error('identity_id', 'caseViolation') <p id="cv-person-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="cv-type">Offence</label>
                        <select id="cv-type" name="violation_type_id" class="input">
                            @foreach ($violationTypes as $id => $name)<option value="{{ $id }}" @selected(old('violation_type_id') === $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label for="cv-date">When the offence happened</label>
                    <input id="cv-date" name="violation_date" type="datetime-local" class="input"
                           value="{{ old('violation_date', \Illuminate\Support\Carbon::parse($case->created_date)->format('Y-m-d\TH:i')) }}"
                           @error('violation_date', 'caseViolation') aria-invalid="true" aria-describedby="cv-date-error" @enderror>
                    @error('violation_date', 'caseViolation') <p id="cv-date-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="cv-description">What the investigation found</label>
                    <input id="cv-description" name="description" type="text" maxlength="500" class="input" value="{{ old('description') }}"
                           placeholder="e.g. Skid marks show about 90 km/h in a 60 zone">
                </div>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Record violation</span></button>
                </div>
            </form>
        </x-dialog>
    @endif
    <x-dialog id="person-dialog" title="Add a person to {{ $case->case_id }}" bag="person">
        <form method="POST" action="{{ route('police.cases.people', $case->case_id) }}" class="grid gap-4 p-5" data-submitting="Adding...">
            @csrf
            <div class="field">
                <label for="person-full_name">Full name <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="person-full_name" autofocus name="full_name" type="text" maxlength="150" required class="input" value="{{ old('full_name') }}"
                       @error('full_name', 'person') aria-invalid="true" aria-describedby="person-full_name-error" @enderror>
                @error('full_name', 'person') <p id="person-full_name-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="field">
                    <label for="person-person_role_id">Role <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <select id="person-person_role_id" name="person_role_id" class="input">
                        @foreach ($lookups['personRoles'] as $id => $name)<option value="{{ $id }}" @selected(old('person_role_id') === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="person-vehicle">Vehicle</label>
                    <select id="person-vehicle" name="vehicle_plate_number_id" class="input"
                            @error('vehicle_plate_number_id', 'person') aria-invalid="true" aria-describedby="person-vehicle-error" @enderror>
                        <option value="">None (pedestrian or witness)</option>
                        @foreach ($vehicles as $v)<option value="{{ $v->vehicle_plate_number_id }}" @selected(old('vehicle_plate_number_id') === $v->vehicle_plate_number_id)>{{ $v->vehicle_plate_number_id }}, {{ $v->vehicle_model }}</option>@endforeach
                    </select>
                    @error('vehicle_plate_number_id', 'person') <p id="person-vehicle-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="person-injury">Injury</label>
                    <select id="person-injury" name="injury_status_id" class="input">
                        @foreach ($lookups['injuryStatuses'] as $id => $name)<option value="{{ $id }}" @selected(old('injury_status_id') === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="person-legal">Legal status</label>
                    <select id="person-legal" name="legal_status_id" class="input">
                        @foreach ($lookups['legalStatuses'] as $id => $name)<option value="{{ $id }}" @selected(old('legal_status_id') === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="person-contact">Phone or other contact</label>
                <input id="person-contact" name="contact_info" type="text" maxlength="50" class="input" value="{{ old('contact_info') }}">
            </div>
            <div class="field">
                <label for="person-description">Notes</label>
                <input id="person-description" name="description" type="text" maxlength="500" class="input" value="{{ old('description') }}"
                       placeholder="e.g. Rider of the motorcycle, taken to Hospital Melaka">
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Add person</span></button>
            </div>
        </form>
    </x-dialog>

    <x-dialog id="vehicle-dialog" title="Add a vehicle to {{ $case->case_id }}" bag="vehicle">
        <form method="POST" action="{{ route('police.cases.vehicles', $case->case_id) }}" class="grid gap-4 p-5" data-submitting="Adding...">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="field">
                    <label for="vehicle-plate">Plate number <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <input id="vehicle-plate" autofocus name="vehicle_plate_number_id" type="text" maxlength="20" required class="input uppercase" value="{{ old('vehicle_plate_number_id') }}"
                           placeholder="MCD 4821" autocapitalize="characters"
                           @error('vehicle_plate_number_id', 'vehicle') aria-invalid="true" aria-describedby="vehicle-plate-error" @enderror>
                    @error('vehicle_plate_number_id', 'vehicle') <p id="vehicle-plate-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="vehicle-type">Type <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <select id="vehicle-type" name="vehicle_type_id" class="input">
                        @foreach ($lookups['vehicleTypes'] as $id => $name)<option value="{{ $id }}" @selected(old('vehicle_type_id') === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="vehicle-model">Make and model <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="vehicle-model" name="vehicle_model" type="text" maxlength="100" required class="input" value="{{ old('vehicle_model') }}" placeholder="Perodua Myvi"
                       @error('vehicle_model', 'vehicle') aria-invalid="true" aria-describedby="vehicle-model-error" @enderror>
                @error('vehicle_model', 'vehicle') <p id="vehicle-model-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="vehicle-damage">Damage</label>
                <select id="vehicle-damage" name="damage_status" class="input">
                    @foreach (\App\Http\Controllers\Police\CaseController::DAMAGE as $d)<option value="{{ $d }}" @selected(old('damage_status', 'Minor') === $d)>{{ $d }}</option>@endforeach
                </select>
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Add vehicle</span></button>
            </div>
        </form>
    </x-dialog>

    <x-dialog id="evidence-dialog" title="Upload evidence to {{ $case->case_id }}" bag="evidence">
        <form method="POST" action="{{ route('police.cases.evidence', $case->case_id) }}" enctype="multipart/form-data" class="grid gap-4 p-5" data-submitting="Uploading...">
            @csrf
            <div class="field">
                <label for="evidence-file">File <span class="text-rs-red" aria-hidden="true">*</span></label>
                <input id="evidence-file" autofocus name="file" type="file" required accept=".jpg,.jpeg,.png,.webp,.pdf,.mp4" class="input py-2"
                       aria-describedby="evidence-file-help @error('file', 'evidence') evidence-file-error @enderror" @error('file', 'evidence') aria-invalid="true" @enderror>
                <p id="evidence-file-help" class="field-help">Photo, PDF or MP4 video, up to 20 MB.</p>
                @error('file', 'evidence') <p id="evidence-file-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="field">
                    <label for="evidence-type">Type</label>
                    <select id="evidence-type" name="evidence_type_id" class="input">
                        @foreach ($lookups['evidenceTypes'] as $id => $name)<option value="{{ $id }}" @selected(old('evidence_type_id') === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="evidence-stage">Stage</label>
                    <select id="evidence-stage" name="evidence_stage" class="input">
                        <option value="Investigation">Investigation</option>
                        <option value="Closure" @selected(old('evidence_stage') === 'Closure')>Closure</option>
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="evidence-description">Description</label>
                <input id="evidence-description" name="description" type="text" maxlength="500" class="input" value="{{ old('description') }}" placeholder="e.g. CCTV from the petrol station, 8:10 to 8:20 am">
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn-primary"><span data-label>Upload</span></button>
            </div>
        </form>
    </x-dialog>

    @if ($people->isNotEmpty())
        <x-dialog id="statement-dialog" title="Record a statement for {{ $case->case_id }}" bag="statement">
            <form method="POST" action="{{ route('police.cases.statements', $case->case_id) }}" enctype="multipart/form-data" class="grid gap-4 p-5" data-submitting="Saving...">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="field">
                        <label for="statement-person">Statement from</label>
                        <select id="statement-person" autofocus name="identity_id" class="input">
                            @foreach ($people as $p)<option value="{{ $p->identity_id }}" @selected(old('identity_id') === $p->identity_id)>{{ $p->full_name }} ({{ $p->role_name }})</option>@endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="statement-type">Type</label>
                        <select id="statement-type" name="statement_type" class="input">
                            @foreach (\App\Http\Controllers\Police\CaseController::STATEMENT_TYPES as $t)<option value="{{ $t }}" @selected(old('statement_type') === $t)>{{ $t }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label for="statement-file">Signed statement file <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <input id="statement-file" name="file" type="file" required accept=".pdf,.jpg,.jpeg,.png,.webp,.mp4" class="input py-2"
                           aria-describedby="statement-file-help @error('file', 'statement') statement-file-error @enderror" @error('file', 'statement') aria-invalid="true" @enderror>
                    <p id="statement-file-help" class="field-help">A scan or photo of the signed statement (PDF or image), or a recording, up to 20 MB.</p>
                    @error('file', 'statement') <p id="statement-file-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Save statement</span></button>
                </div>
            </form>
        </x-dialog>
    @endif
</x-layouts.portal>
