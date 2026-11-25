@props(['href', 'label' => null, 'newTab' => false])
{{-- The one way a list row opens its record or file: the same outline button as Edit, at the right of the row. --}}
<a href="{{ $href }}" @if ($newTab) target="_blank" rel="noopener" @endif {{ $attributes->merge(['class' => 'btn btn-outline btn-sm']) }}>Open<span class="sr-only">@if ($label) {{ $label }}@endif @if ($newTab)(opens in a new tab)@endif</span></a>
