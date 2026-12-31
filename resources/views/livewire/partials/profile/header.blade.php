{{-- Profile header card shared by View Profile and Edit Profile. Needs: $employee, $isOwner, $canReview, $awaitingHr, $mode ('view'|'edit'). --}}
@php
    $initials = strtoupper(mb_substr($employee->first_name ?: $employee->display_name, 0, 1).mb_substr((string) $employee->last_name, 0, 1));
    $statusTone = match ($employee->status) {
        'active' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'on_leave' => 'bg-amber-50 text-amber-700 ring-amber-200',
        default => 'bg-slate-100 text-slate-600 ring-slate-200',
    };
@endphp
@if (session('credentials') && ! $isOwner)
    <div class="mb-3 rounded-md border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
        <p class="font-semibold">Login for {{ $employee->display_name }} (shown once: email delivery is not set up yet, so pass these on yourself)</p>
        <p class="break-all">Email: <code>{{ session('credentials')['email'] }}</code> · Temporary password: <code>{{ session('credentials')['password'] }}</code></p>
        <p class="mt-1 text-xs">Open a private window, sign in with these, and you will see the employee's side.</p>
    </div>
@endif
@if (! $employee->user_id && $mode === 'view')
    @can('add_employee.invite')
        <div class="mb-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900"><strong>No portal login yet.</strong> {{ $employee->first_name }} can't fill in their profile or sign documents until you use <strong>Invite to portal</strong>. Documents for them are kept on hold until then.</div>
    @endcan
@endif
@if ($employee->archived_at)
    <div class="mb-3 rounded-md border border-slate-300 bg-slate-100 px-4 py-2 text-sm text-slate-700"><strong>Archived.</strong> <span>This employee is hidden from everyday lists and cannot sign in.</span></div>
@endif
<section class="card mb-5">
    <div class="flex flex-wrap items-start gap-4">
        @if ($employee->photo_path)
            <img src="{{ route('employees.photo', $employee) }}?v={{ $employee->updated_at->timestamp }}" alt="{{ $employee->display_name }}" class="h-20 w-20 shrink-0 rounded-lg object-cover ring-1 ring-slate-200">
        @else
            <div class="flex h-20 w-20 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-2xl font-bold text-[var(--brand)] ring-1 ring-blue-100" aria-hidden="true">{{ $initials }}</div>
        @endif
        <div class="min-w-0 flex-1 basis-44 break-words">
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
            @if ($mode === 'view')
                @if (auth()->user()->can('work_details.update') && \App\Support\Access::reaches(auth()->user(), $employee, 'work_details', 'work_details.update'))
                    <a href="{{ route('employees.work', $employee) }}" wire:navigate class="btn">Edit work details</a>
                @endif
                @can('add_employee.invite')
                    @if (! $employee->user_id && ! $isOwner)
                        <button type="button" wire:click="invite" wire:loading.attr="disabled" wire:target="invite" class="btn-primary"
                                wire:confirm="Create a login for {{ $employee->display_name }} and email it to {{ $employee->work_email }}? Documents on hold for them are sent too.">Invite to portal</button>
                    @endif
                @endcan
            @endif
            @if ($mode === 'view')
                @can('archive', $employee)
                    @if ($employee->archived_at)
                        <button type="button" wire:click="restoreEmployee({{ $employee->id }})" class="btn-primary">Restore</button>
                    @else
                        <button type="button" wire:click="askArchive({{ $employee->id }})" class="btn">Archive</button>
                    @endif
                @endcan
                @can('delete', $employee)
                    <button type="button" wire:click="askDelete({{ $employee->id }})" class="btn text-red-700 hover:bg-red-50">Delete</button>
                @endcan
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
        <p class="mt-3 rounded-md bg-blue-50 px-3 py-2 text-sm text-[var(--brand)]">Profile changes are awaiting review by {{ $employee->approverLabel() }}.</p>
    @endif
</section>
