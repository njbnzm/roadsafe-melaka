@props(['id', 'name' => 'password', 'autocomplete' => 'current-password', 'describedby' => null, 'invalid' => false, 'meter' => false])

{{-- Password field with a show/hide button. With meter, a strength bar and checklist update as the person types. --}}
<div class="relative">
    <input id="{{ $id }}" name="{{ $name }}" type="password" autocomplete="{{ $autocomplete }}" maxlength="72"
           {{ $attributes->merge(['class' => 'input pr-24']) }}
           @if ($describedby) aria-describedby="{{ $describedby }}" @endif
           @if ($invalid) aria-invalid="true" @endif
           @if ($meter) data-strength-input="{{ $id }}-strength" @endif>
    <button type="button" class="absolute inset-y-0 right-0 my-1 mr-1 rounded-md px-3 text-sm font-semibold text-rs-navy hover:bg-rs-canvas"
            data-toggle-password="{{ $id }}" aria-controls="{{ $id }}" aria-pressed="false">Show</button>
</div>
@if ($meter)
    <div id="{{ $id }}-strength" class="mt-2" data-strength-meter hidden>
        <div class="flex items-center gap-3">
            <div class="flex h-2 flex-1 gap-1" aria-hidden="true">
                @for ($i = 1; $i <= 4; $i++)<span class="flex-1 rounded-full bg-rs-line" data-strength-bar></span>@endfor
            </div>
            <span class="w-20 text-right text-sm font-semibold" data-strength-label aria-live="polite"></span>
        </div>
        <ul class="mt-2 grid gap-0.5 text-[13px] text-rs-muted sm:grid-cols-2">
            <li data-check="length">At least 8 characters</li>
            <li data-check="case">Upper and lower case letters</li>
            <li data-check="number">At least one number</li>
            <li data-check="symbol">A symbol such as # or ! (makes it strong)</li>
        </ul>
    </div>
@endif
