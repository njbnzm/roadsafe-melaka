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
                            <li><a href="#{{ str_starts_with($field, 'media') ? 'media' : (in_array($field, ['latitude', 'longitude']) ? 'report-map' : $field) }}" class="underline">{{ $errors->first($field) }}</a></li>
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
                    <p class="field-help" id="map-help">Tap the map where the accident happened, or use your current location. Tap again to move the pin.</p>
                    <div id="report-map" class="h-72 rounded-md border border-rs-line sm:h-80" role="application"
                         aria-labelledby="map-label" aria-describedby="map-help"></div>
                    <div class="mt-2 flex flex-wrap items-center gap-3">
                        <button type="button" id="use-location" class="btn btn-outline btn-sm"><x-lucide-locate aria-hidden="true" />Use my current location</button>
                        <p id="location-status" class="text-sm text-rs-muted" role="status" aria-live="polite"></p>
                    </div>
                </div>

                {{-- Filled by tapping the map or by "Use my current location"; nobody types coordinates. --}}
                <input type="hidden" id="latitude" name="latitude" value="{{ old('latitude') }}">
                <input type="hidden" id="longitude" name="longitude" value="{{ old('longitude') }}">
                @if ($errors->has('latitude') || $errors->has('longitude'))
                    <p id="latitude-error" class="field-error -mt-3">{{ $errors->first('latitude') ?: $errors->first('longitude') }}</p>
                @endif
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
                              placeholder="e.g. A car hit a motorcycle at the junction near the petrol station. The rider is sitting by the road. Traffic is slow towards Ayer Keroh."
                              aria-describedby="statement-help @error('statement') statement-error @enderror"
                              @error('statement') aria-invalid="true" @enderror>{{ old('statement') }}</textarea>
                    <p id="statement-help" class="field-help">Vehicles involved, direction of travel, road and weather. 20 to 2000 characters;
                        if you chose "Others", at least 40, and say what kind of accident it was.</p>
                    @error('statement') <p id="statement-error" class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <label for="media">Photos or videos <span class="font-normal text-rs-muted">(optional)</span></label>
                    <input id="media" name="media[]" type="file" multiple class="input py-2"
                           accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm"
                           aria-describedby="media-help @if ($errors->has('media') || $errors->has('media.*')) media-error @endif"
                           @if ($errors->has('media') || $errors->has('media.*')) aria-invalid="true" @endif>
                    <p id="media-help" class="field-help">Up to 3 files. Photos: JPG, PNG or WebP. Videos: MP4, MOV or WebM. 50 MB each. Only record if it is safe.</p>
                    @if ($errors->has('media') || $errors->has('media.*'))
                        <p id="media-error" class="field-error">{{ $errors->first('media') ?: collect($errors->get('media.*'))->flatten()->first() }}</p>
                    @endif
                </div>
            </fieldset>

            <p class="text-sm text-rs-muted">Sent as <strong class="text-rs-ink">{{ $user->full_name }}</strong>@if ($user->phone_number), {{ $user->phone_number }}@endif.
                Traffic police may call this number about the report.</p>

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" class="btn btn-accent"><x-lucide-siren aria-hidden="true" /><span data-label>Send report to traffic police</span></button>
                <a href="{{ route('reports.mine') }}" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </div>
</x-layouts.public>
