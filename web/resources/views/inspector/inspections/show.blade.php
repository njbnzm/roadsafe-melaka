@php
    use Illuminate\Support\Carbon;
    use App\Http\Controllers\Inspector\InspectionController as I;
    $when = Carbon::parse($inspection->inspection_date);
    $canRecord = in_array($inspection->status, ['In Progress', 'Completed'], true);
    $statusButtons = ['In Progress' => ['Start inspection', 'btn-primary', 'play'], 'Completed' => ['Mark completed', 'btn-primary', 'circle-check'], 'Cancelled' => ['Cancel inspection', 'btn-outline', 'ban']];
@endphp
<x-layouts.portal :title="$inspection->schedule_id" :heading="$inspection->location_area"
                  :subheading="$inspection->schedule_id.' · '.$when->format('D j M Y, g:i a').' · '.($names[$inspection->inspector_id] ?? $inspection->inspector_id)">
    <p class="-mt-3 mb-5"><a href="{{ route('inspector.inspections.index') }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-rs-blue underline">
        <x-lucide-arrow-left class="size-4" aria-hidden="true" />Back to inspections</a></p>

    <section class="card mb-6 flex flex-wrap items-center justify-between gap-4 p-4" aria-labelledby="status-heading">
        <div>
            <h2 id="status-heading" class="text-sm font-semibold text-rs-muted">Status</h2>
            <div class="mt-1.5 flex flex-wrap items-center gap-3">
                <x-status-badge :status="$inspection->status" class="text-sm" />
                <span class="text-sm text-rs-muted">{{ $hazards->count() }} {{ Str::plural('hazard', $hazards->count()) }} recorded</span>
            </div>
        </div>
        @if ($next)
            <div class="flex flex-wrap gap-3">
                @foreach ($next as $status)
                    @php([$label, $class, $icon] = $statusButtons[$status])
                    @if ($status === 'Cancelled')
                        <button type="button" class="btn {{ $class }}" data-dialog-open="cancel-dialog"><x-dynamic-component :component="'lucide-'.$icon" aria-hidden="true" />{{ $label }}</button>
                    @else
                        <form method="POST" action="{{ route('inspector.inspections.status', $inspection->schedule_id) }}" data-submitting="Saving...">
                            @csrf
                            <input type="hidden" name="status" value="{{ $status }}">
                            <button type="submit" class="btn {{ $class }}"><x-dynamic-component :component="'lucide-'.$icon" aria-hidden="true" /><span data-label>{{ $label }}</span></button>
                        </form>
                    @endif
                @endforeach
            </div>
        @endif
    </section>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(300px,1fr)]">
        <section class="card min-w-0 self-start" aria-labelledby="hazards-heading">
            <div class="card-head">
                <h2 id="hazards-heading">Hazards found</h2>
                @if ($canRecord)
                    <button type="button" class="btn btn-primary btn-sm" data-dialog-open="hazard-dialog"><x-lucide-triangle-alert aria-hidden="true" />Record a hazard</button>
                @endif
            </div>
            @if ($hazards->isEmpty())
                <p class="p-4 text-sm text-rs-muted">
                    @if ($inspection->status === 'Scheduled') Start the inspection on site to record hazards here.
                    @elseif ($inspection->status === 'Cancelled') This inspection was cancelled.
                    @else No hazards recorded. If the road is safe, mark the inspection completed.
                    @endif
                </p>
            @else
                <ul class="px-4 pb-2">
                    @foreach ($hazards as $h)
                        @php($hazardActions = $actions->get($h->hazard_id, collect()))
                        <li class="border-t border-rs-line py-4 first:border-t-0">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ $h->hazard_type }} <span class="font-normal text-rs-muted">· {{ $h->hazard_id }}</span></p>
                                    <p class="text-sm text-rs-muted">{{ Carbon::parse($h->reported_at)->format('j M Y, g:i a') }} · {{ number_format((float) $h->latitude, 5) }}, {{ number_format((float) $h->longitude, 5) }}</p>
                                    @if ($h->image_url)
                                        <a href="{{ route('inspector.hazards.photo', $h->hazard_id) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center text-sm font-semibold text-rs-blue underline">
                                            View photo<span class="sr-only"> of {{ $h->hazard_id }} (opens in a new tab)</span></a>
                                    @endif
                                </div>
                                <x-severity-badge :level="$h->severity_level" />
                            </div>

                            <div class="mt-2 rounded-md bg-rs-canvas p-3">
                                <p class="text-sm font-semibold">Repair orders</p>
                                @forelse ($hazardActions as $a)
                                    <div class="mt-2 flex flex-wrap items-start justify-between gap-2 text-sm">
                                        <div class="min-w-0">
                                            <p>{{ $a->action_details }}</p>
                                            <p class="text-rs-muted">{{ $a->action_id }} · {{ $a->assigned_agency }}@if ($a->completed_at) · done {{ Carbon::parse($a->completed_at)->format('j M Y') }}@endif</p>
                                        </div>
                                        <x-status-badge :status="$a->action_status" />
                                    </div>
                                @empty
                                    <p class="mt-1 text-sm text-rs-muted">None yet.@if ($h->severity_level !== 'Low') A {{ strtolower($h->severity_level) }} hazard usually needs one.@endif</p>
                                @endforelse
                                <button type="button" class="btn btn-outline btn-sm mt-3" data-dialog-open="action-dialog-{{ $h->hazard_id }}">Add repair order<span class="sr-only"> for {{ $h->hazard_id }}</span></button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <div class="grid content-start gap-6">
            <section class="card overflow-hidden" aria-labelledby="case-heading">
                <div class="card-head"><h2 id="case-heading">{{ $inspection->case_id ? 'Accident case' : 'Routine check' }}</h2>@if ($inspection->case_id)<span class="source-tag">MySQL and SQL Server</span>@endif</div>
                @if (! $inspection->case_id)
                    <p class="p-4 text-sm text-rs-muted">Not linked to an accident case.</p>
                @elseif ($caseError)
                    <x-db-error :message="$caseError" />
                @elseif ($case)
                    @if ($spot)
                        <div data-point-map data-lat="{{ $spot->latitude }}" data-lng="{{ $spot->longitude }}" class="h-52" role="region" aria-label="Accident spot at {{ $spot->location_description }}"></div>
                    @endif
                    <dl class="grid gap-2 p-4 text-sm">
                        <div class="flex justify-between gap-2"><dt class="text-rs-muted">Case</dt><dd class="font-semibold">{{ $case->case_id }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-rs-muted">Name</dt><dd class="text-right">{{ $case->case_name }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-rs-muted">Status</dt><dd><x-status-badge :status="$case->case_status_name" /></dd></div>
                        @if ($spot)<div class="flex justify-between gap-2"><dt class="text-rs-muted">Accident spot</dt><dd class="text-right">{{ $spot->location_description }}</dd></div>@endif
                    </dl>
                @endif
            </section>
        </div>
    </div>

    @if ($canRecord)
        <x-dialog id="hazard-dialog" title="Record a hazard at {{ $inspection->location_area }}" bag="hazard">
            <form method="POST" action="{{ route('inspector.inspections.hazards', $inspection->schedule_id) }}" enctype="multipart/form-data" class="grid gap-4 p-5" data-submitting="Saving...">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="field">
                        <label for="hazard_type">Hazard</label>
                        <select id="hazard_type" name="hazard_type" autofocus class="input">
                            @foreach (I::HAZARD_TYPES as $t)<option value="{{ $t }}" @selected(old('hazard_type') === $t)>{{ $t }}</option>@endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="severity_level">Severity</label>
                        <select id="severity_level" name="severity_level" class="input">
                            @foreach (I::SEVERITIES as $s)<option value="{{ $s }}" @selected(old('severity_level', 'Medium') === $s)>{{ $s }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <fieldset class="grid gap-3">
                    <legend class="text-sm font-semibold">Where exactly</legend>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="field">
                            <label for="hazard-lat">Latitude</label>
                            <input id="hazard-lat" name="latitude" type="number" step="0.0000001" class="input" value="{{ old('latitude', $spot->latitude ?? '') }}"
                                   @error('latitude', 'hazard') aria-invalid="true" aria-describedby="hazard-lat-error" @enderror>
                            @error('latitude', 'hazard') <p id="hazard-lat-error" class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="field">
                            <label for="hazard-lng">Longitude</label>
                            <input id="hazard-lng" name="longitude" type="number" step="0.0000001" class="input" value="{{ old('longitude', $spot->longitude ?? '') }}">
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" class="btn btn-outline btn-sm" data-geolocate data-lat-input="hazard-lat" data-lng-input="hazard-lng" data-status="hazard-geo-status">
                            <x-lucide-locate aria-hidden="true" />Use my current location</button>
                        <p id="hazard-geo-status" class="text-sm text-rs-muted" role="status" aria-live="polite">
                            {{ $spot ? 'Filled in with the accident spot. Use your location if the hazard is elsewhere.' : '' }}</p>
                    </div>
                </fieldset>
                <div class="field">
                    <label for="hazard-photo">Photo <span class="font-normal text-rs-muted">(optional)</span></label>
                    <input id="hazard-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="input py-2"
                           aria-describedby="hazard-photo-help @error('photo', 'hazard') hazard-photo-error @enderror" @error('photo', 'hazard') aria-invalid="true" @enderror>
                    <p id="hazard-photo-help" class="field-help">JPG, PNG or WebP, up to 10 MB.</p>
                    @error('photo', 'hazard') <p id="hazard-photo-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Save hazard</span></button>
                </div>
            </form>
        </x-dialog>
    @endif

    @foreach ($hazards as $h)
        <x-dialog id="action-dialog-{{ $h->hazard_id }}" title="Repair order for {{ $h->hazard_id }}: {{ $h->hazard_type }}" :bag="'action-'.$h->hazard_id">
            <form method="POST" action="{{ route('inspector.hazards.actions', $h->hazard_id) }}" class="grid gap-4 p-5" data-submitting="Sending...">
                @csrf
                <div class="field">
                    <label for="details-{{ $h->hazard_id }}">Repair needed <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <textarea id="details-{{ $h->hazard_id }}" name="action_details" rows="3" maxlength="500" autofocus class="input"
                              placeholder="e.g. Patch and resurface the damaged section"
                              @error('action_details', 'action-'.$h->hazard_id) aria-invalid="true" aria-describedby="details-{{ $h->hazard_id }}-error" @enderror>{{ $errors->getBag('action-'.$h->hazard_id)->any() ? old('action_details') : '' }}</textarea>
                    @error('action_details', 'action-'.$h->hazard_id) <p id="details-{{ $h->hazard_id }}-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="agency-{{ $h->hazard_id }}">Agency responsible</label>
                    <select id="agency-{{ $h->hazard_id }}" name="assigned_agency" class="input">
                        @foreach (I::AGENCIES as $agency)<option value="{{ $agency }}" @selected(old('assigned_agency') === $agency)>{{ $agency }}</option>@endforeach
                    </select>
                </div>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary"><span data-label>Send repair order</span></button>
                </div>
            </form>
        </x-dialog>
    @endforeach

    @if (in_array('Cancelled', $next, true))
        <x-dialog id="cancel-dialog" title="Cancel {{ $inspection->schedule_id }}?">
            <form method="POST" action="{{ route('inspector.inspections.status', $inspection->schedule_id) }}" class="grid gap-4 p-5" data-submitting="Cancelling...">
                @csrf
                <input type="hidden" name="status" value="Cancelled">
                <p>A cancelled inspection cannot be restarted. Schedule a new one if the road still needs checking.</p>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close autofocus>Keep it</button>
                    <button type="submit" class="btn btn-danger"><span data-label>Cancel inspection</span></button>
                </div>
            </form>
        </x-dialog>
    @endif
</x-layouts.portal>
