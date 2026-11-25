@props(['id', 'name' => 'password', 'autocomplete' => 'current-password', 'describedby' => null, 'invalid' => false, 'rules' => null])

{{-- Password field with a show/hide button. `rules` names an <x-password-rules> checklist that ticks off as the person types. --}}
@php($described = trim($describedby.' '.$rules))
<div class="relative">
    <input id="{{ $id }}" name="{{ $name }}" type="password" autocomplete="{{ $autocomplete }}" maxlength="72"
           {{ $attributes->merge(['class' => 'input pr-16']) }}
           @if ($described !== '') aria-describedby="{{ $described }}" @endif
           @if ($invalid) aria-invalid="true" @endif
           @if ($rules) data-rules-input="{{ $rules }}" @endif>
    {{-- 4px inside a 6px field: 2px corners. --}}
    <button type="button" class="absolute inset-y-1 right-1 rounded-nested px-2.5 text-[13px] font-semibold text-rs-navy hover:bg-rs-canvas"
            data-toggle-password="{{ $id }}" aria-controls="{{ $id }}" aria-pressed="false">Show</button>
</div>
