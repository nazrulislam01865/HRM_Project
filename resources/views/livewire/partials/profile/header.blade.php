{{-- Profile header card shared by View Profile and Edit Profile. Needs: $employee, $isOwner, $canReview, $awaitingHr, $mode ('view'|'edit'). --}}
@php
    $initials = strtoupper(mb_substr($employee->first_name ?: $employee->display_name, 0, 1).mb_substr((string) $employee->last_name, 0, 1));
    $statusTone = match ($employee->status) {
        'active' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'on_leave' => 'bg-amber-50 text-amber-700 ring-amber-200',
        default => 'bg-slate-100 text-slate-600 ring-slate-200',
    };
@endphp
<section class="card mb-5">
    <div class="flex flex-wrap items-start gap-4">
        @if ($employee->photo_path)
            <img src="{{ route('employees.photo', $employee) }}?v={{ $employee->updated_at->timestamp }}" alt="{{ $employee->display_name }}" class="h-20 w-20 shrink-0 rounded-lg object-cover ring-1 ring-slate-200">
        @else
            <div class="flex h-20 w-20 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-2xl font-bold text-[var(--brand)] ring-1 ring-blue-100" aria-hidden="true">{{ $initials }}</div>
        @endif
        <div class="min-w-0 flex-1">
            <h2 class="text-lg font-bold text-slate-900">{{ $employee->display_name }}</h2>
            <p class="font-semibold text-slate-800">{{ $employee->position?->name }} · {{ $employee->department?->name }}</p>
            <p class="text-sm text-slate-600">{{ $employee->work_email }}</p>
            <span class="badge mt-1 ring-1 {{ $statusTone }}">{{ \App\Livewire\EmployeeDirectory::statusLabel($employee->status) }}</span>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($isOwner && $mode === 'view')
                <a href="{{ route('employees.edit', $employee) }}" wire:navigate class="btn-primary">Edit Personal Profile</a>
            @elseif ($mode === 'edit')
                <a href="{{ route('employees.show', $employee) }}" wire:navigate class="btn-primary">View Profile</a>
            @endif
            @if ($canReview && ! $isOwner)
                <a href="{{ route('profile-changes') }}" wire:navigate class="btn">Review Profile Changes</a>
            @endif
            <button type="button" wire:click="setTab('history')" class="btn">Employee History</button>
            <button type="button" onclick="window.print()" class="btn">Print Profile</button>
        </div>
    </div>
    <dl class="mt-4 grid gap-4 border-t border-slate-100 pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div><dt class="font-semibold text-slate-700">Employee ID</dt><dd class="text-slate-900">{{ $employee->employee_code }}</dd></div>
        <div><dt class="font-semibold text-slate-700">Join date</dt><dd class="text-slate-900">{{ $employee->join_date?->format('j M Y') }}</dd></div>
        <div><dt class="font-semibold text-slate-700">Office location</dt><dd class="text-slate-900">{{ collect([$employee->office_city, $employee->work_country])->filter()->implode(', ') }}</dd></div>
        <div><dt class="font-semibold text-slate-700">Profile status</dt><dd class="text-slate-900">{{ $employee->profileStatus() }}</dd></div>
    </dl>
    @if ($awaitingHr)
        <p class="mt-3 rounded-md bg-blue-50 px-3 py-2 text-sm text-[var(--brand)]">Profile changes are awaiting HR review.</p>
    @endif
</section>
