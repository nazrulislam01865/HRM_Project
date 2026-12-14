<div>
    <x-page-header title="View Profile" :crumbs="[$isOwner ? 'My Profile' : 'Employee Onboarding & Profile', $employee->display_name]">
        @can('employees.view')
            <a href="{{ route('employees') }}" wire:navigate class="text-sm text-[var(--brand)]">Employee Directory</a>
        @endcan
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
        @foreach (['personal' => 'Personal Information', 'education' => 'Education', 'employment' => 'Employment History', 'documents' => 'Documents', 'hrdocs' => 'HR Documents', 'history' => 'Profile Change History'] as $key => $label)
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
    @elseif ($tab === 'documents')
        <section class="card text-sm">
            <h3 class="mb-2 font-semibold">ID Document</h3>
            @if ($profile?->id_document_path)
                <a href="{{ route('employees.id-document', $employee) }}" class="text-[var(--brand)] underline">{{ $profile->id_document_name }}</a>
            @else
                <p class="text-slate-500">No files</p>
            @endif
        </section>
    @elseif ($tab === 'hrdocs')
        @if (session('status'))<div class="mb-3 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>@endif
        <section class="card overflow-x-auto p-0">
            <p class="px-4 py-3 text-sm text-slate-600">{{ $documents->whereNotNull('accepted_at')->count() }} of {{ $documents->count() }} accepted</p>
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50"><tr><th class="th">Document</th><th class="th">Status</th><th class="th">Signature</th><th class="th">Action</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($documents as $doc)
                        <tr wire:key="hd-{{ $doc->id }}">
                            <td class="td">{{ $doc->title }} · v{{ $doc->version }}</td>
                            <td class="td"><span @class(['badge', 'bg-green-100 text-green-700' => $doc->accepted_at, 'bg-amber-100 text-amber-700' => ! $doc->accepted_at])>{{ $doc->accepted_at ? 'Completed' : 'Pending Signature' }}</span></td>
                            <td class="td">{{ $doc->accepted_at ? $doc->signature_name.' · '.$doc->accepted_at->format('d/m/Y') : '—' }}</td>
                            <td class="td"><button wire:click="openDocument({{ $doc->id }})" class="btn">{{ $doc->accepted_at || ! $isOwner ? 'View' : 'Open' }}</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="td py-6 text-center text-slate-500">No HR documents assigned.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
        @if ($openDocId && ($open = $documents->firstWhere('id', $openDocId)))
            <section class="card mt-4">
                <h3 class="font-semibold">{{ $open->title }} · v{{ $open->version }}</h3>
                @if ($open->source === 'text')
                    <div class="my-3 max-h-80 overflow-y-auto whitespace-pre-line rounded-md border border-slate-200 bg-slate-50 p-3 text-sm">{{ $open->content }}</div>
                @else
                    @if (str_ends_with(strtolower((string) $open->file_name), '.pdf'))
                        <iframe src="{{ route('employee-documents.download', $open) }}?inline=1" class="my-3 h-96 w-full rounded-md border border-slate-300" title="{{ $open->title }}"></iframe>
                    @endif
                @endif
                <p class="mb-3 text-sm"><a href="{{ route('employee-documents.download', $open) }}" class="text-[var(--brand)] underline">Download PDF copy{{ $open->source === 'file' ? ' ('.$open->file_name.')' : '' }}</a></p>
                @if ($open->accepted_at)
                    <p class="text-sm text-green-700">Accepted by {{ $open->signature_name }} on {{ $open->accepted_at->format('j M Y') }}.</p>
                @elseif ($isOwner)
                    <form wire:submit="accept" class="space-y-3">
                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="confirmRead" class="mt-1"> I have read and accept this document.</label>
                        @error('confirmRead') <p class="error">{{ $message }}</p> @enderror
                        <div><label class="label">Type your full name to sign</label><input wire:model="signature" class="input max-w-sm">@error('signature') <p class="error">{{ $message }}</p> @enderror</div>
                        <button class="btn-primary">Accept and sign</button>
                    </form>
                @else
                    <p class="text-sm text-slate-500">Waiting for the employee to accept.</p>
                @endif
            </section>
        @endif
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
