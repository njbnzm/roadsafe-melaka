@props(['message'])

{{-- Shown in place of a panel whose database could not be reached. The rest of the page still works. --}}
<div {{ $attributes->class(['notice notice-error m-4']) }} role="alert">
    <x-lucide-database aria-hidden="true" />
    <div>
        <p class="font-semibold">{{ $message }}</p>
        <p class="mt-0.5">
            @if (str_contains($message, 'not reachable'))
                Check that the member's machine is on and connected to ZeroTier, then
            @else
                Check that the module's 01_schema.sql has been run, then
            @endif
            <a href="{{ url()->current() }}" class="font-semibold underline">reload this page</a>.</p>
    </div>
</div>
