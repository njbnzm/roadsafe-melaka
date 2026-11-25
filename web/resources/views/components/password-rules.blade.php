@props(['id'])

{{-- Password requirements, ticked off as the person types (app.js). The server checks the same five (AuthController). --}}
<ul id="{{ $id }}" class="grid gap-x-4 gap-y-0.5 text-[13px] text-rs-muted sm:grid-flow-col sm:grid-cols-2 sm:grid-rows-3">
    @foreach (['length' => 'At least 8 characters', 'upper' => 'One uppercase letter', 'lower' => 'One lowercase letter',
               'number' => 'One number', 'symbol' => 'One special character (!@#$%^&*)'] as $rule => $label)
        <li class="group flex items-center gap-1.5 data-[met=true]:text-rs-green" data-rule="{{ $rule }}" data-met="false">
            <span class="size-2 shrink-0 rounded-full border border-current group-data-[met=true]:bg-current" aria-hidden="true"></span>
            {{ $label }}<span class="sr-only">, <span data-rule-state>not yet</span></span>
        </li>
    @endforeach
</ul>
