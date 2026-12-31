@php
    $row = 'grid gap-1 py-2.5 sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] sm:gap-4';
    $education = $profile?->education ?? [];
    $employment = $profile?->employment ?? [];
    $attachments = $profile?->attachments ?? [];
@endphp
<div>
    <x-page-header title="View Profile" :crumbs="$isOwner ? ['My Profile', 'View Profile'] : ['Employee Onboarding & Profile', 'Employee Profile and History', $employee->display_name]">
        @can('directory.view')
            <a href="{{ route('employees') }}" wire:navigate class="text-sm text-[var(--brand)]">Employee Directory</a>
        @endcan
        @if (auth()->user()->can('leave_balances.view') && \App\Support\Access::reaches(auth()->user(), $employee, 'leave_balances'))
            <a href="{{ route('leave.balances', ['employee' => $employee->id]) }}" wire:navigate class="text-sm text-[var(--brand)]">Leave balances</a>
        @endif
        <x-back-button :back="$back" />
    </x-page-header>

    @if (session('status') && $tab !== 'hrdocs')
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    @include('livewire.partials.profile.header', ['mode' => 'view'])
    @include('livewire.partials.profile.progress')
    @include('livewire.partials.employee-removal')
    @include('livewire.partials.profile.tabs', ['mode' => 'view'])

    @if ($tab === 'personal')
        @if (! $profile || ! $profile->isSectionSaved('personal'))
            <p class="mb-3 text-sm text-slate-500">No personal information saved yet.</p>
        @endif
        @foreach ($sections as $title => $fields)
            <section class="card mb-4">
                <h3 class="border-b border-slate-100 pb-3 font-semibold text-slate-900">{{ $title }}</h3>
                <dl class="divide-y divide-slate-100 text-sm">
                    @foreach ($fields as $key => [$label])
                        <div class="{{ $row }}"><dt class="font-medium text-slate-600">{{ $label }}</dt><dd class="whitespace-pre-line text-slate-900">{{ ($profile?->data[$key] ?? '') !== '' ? $profile->data[$key] : '—' }}</dd></div>
                    @endforeach
                </dl>
            </section>
            @if ($loop->first && $sees('employment'))
                @include('livewire.partials.profile.work-details')
            @endif
        @endforeach
        <section class="card mb-4">
            <h3 class="border-b border-slate-100 pb-3 font-semibold text-slate-900">NID / Passport</h3>
            <dl class="divide-y divide-slate-100 text-sm">
                <div class="{{ $row }}"><dt class="font-medium text-slate-600">Document type</dt><dd>{{ \App\Models\EmployeeProfile::ID_TYPES[$profile?->id_document_type] ?? '—' }}</dd></div>
                <div class="{{ $row }}"><dt class="font-medium text-slate-600">Number</dt><dd>@can('viewSensitive', $employee){{ $profile?->id_document_number ?: '—' }}@else{{ $profile?->id_document_number ? '•••• '.substr($profile->id_document_number, -4) : '—' }}@endcan</dd></div>
                <div class="{{ $row }}"><dt class="font-medium text-slate-600">File</dt><dd>@if ($profile?->id_document_path)@can('viewSensitive', $employee)<a href="{{ route('employees.id-document', $employee) }}" class="text-[var(--brand)] hover:underline">{{ $profile->id_document_name }}</a>@else<span class="text-slate-500">Uploaded (restricted)</span>@endcan @else<span class="text-slate-400">No files</span>@endif</dd></div>
            </dl>
        </section>

    @elseif (in_array($tab, ['education', 'employment'], true) && ! $sees('employment'))
        <section class="card"><p class="text-sm text-slate-500">Your role does not show this information.</p></section>
    @elseif ($tab === 'education')
        <section class="card">
            <h3 class="mb-3 border-b border-slate-100 pb-3 font-semibold text-slate-900">Education</h3>
            @if ($education === [])
                <p class="text-sm text-slate-500">No education saved yet.</p>
            @else
                <div class="overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50"><tr>
                            <th class="th">Qualification</th><th class="th">Institution</th><th class="th">Field of study</th><th class="th">Start year</th>
                            <th class="th">Completion year</th><th class="th">Institution location</th><th class="th">Grade or result</th>
                            <th class="th">Activities or achievements</th><th class="th">Certificates</th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-100 align-top">
                            @foreach ($education as $edu)
                                <tr>
                                    @foreach (['degree', 'institution', 'field', 'start_year', 'end_year', 'location', 'grade', 'activities'] as $col)
                                        <td class="td">{{ ($edu[$col] ?? '') !== '' ? $edu[$col] : '—' }}</td>
                                    @endforeach
                                    <td class="td">@include('livewire.partials.profile.files', ['files' => $edu['files'] ?? []])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="scroll-hint mt-2 text-xs text-slate-500">↔ Scroll horizontally</p>
            @endif
        </section>

    @elseif ($tab === 'employment')
        <section class="card">
            <h3 class="mb-3 border-b border-slate-100 pb-3 font-semibold text-slate-900">Previous employment</h3>
            @if ($employment === [])
                <p class="text-sm text-slate-500">No employment history saved yet.</p>
            @else
                <div class="overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50"><tr>
                            <th class="th">Employer</th><th class="th">Position</th><th class="th">Employment type</th><th class="th">Start date</th>
                            <th class="th">End date</th><th class="th">Work country</th><th class="th">City / region</th><th class="th">Industry</th>
                            <th class="th">Responsibilities</th><th class="th">Achievements</th><th class="th">Documents</th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-100 align-top">
                            @foreach ($employment as $job)
                                <tr>
                                    @foreach (['company', 'title', 'employment_type', 'start_date', 'end_date', 'country', 'city', 'industry', 'description', 'achievements'] as $col)
                                        <td class="td">{{ ($job[$col] ?? '') !== '' ? $job[$col] : ($col === 'end_date' && ($job['start_date'] ?? '') !== '' ? 'Present' : '—') }}</td>
                                    @endforeach
                                    <td class="td">@include('livewire.partials.profile.files', ['files' => $job['files'] ?? []])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="scroll-hint mt-2 text-xs text-slate-500">↔ Scroll horizontally</p>
            @endif
        </section>

    @elseif ($tab === 'documents' && ! $sees('documents'))
        <section class="card"><p class="text-sm text-slate-500">Your role does not show this information.</p></section>
    @elseif ($tab === 'documents')
        <section class="card p-0">
            <h3 class="border-b border-slate-100 px-5 py-4 font-semibold text-slate-900">Documents</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50"><tr><th class="th">Document</th><th class="th">Status</th><th class="th">Files</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 align-top">
                        <tr>
                            <td class="td font-medium">NID / Passport @if ($profile?->id_document_type)<span class="text-slate-500">({{ $profile->id_document_type }}{{ $profile->id_document_number ? ' · '.(auth()->user()->can('viewSensitive', $employee) ? $profile->id_document_number : '•••• '.substr($profile->id_document_number, -4)) : '' }})</span>@endif</td>
                            <td class="td">@if ($profile?->id_document_path)<span class="text-emerald-700">Uploaded</span>@else<span class="text-amber-700">Missing</span>@endif</td>
                            <td class="td">@if ($profile?->id_document_path)@can('viewSensitive', $employee)<a href="{{ route('employees.id-document', $employee) }}" class="text-[var(--brand)] hover:underline">{{ $profile->id_document_name }}</a>@else<span class="text-slate-500">Restricted</span>@endcan @else<span class="text-slate-400">No files</span>@endif</td>
                        </tr>
                        @foreach (\App\Models\EmployeeProfile::documentSlots($employee, $attachments) as $slot => $doc)
                            <tr>
                                <td class="td font-medium">{{ $doc['label'] }}@if ($doc['level'] === 'mandatory') <span class="text-red-600" aria-hidden="true">*</span>@endif</td>
                                <td class="td">@if (! empty($attachments[$slot]))<span class="text-emerald-700">Uploaded</span>@elseif ($doc['level'] === 'mandatory')<span class="font-medium text-red-700">Missing (mandatory)</span>@else<span class="text-slate-500">{{ $doc['level'] === 'not_needed' ? 'Not needed' : 'Optional' }}</span>@endif</td>
                                <td class="td">@include('livewire.partials.profile.files', ['files' => $attachments[$slot] ?? []])</td>
                            </tr>
                        @endforeach
                        @foreach (['Education certificates' => $education, 'Employment documents' => $employment] as $label => $rows)
                            @php $rowFiles = collect($rows)->flatMap(fn ($r) => $r['files'] ?? [])->all(); @endphp
                            <tr>
                                <td class="td font-medium">{{ $label }}</td>
                                <td class="td">@if ($rowFiles)<span class="text-emerald-700">Uploaded</span>@else<span class="text-slate-500">Optional</span>@endif</td>
                                <td class="td">@include('livewire.partials.profile.files', ['files' => $rowFiles])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

    @elseif ($tab === 'hrdocs')
        @include('livewire.partials.hr-documents')
    @else
        @include('livewire.partials.profile.history')
    @endif
</div>
