@props(['id', 'bag', 'placeholder'])
{{-- The officer's own description of the offence. Required when the offence is "Others", since the type then says nothing. --}}
<div class="field">
    <label for="{{ $id }}">Description</label>
    <textarea id="{{ $id }}" name="description" rows="2" maxlength="500" class="input" placeholder="{{ $placeholder }}"
              aria-describedby="{{ $id }}-help @error('description', $bag) {{ $id }}-error @enderror"
              @error('description', $bag) aria-invalid="true" @enderror>{{ old('description') }}</textarea>
    <p id="{{ $id }}-help" class="field-help">What the officer saw or found. Required when the offence is Others.</p>
    @error('description', $bag) <p id="{{ $id }}-error" class="field-error">{{ $message }}</p> @enderror
</div>
