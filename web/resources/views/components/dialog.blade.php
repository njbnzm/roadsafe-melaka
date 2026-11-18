@props(['id', 'title', 'bag' => null])

{{-- Native dialog: Escape closes it. If its form failed validation, it reopens on page load with the errors. --}}
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title"
        @if ($bag && $errors->getBag($bag)->any()) data-autoshow @endif
        class="m-auto max-h-[calc(100dvh-2rem)] w-[min(36rem,calc(100%-2rem))] overflow-y-auto rounded-[14px] p-0 backdrop:bg-rs-ink/60">
    <div class="flex items-start justify-between gap-3 border-b border-rs-line px-5 py-4">
        <h2 id="{{ $id }}-title" class="text-lg font-semibold">{{ $title }}</h2>
        <button type="button" class="grid size-11 shrink-0 place-items-center rounded-md hover:bg-rs-canvas" data-dialog-close aria-label="Close">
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
