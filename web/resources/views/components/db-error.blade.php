@props(['message'])

{{-- Shown in place of a panel whose data could not be loaded. The rest of the page still works. --}}
<div {{ $attributes->class(['notice notice-error m-4']) }} role="alert">
    <x-lucide-cloud-off aria-hidden="true" />
    <div>
        <p class="font-semibold">{{ $message }}</p>
        <p class="mt-0.5">Wait a minute, then <a href="{{ url()->current() }}" class="font-semibold underline">reload this page</a>.
            If it keeps happening, tell the RoadSafe IT officer.</p>
    </div>
</div>
