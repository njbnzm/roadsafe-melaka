@props(['level'])

{{-- Hazard severity and AI risk level. The word carries the meaning; colour only supports it. --}}
<span {{ $attributes->class([
    'inline-flex items-center gap-1 whitespace-nowrap rounded-md border px-2 py-0.5 text-[13px] font-semibold',
    'border-[#bbe5c8] bg-[#f0fdf4] text-[#166534]' => $level === 'Low',
    'border-[#f5d77a] bg-[#fffbeb] text-rs-amber-ink' => $level === 'Medium',
    'border-[#f9c49a] bg-[#fff7ed] text-[#9a3412]' => $level === 'High',
    'border-rs-red bg-rs-red text-white' => $level === 'Critical',
]) }}>{{ $level }}</span>
