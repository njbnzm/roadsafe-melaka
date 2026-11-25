<x-layouts.portal title="Report an accident" heading="Report an accident"
                  subheading="Pin the spot on the left, describe it on the right. Fields marked * are required.">
    @if ($errors->any())
        {{-- Latitude and longitude share one message, so list each message once. --}}
        @php($fields = collect($errors->keys())->unique(fn ($field) => $errors->first($field)))
        <div class="notice notice-error mb-3" role="alert" tabindex="-1" id="error-summary">
            <x-lucide-circle-alert aria-hidden="true" />
            <div>
                <p class="font-semibold">The report was not sent. Fix {{ $fields->count() === 1 ? 'this' : 'these '.$fields->count() }} first:</p>
                <ul class="list-disc pl-5">
                    @foreach ($fields as $field)
                        <li><a href="#{{ str_starts_with($field, 'media') ? 'media' : (in_array($field, ['latitude', 'longitude']) ? 'report-map' : $field) }}" class="underline">{{ $errors->first($field) }}</a></li>
                    @endforeach
                </ul>
            </div>
        </div>
        <script>document.getElementById('error-summary').focus();</script>
    @endif

    <form method="POST" action="{{ route('reports.store') }}" enctype="multipart/form-data" novalidate
          class="grid gap-3 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]"
          data-submitting="Sending report..." data-confirm="Send this report to traffic police?"
          data-confirm-detail="A report cannot be changed after it is sent. Traffic police may call your mobile number about it.">
        @csrf

        <fieldset class="card grid content-start gap-3 p-3">
            <legend class="float-left w-full font-display text-[15px] font-semibold">Where did it happen?</legend>

            <div class="grid gap-3 sm:grid-cols-[1.5fr_1fr]">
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
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="label text-[13px] font-semibold" id="map-label">Pin the exact spot <span class="text-rs-red" aria-hidden="true">*</span></span>
                    <button type="button" id="use-location" class="btn btn-outline btn-sm"><x-lucide-locate aria-hidden="true" />Use my location</button>
                </div>
                <div id="report-map" class="h-64 rounded-control border border-rs-line lg:h-[22rem]" role="application"
                     aria-labelledby="map-label" aria-describedby="map-help"></div>
                <p id="map-help" class="field-help">Tap the map where it happened. Tap again to move the pin.
                    <span id="location-status" role="status" aria-live="polite" class="font-semibold text-rs-ink"></span></p>
            </div>

            {{-- Filled by tapping the map or by "Use my location"; nobody types coordinates. --}}
            <input type="hidden" id="latitude" name="latitude" value="{{ old('latitude') }}">
            <input type="hidden" id="longitude" name="longitude" value="{{ old('longitude') }}">
            @if ($errors->has('latitude') || $errors->has('longitude'))
                <p id="latitude-error" class="field-error">{{ $errors->first('latitude') ?: $errors->first('longitude') }}</p>
            @endif
        </fieldset>

        <fieldset class="card grid content-start gap-3 p-3">
            <legend class="float-left w-full font-display text-[15px] font-semibold">What happened?</legend>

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
                <textarea id="statement" name="statement" rows="6" required minlength="20" maxlength="2000" class="input"
                          placeholder="e.g. A car hit a motorcycle at the junction near the petrol station. Traffic is slow towards Ayer Keroh."
                          aria-describedby="statement-help @error('statement') statement-error @enderror"
                          @error('statement') aria-invalid="true" @enderror>{{ old('statement') }}</textarea>
                <p id="statement-help" class="field-help">Vehicles, direction of travel, road and weather. 20 to 2000 characters; for "Others", at least 40.</p>
                @error('statement') <p id="statement-error" class="field-error">{{ $message }}</p> @enderror
            </div>

            <div class="field">
                <label for="media">Photos or videos <span class="font-normal text-rs-muted">(optional)</span></label>
                <input id="media" name="media[]" type="file" multiple class="input py-1.5 text-sm"
                       accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm"
                       aria-describedby="media-help @if ($errors->has('media') || $errors->has('media.*')) media-error @endif"
                       @if ($errors->has('media') || $errors->has('media.*')) aria-invalid="true" @endif>
                <p id="media-help" class="field-help">Up to 3 files, 50 MB each: JPG, PNG, WebP, MP4, MOV or WebM.</p>
                @if ($errors->has('media') || $errors->has('media.*'))
                    <p id="media-error" class="field-error">{{ $errors->first('media') ?: collect($errors->get('media.*'))->flatten()->first() }}</p>
                @endif
            </div>

            <p class="border-t border-rs-line pt-2 text-xs text-rs-muted">Sent as <strong class="text-rs-ink">{{ $user->full_name }}</strong>@if ($user->phone_number), {{ $user->phone_number }}@endif.</p>
            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" class="btn btn-accent"><x-lucide-siren aria-hidden="true" /><span data-label>Send report</span></button>
                <a href="{{ route('reports.dashboard') }}" class="btn btn-outline">Cancel</a>
            </div>
        </fieldset>
    </form>
</x-layouts.portal>
