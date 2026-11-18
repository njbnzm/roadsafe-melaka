@if (session('success'))
    <div class="notice notice-success mb-5" role="status">
        <x-lucide-check aria-hidden="true" />
        <p>{{ session('success') }}</p>
    </div>
@endif
@if (session('error'))
    <div class="notice notice-error mb-5" role="alert">
        <x-lucide-circle-alert aria-hidden="true" />
        <p>{{ session('error') }}</p>
    </div>
@endif
