<div>
    <x-page-header title="View Profile" :crumbs="[$isOwner ? 'My Profile' : 'Onboarding & Profile', $employee->display_name]">
        @can('employees.view')
            <a href="{{ route('employees') }}" wire:navigate class="text-sm text-[var(--brand)]">Employee Directory</a>
        @endcan
        <x-back-button :back="$back" />
    </x-page-header>

    <section class="card mb-5">
        <div class="flex flex-wrap items-center gap-4">
            @if ($employee->photo_path)
                <img src="{{ route('employees.photo', $employee) }}?v={{ $employee->updated_at->timestamp }}" alt="{{ $employee->display_name }}" class="h-20 w-20 rounded-lg object-cover">
            @else
                <div class="flex h-20 w-20 items-center justify-center rounded-lg bg-slate-200 text-2xl font-bold text-slate-600">{{ strtoupper(substr($employee->display_name, 0, 1)) }}</div>
            @endif
            <div>
                <h2 class="text-xl font-bold">{{ $employee->display_name }}</h2>
                <p class="font-semibold">{{ $employee->position->name }} · {{ $employee->department->name }}</p>
                <p class="text-sm text-slate-600">{{ $employee->work_email }}</p>
                <span class="badge bg-green-100 text-green-700">{{ ['active' => 'Active', 'on_leave' => 'On leave', 'pre_join' => 'Pre-join'][$employee->status] ?? $employee->status }}</span>
            </div>
        </div>
        <div class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-4">
            @if ($isOwner)<a href="{{ route('employees.edit', $employee) }}" wire:navigate class="btn-primary">Edit Personal Profile</a>@endif
            <button type="button" wire:click="setTab('history')" class="btn">Employee History</button>
            <button type="button" onclick="window.print()" class="btn">Print Profile</button>
        </div>
        <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">Employee ID</dt><dd class="font-medium">{{ $employee->employee_code }}</dd></div>
            <div><dt class="text-slate-500">Join date</dt><dd class="font-medium">{{ $employee->join_date->format('j M Y') }}</dd></div>
            <div><dt class="text-slate-500">Office location</dt><dd class="font-medium">{{ $employee->office_city }}, {{ $employee->work_country }}</dd></div>
            <div><dt class="text-slate-500">Profile status</dt><dd class="font-medium">{{ $employee->profileStatus() }}</dd></div>
        </dl>
    </section>

    <section class="card mb-5">
        <h3 class="mb-1 font-semibold">Onboarding progress</h3>
        <p class="mb-2 text-sm text-slate-600">{{ $percent }}% complete · {{ count(array_filter($steps)) }} of {{ count($steps) }} steps · Due {{ $employee->deadline()->format('j M Y') }}</p>
        <progress class="progress mb-3" value="{{ $percent }}" max="100"></progress>
        <ul class="grid gap-1 text-sm sm:grid-cols-2">
            @foreach ($steps as $label => $done)
                <li>{{ $done ? '✔' : '○' }} <span @class(['text-slate-400' => ! $done])>{{ $label }}</span></li>
            @endforeach
        </ul>
    </section>

    <div class="mb-3 flex flex-wrap gap-1 border-b border-slate-200 text-sm">
        @foreach (['personal' => 'Personal Information', 'education' => 'Education', 'employment' => 'Employment History', 'hrdocs' => 'HR Documents ('.$docCounts['all'].')', 'history' => 'Profile Change History'] as $key => $label)
            <button type="button" wire:click="setTab('{{ $key }}')" @class(['tab', 'tab-active' => $tab === $key])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'personal')
        @if (! $profile || ! $profile->isSectionSaved('personal'))
            <p class="mb-3 text-sm text-slate-500">No personal information saved yet.</p>
        @endif
        @foreach ($sections as $title => $fields)
            <section class="card mb-4">
                <h3 class="mb-2 font-semibold">{{ $title }}</h3>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    @foreach ($fields as $key => [$label])
                        <div><dt class="text-slate-500">{{ $label }}</dt><dd>{{ ($profile?->data[$key] ?? '') !== '' ? $profile->data[$key] : '—' }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endforeach
        <section class="card mb-4">
            <h3 class="mb-1 font-semibold">Work details <span class="badge bg-slate-100 text-slate-600">Managed by HR</span></h3>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Department</dt><dd>🔒 {{ $employee->department->name }}</dd></div>
                <div><dt class="text-slate-500">Position</dt><dd>🔒 {{ $employee->position->name }}</dd></div>
                <div><dt class="text-slate-500">Work country</dt><dd>🔒 {{ $employee->work_country }}</dd></div>
                <div><dt class="text-slate-500">Employment type</dt><dd>🔒 {{ $employee->employment_type }}</dd></div>
            </dl>
        </section>
    @elseif ($tab === 'education')
        <section class="card">
            @forelse ($profile?->education ?? [] as $row)
                <div class="border-b border-slate-100 py-2 text-sm last:border-0"><p class="font-medium">{{ $row['institution'] ?? '' }}</p><p class="text-slate-600">{{ $row['degree'] ?? '' }} {{ ($row['field'] ?? '') ? '· '.$row['field'] : '' }} ({{ $row['start_year'] ?? '' }}–{{ $row['end_year'] ?? '' }})</p></div>
            @empty
                <p class="text-sm text-slate-500">No education saved yet.</p>
            @endforelse
        </section>
    @elseif ($tab === 'employment')
        <section class="card">
            @forelse ($profile?->employment ?? [] as $row)
                <div class="border-b border-slate-100 py-2 text-sm last:border-0"><p class="font-medium">{{ $row['title'] ?? '' }} · {{ $row['company'] ?? '' }}</p><p class="text-slate-600">{{ $row['start_date'] ?? '' }} – {{ ($row['end_date'] ?? '') ?: 'Present' }}</p><p>{{ $row['description'] ?? '' }}</p></div>
            @empty
                <p class="text-sm text-slate-500">No employment history saved yet.</p>
            @endforelse
        </section>
    @elseif ($tab === 'hrdocs')
        @include('livewire.partials.hr-documents')
    @else
        <section class="card overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50"><tr><th class="th">Requested</th><th class="th">Reason</th><th class="th">Changes</th><th class="th">Status</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($requests as $request)
                        <tr>
                            <td class="td whitespace-nowrap">{{ $request->created_at->format('j M Y') }}</td>
                            <td class="td">{{ $request->reason }}</td>
                            <td class="td">@foreach ($request->changes as $c)<p>{{ $c['label'] }}: {{ $c['current'] ?: '—' }} → {{ $c['requested'] ?: '—' }} <span class="text-xs text-slate-500">({{ $c['decision'] }})</span></p>@endforeach</td>
                            <td class="td capitalize">{{ $request->status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="td py-6 text-center text-slate-500">No profile changes requested.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    @endif
</div>
