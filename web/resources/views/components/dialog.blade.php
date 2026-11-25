@props(['id', 'title', 'bag' => null])

{{-- Native dialog: Escape closes it. If its form failed validation, it reopens on page load with the errors. --}}
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title"
        @if ($bag && $errors->getBag($bag)->any()) data-autoshow @endif
        class="m-auto max-h-[calc(100dvh-2rem)] w-[min(36rem,calc(100%-2rem))] overflow-y-auto rounded-outer p-0 backdrop:bg-rs-ink/60">
    {{-- The close button sits 4px in from the corner, so its corners are 12px - 4px = 8px. --}}
    <div class="flex items-center justify-between gap-3 border-b border-rs-line py-1 pl-4 pr-1">
        <h2 id="{{ $id }}-title" class="text-base font-semibold">{{ $title }}</h2>
        <button type="button" class="grid size-10 shrink-0 place-items-center rounded-[8px] hover:bg-rs-canvas" data-dialog-close aria-label="Close">
            <x-lucide-x class="size-5" aria-hidden="true" />
        </button>
    </div>
    @if ($bag && $errors->getBag($bag)->any())
        <div class="notice notice-error mx-5 mt-4" role="alert">
            <x-lucide-circle-alert aria-hidden="true" />
            <p>Nothing was saved. Fix the {{ $errors->getBag($bag)->count() === 1 ? 'field' : 'fields' }} marked below.</p>
        </div>
    @endif
    {{ $slot }}
</dialog>
