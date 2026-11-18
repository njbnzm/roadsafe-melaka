<x-layouts.public title="Report an accident">
    <div class="mx-auto max-w-3xl px-4 py-10">
        <h1 class="text-2xl font-bold sm:text-3xl">Report an accident</h1>
        <div class="lane-line mt-3" aria-hidden="true"></div>
        <p class="mt-4 text-rs-muted">Fields marked <span class="text-rs-red">*</span> are required. If anyone is hurt, call
            <a href="tel:999" class="font-semibold text-rs-red underline">999</a> before filling this in.</p>

        <div class="mt-6"><x-flash /></div>

        @if ($errors->any())
            {{-- Latitude and longitude share one message, so list each message once. --}}
            @php($fields = collect($errors->keys())->unique(fn ($field) => $errors->first($field)))
            <div class="notice notice-error mb-6" role="alert" tabindex="-1" id="error-summary">
                <x-lucide-circle-alert aria-hidden="true" />
                <div>
                    <p class="font-semibold">The report was not sent. Fix {{ $fields->count() === 1 ? 'this' : 'these '.$fields->count() }} first:</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($fields as $field)
                            <li><a href="#{{ $field }}" class="underline">{{ $errors->first($field) }}</a></li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <script>document.getElementById('error-summary').focus();</script>
        @endif

        <form method="POST" action="{{ route('reports.store') }}" enctype="multipart/form-data" class="grid gap-6"
              data-submitting="Sending report..." novalidate>
            @csrf

            <fieldset class="card grid gap-5 p-5 sm:p-6">
                <legend class="float-left mb-1 w-full font-display text-lg font-semibold">Where did it happen?</legend>

                <div class="grid gap-5 sm:grid-cols-[1.5fr_1fr]">
                    <div class="field">
                        <label for="road">Road and nearest landmark <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <input id="road" name="road" type="text" required maxlength="150" class="input" value="{{ old('road') }}"
                               placeholder="Jalan Ayer Keroh, near MITC"
                               @error('road') aria-invalid="true" aria-describedby="road-error" @enderror>
                        @error('road') <p id="road-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="district">District <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <select id="district" name="district" required class="input" @error('district') aria-invalid="true" aria-describedby="district-error" @enderror>
                            <option value="">Choose a district</option>
                            @foreach ($districts as $district)
                                <option value="{{ $district }}" @selected(old('district') === $district)>{{ $district }}</option>
                            @endforeach
                        </select>
                        @error('district') <p id="district-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="field">
                    <span class="label" id="map-label">Pin the exact spot <span class="text-rs-red" aria-hidden="true">*</span></span>
                    <p class="field-help" id="map-help">Tap the map where the accident happened, or use your current location.</p>
                    <div id="report-map" class="h-72 rounded-md border border-rs-line sm:h-80" role="application"
                         aria-labelledby="map-label" aria-describedby="map-help"></div>
                    <div class="mt-2 flex flex-wrap items-center gap-3">
                        <button type="button" id="use-location" class="btn btn-outline btn-sm"><x-lucide-locate aria-hidden="true" />Use my current location</button>
                        <p id="location-status" class="text-sm text-rs-muted" role="status" aria-live="polite"></p>
                    </div>
                </div>

                <details class="text-sm" @if ($errors->has('latitude') || $errors->has('longitude')) open @endif>
                    <summary class="min-h-11 py-2 font-semibold text-rs-navy">Type the coordinates instead</summary>
                    <div class="mt-2 grid gap-4 sm:grid-cols-2">
                        <div class="field">
                            <label for="latitude">Latitude</label>
                            <input id="latitude" name="latitude" type="number" step="0.0000001" inputmode="decimal" class="input"
                                   value="{{ old('latitude') }}" placeholder="2.2668"
                                   @error('latitude') aria-invalid="true" aria-describedby="latitude-error" @enderror>
                            @error('latitude') <p id="latitude-error" class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="field">
                            <label for="longitude">Longitude</label>
                            <input id="longitude" name="longitude" type="number" step="0.0000001" inputmode="decimal" class="input"
                                   value="{{ old('longitude') }}" placeholder="102.2797"
                                   @error('longitude') aria-invalid="true" aria-describedby="longitude-error" @enderror>
                            @error('longitude') <p id="longitude-error" class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </details>
            </fieldset>

            <fieldset class="card grid gap-5 p-5 sm:p-6">
                <legend class="float-left mb-1 w-full font-display text-lg font-semibold">What happened?</legend>

                <div class="field">
                    <label for="report_type">Type of accident <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <select id="report_type" name="report_type" required class="input" @error('report_type') aria-invalid="true" aria-describedby="report_type-error" @enderror>
                        <option value="">Choose the closest match</option>
                        @foreach ($types as $type)
                            <option value="{{ $type }}" @selected(old('report_type') === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                    @error('report_type') <p id="report_type-error" class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <label for="statement">Describe what you saw <span class="text-rs-red" aria-hidden="true">*</span></label>
                    <textarea id="statement" name="statement" rows="5" required minlength="20" maxlength="2000" class="input"
                              aria-describedby="statement-help @error('statement') statement-error @enderror"
                              @error('statement') aria-invalid="true" @enderror>{{ old('statement') }}</textarea>
                    <p id="statement-help" class="field-help">Vehicles involved, direction of travel, road and weather conditions. At least 20 characters.</p>
                    @error('statement') <p id="statement-error" class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <label for="photo">Photo <span class="font-normal text-rs-muted">(optional)</span></label>
                    <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="input py-2"
                           aria-describedby="photo-help @error('photo') photo-error @enderror" @error('photo') aria-invalid="true" @enderror>
                    <p id="photo-help" class="field-help">JPG, PNG or WebP, up to 10 MB. Only take one if it is safe.</p>
                    @error('photo') <p id="photo-error" class="field-error">{{ $message }}</p> @enderror
                </div>
            </fieldset>

            <fieldset class="card grid gap-5 p-5 sm:p-6">
                <legend class="float-left mb-1 w-full font-display text-lg font-semibold">Who is reporting?</legend>
                <p class="text-sm text-rs-muted">Filled in from your account. Change it if you are reporting for someone else.</p>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="field">
                        <label for="reporter_name">Name <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <input id="reporter_name" name="reporter_name" type="text" required maxlength="150" autocomplete="name" class="input"
                               value="{{ old('reporter_name', $user->full_name) }}"
                               @error('reporter_name') aria-invalid="true" aria-describedby="reporter_name-error" @enderror>
                        @error('reporter_name') <p id="reporter_name-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="reporter_contact">Phone number <span class="text-rs-red" aria-hidden="true">*</span></label>
                        <input id="reporter_contact" name="reporter_contact" type="tel" required maxlength="50" autocomplete="tel" class="input"
                               value="{{ old('reporter_contact', $user->phone_number) }}"
                               @error('reporter_contact') aria-invalid="true" aria-describedby="reporter_contact-error" @enderror>
                        @error('reporter_contact') <p id="reporter_contact-error" class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </fieldset>

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" class="btn btn-accent"><x-lucide-siren aria-hidden="true" /><span data-label>Send report to traffic police</span></button>
                <a href="{{ route('reports.mine') }}" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </div>
</x-layouts.public>
