@props(['status'])

@php
    $classes = match (true) {
        $status === \App\Enums\AttendanceStatus::Present,
        $status === \App\Enums\LeaveStatus::Approved => 'bg-success-soft text-success',

        $status === \App\Enums\AttendanceStatus::Late,
        $status === \App\Enums\LeaveStatus::Pending => 'bg-warning-soft text-warning',

        $status === \App\Enums\AttendanceStatus::FieldDuty => 'bg-primary-soft text-primary-dark',

        $status === \App\Enums\AttendanceStatus::Absent,
        $status === \App\Enums\LeaveStatus::Rejected => 'bg-danger-soft text-danger',

        default => 'bg-surface-muted text-ink-muted',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-bold {$classes}"]) }}>
    {{ $status->label() }}
</span>
