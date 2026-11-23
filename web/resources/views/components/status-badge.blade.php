@props(['status'])

@php
    $class = match ($status) {
        'Pending', 'Requested', 'Scheduled', 'Planned', 'Pending Evidence' => 'badge-pending',
        'Verified', 'Completed', 'Active', 'Paid' => 'badge-verified',
        'Under Investigation', 'Open', 'In Progress', 'Ongoing' => 'badge-progress',
        'Rejected', 'Cancelled', 'Suspended', 'Unpaid' => 'badge-rejected',
        default => 'badge-closed',
    };
@endphp

<span {{ $attributes->class(['badge', $class]) }}>{{ $status }}</span>
