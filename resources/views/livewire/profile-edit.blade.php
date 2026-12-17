@php
    $row = 'grid gap-1 py-2.5 sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] sm:items-center sm:gap-4';
    $cell = 'w-full min-w-[9rem] rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm outline-none focus:border-[var(--brand)] focus:ring-2 focus:ring-[var(--brand)]/20';
    $accept = '.pdf,.png,.jpg,.jpeg,.doc,.docx';
@endphp
<div>
    <x-page-header title="Edit Profile" :crumbs="$isOwner ? ['My Profile', 'Edit Profile'] : ['Employee Onboarding & Profile', 'Employee Profile and History', 'Edit Profile']">
        @if ($isOwner)
            <a href="{{ route('employees.show', $employee) }}" wire:navigate class="text-sm text-[var(--brand)]">My Profile</a>
        @else
            <a href="{{ route('employees') }}" wire:navigate class="text-sm text-[var(--brand)]">Employee Directory</a>
        @endif
    </x-page-header>

    @if (session('status'))
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif
    @error('submit') <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-700">{{ $message }}</div> @enderror

    @include('livewire.partials.profile.header', ['mode' => 'edit'])

    @php
        $order = ['personal', 'education', 'employment', 'documents'];
        $stepNo = array_search($tab, $order, true);
        $isLast = $tab === 'documents';
    @endphp
    @if ($formTab)
        @if ($submitted)
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-md border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-800">
                <span>Your profile is submitted. Changes on this tab are sent to HR for approval with a short reason; your record updates once HR approves.</span>
                @if ($pendingRequests)
                    <button type="button" wire:click="setTab('history')" class="font-medium underline">{{ $pendingRequests }} {{ Str::plural('request', $pendingRequests) }} waiting for HR</button>
                @endif
            </div>
        @elseif (! $isSelf)
            <div class="mb-4 rounded-md border border-blue-200 bg-blue-50 px-4 py-2.5 text-sm text-blue-800">You are editing {{ $employee->display_name }}’s profile as HR. Saved changes apply straight away and are recorded in the audit log.</div>
        @else
            <div class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-1 rounded-md border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-600">
                <span class="font-medium text-slate-800">Step {{ $stepNo + 1 }} of 4 · {{ \App\Models\EmployeeProfile::SECTIONS[$tab] }}</span>
                <span>Fill each tab and save it. On the last tab, submit your profile to HR for review.</span>
            </div>
        @endif
    @endif

    @include('livewire.partials.profile.tabs', ['mode' => 'edit'])

    @if ($tab === 'history')
        @include('livewire.partials.profile.history')
    @elseif ($tab === 'hrdocs')
        @include('livewire.partials.hr-documents')
    @else
    <form wire:submit="saveAndContinue">
        @if ($tab === 'personal')
            @foreach ($sections as $title => $fields)
                <section class="card mb-4">
                    <h3 class="border-b border-slate-100 pb-3 font-semibold text-slate-900">{{ $title }}</h3>
                    <div class="divide-y divide-slate-100">
                        @foreach ($fields as $key => [$label, $required, $type])
                            <div class="{{ $row }}">
                                <label for="f-{{ $key }}" class="text-sm font-medium text-slate-600">{{ $label }} @if ($required)<span class="text-red-600">*</span>@endif</label>
                                <div>
                                    @if ($type === 'textarea')
                                        <textarea id="f-{{ $key }}" wire:model="data.{{ $key }}" rows="2" class="input"></textarea>
                                    @else
                                        <input id="f-{{ $key }}" type="{{ $type === 'text' ? 'text' : $type }}" wire:model="data.{{ $key }}" class="input">
                                    @endif
                                    @error("data.$key") <p class="error">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
                @if ($loop->first)
                    @include('livewire.partials.profile.work-details')
                @endif
            @endforeach

            <section class="card mb-4">
                <h3 class="mb-3 border-b border-slate-100 pb-3 font-semibold text-slate-900">Profile photo</h3>
                <x-photo-upload wire-model="photo" label="photo"
                    :current-url="$employee->photo_path ? route('employees.photo', $employee).'?v='.$employee->updated_at->timestamp : null"
                    :initials="strtoupper(substr($employee->display_name, 0, 1))"
                    :hint="\App\Livewire\ProfileEdit::PHOTO_HINT"
                    auto-save-method="savePhoto"
                    :remove-method="$employee->photo_path ? 'removePhoto' : null" />
            </section>

        @elseif ($tab === 'education')
            <section class="card mb-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <h3 class="font-semibold text-slate-900">Education</h3>
                    <button type="button" wire:click="addEducation" class="btn">＋ Add education</button>
                </div>
                @if ($education === [])
                    <p class="py-4 text-sm text-slate-500">No education added. Use “Add education”, or save the tab empty if you have none to add. Every field of an added entry is required.</p>
                @else
                    <div class="overflow-x-auto rounded-lg border border-slate-200">
                        <table class="min-w-[1500px] divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50"><tr>
                                <th class="th">Qualification *</th><th class="th">Institution *</th><th class="th">Field of study *</th>
                                <th class="th">Start year *</th><th class="th">Completion year *</th><th class="th">Institution location *</th>
                                <th class="th">Grade or result *</th><th class="th">Activities or achievements *</th>
                                <th class="th min-w-[18rem]">Certificates</th><th class="th" aria-label="Remove"></th>
                            </tr></thead>
                            <tbody class="divide-y divide-slate-100 align-top">
                                @foreach ($education as $i => $edu)
                                    <tr wire:key="edu-{{ $i }}">
                                        <td class="td"><input wire:model="education.{{ $i }}.degree" placeholder="e.g. BBA" aria-label="Qualification" class="{{ $cell }}">@error("education.$i.degree")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td"><input wire:model="education.{{ $i }}.institution" aria-label="Institution" class="{{ $cell }}">@error("education.$i.institution")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td"><input wire:model="education.{{ $i }}.field" aria-label="Field of study" class="{{ $cell }}">@error("education.$i.field")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td"><input wire:model="education.{{ $i }}.start_year" maxlength="4" inputmode="numeric" placeholder="YYYY" aria-label="Start year" class="{{ $cell }} min-w-[5.5rem]">@error("education.$i.start_year")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td"><input wire:model="education.{{ $i }}.end_year" maxlength="4" inputmode="numeric" placeholder="YYYY" aria-label="Completion year" class="{{ $cell }} min-w-[5.5rem]">@error("education.$i.end_year")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td"><input wire:model="education.{{ $i }}.location" aria-label="Institution location" class="{{ $cell }}">@error("education.$i.location")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td"><input wire:model="education.{{ $i }}.grade" placeholder="e.g. CGPA 3.6" aria-label="Grade or result" class="{{ $cell }}">@error("education.$i.grade")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td"><textarea wire:model="education.{{ $i }}.activities" rows="1" aria-label="Activities or achievements" class="{{ $cell }} min-w-[12rem]"></textarea>@error("education.$i.activities")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td">
                                            @include('livewire.partials.profile.files', ['files' => $edu['files'] ?? [], 'remove' => ['list' => 'education', 'index' => $i]])
                                            <div class="mt-2 flex items-center gap-1.5">
                                                <select wire:model="eduKind.{{ $i }}" aria-label="File type" class="rounded-md border border-slate-300 px-1.5 py-1 text-xs">
                                                    @foreach (\App\Models\EmployeeProfile::EDUCATION_FILE_KINDS as $kind)<option>{{ $kind }}</option>@endforeach
                                                </select>
                                                <label class="btn relative cursor-pointer px-2 py-1 text-xs">＋ Upload
                                                    <input type="file" wire:model="eduFile.{{ $i }}" accept="{{ $accept }}" class="sr-only">
                                                </label>
                                                <span wire:loading wire:target="eduFile.{{ $i }}" class="text-xs text-slate-500">Uploading…</span>
                                            </div>
                                            @error("eduFile.$i")<p class="error">{{ $message }}</p>@enderror
                                        </td>
                                        <td class="td"><button type="button" wire:click="removeEducation({{ $i }})" wire:confirm="Remove this education entry?" class="text-sm text-red-600 hover:underline">Remove</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">↔ Scroll horizontally to see every column. Every field marked * must be filled in to save. Upload certificates or transcripts as PDF, Word, JPG or PNG (up to 10 MB each).</p>
                @endif
            </section>

        @elseif ($tab === 'employment')
            <section class="card mb-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <h3 class="font-semibold text-slate-900">Previous employment</h3>
                    <button type="button" wire:click="addEmployment" class="btn">＋ Add employment</button>
                </div>
                @if ($employment === [])
                    <p class="py-4 text-sm text-slate-500">No previous employment added. Save the tab empty if this is your first job.</p>
                @else
                    <div class="overflow-x-auto rounded-lg border border-slate-200">
                        <table class="min-w-[1650px] divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50"><tr>
                                <th class="th">Employer *</th><th class="th">Position *</th><th class="th">Employment type</th>
                                <th class="th">Start date</th><th class="th">End date</th><th class="th">Work country</th>
                                <th class="th">City / region</th><th class="th">Industry</th><th class="th">Responsibilities</th>
                                <th class="th min-w-[20rem]">Payslip / resignation / recognition letters</th><th class="th" aria-label="Remove"></th>
                            </tr></thead>
                            <tbody class="divide-y divide-slate-100 align-top">
                                @foreach ($employment as $i => $job)
                                    <tr wire:key="emp-{{ $i }}">
                                        <td class="td"><input wire:model="employment.{{ $i }}.company" aria-label="Employer" class="{{ $cell }}">@error("employment.$i.company")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td"><input wire:model="employment.{{ $i }}.title" aria-label="Position" class="{{ $cell }}">@error("employment.$i.title")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td">
                                            <select wire:model="employment.{{ $i }}.employment_type" aria-label="Employment type" class="{{ $cell }}">
                                                <option value="">—</option>
                                                @foreach (['Full-time', 'Part-time', 'Contract', 'Internship', 'Freelance'] as $type)<option>{{ $type }}</option>@endforeach
                                            </select>
                                        </td>
                                        <td class="td"><input type="date" wire:model="employment.{{ $i }}.start_date" aria-label="Start date" class="{{ $cell }}">@error("employment.$i.start_date")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td"><input type="date" wire:model="employment.{{ $i }}.end_date" aria-label="End date" class="{{ $cell }}">@error("employment.$i.end_date")<p class="error">{{ $message }}</p>@enderror</td>
                                        <td class="td"><input wire:model="employment.{{ $i }}.country" aria-label="Work country" class="{{ $cell }}"></td>
                                        <td class="td"><input wire:model="employment.{{ $i }}.city" aria-label="City or region" class="{{ $cell }}"></td>
                                        <td class="td"><input wire:model="employment.{{ $i }}.industry" aria-label="Industry" class="{{ $cell }}"></td>
                                        <td class="td"><textarea wire:model="employment.{{ $i }}.description" rows="1" aria-label="Responsibilities" class="{{ $cell }} min-w-[12rem]"></textarea></td>
                                        <td class="td">
                                            @include('livewire.partials.profile.files', ['files' => $job['files'] ?? [], 'remove' => ['list' => 'employment', 'index' => $i]])
                                            <div class="mt-2 flex items-center gap-1.5">
                                                <select wire:model="empKind.{{ $i }}" aria-label="File type" class="rounded-md border border-slate-300 px-1.5 py-1 text-xs">
                                                    @foreach (\App\Models\EmployeeProfile::EMPLOYMENT_FILE_KINDS as $kind)<option>{{ $kind }}</option>@endforeach
                                                </select>
                                                <label class="btn relative cursor-pointer px-2 py-1 text-xs">＋ Upload
                                                    <input type="file" wire:model="empFile.{{ $i }}" accept="{{ $accept }}" class="sr-only">
                                                </label>
                                                <span wire:loading wire:target="empFile.{{ $i }}" class="text-xs text-slate-500">Uploading…</span>
                                            </div>
                                            @error("empFile.$i")<p class="error">{{ $message }}</p>@enderror
                                        </td>
                                        <td class="td"><button type="button" wire:click="removeEmployment({{ $i }})" wire:confirm="Remove this employment entry?" class="text-sm text-red-600 hover:underline">Remove</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">↔ Scroll horizontally to see every column. Choose the file type, then upload payslips, resignation/release letters, experience certificates or recognition letters (PDF, Word, JPG or PNG, up to 10 MB each).</p>
                @endif
            </section>

        @else
            <section class="card mb-4">
                <h3 class="mb-1 border-b border-slate-100 pb-3 font-semibold text-slate-900">NID / Passport <span class="text-red-600">*</span></h3>
                <div class="divide-y divide-slate-100">
                    <div class="{{ $row }}">
                        <span class="text-sm font-medium text-slate-600">Document type <span class="text-red-600">*</span></span>
                        <div>
                            <div class="flex flex-wrap gap-4 text-sm">
                                @foreach (\App\Models\EmployeeProfile::ID_TYPES as $value => $label)
                                    <label class="inline-flex items-center gap-2"><input type="radio" wire:model.live="idType" value="{{ $value }}" class="h-4 w-4"> {{ $label }}</label>
                                @endforeach
                            </div>
                            @error('idType') <p class="error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="{{ $row }}">
                        <label for="id-number" class="text-sm font-medium text-slate-600">{{ $idType === 'Passport' ? 'Passport number' : ($idType === 'NID' ? 'NID number' : 'NID / passport number') }} <span class="text-red-600">*</span></label>
                        <div>
                            <input id="id-number" wire:model="idNumber" maxlength="50" autocomplete="off" class="input">
                            @error('idNumber') <p class="error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="{{ $row }} sm:items-start">
                        <span class="pt-1 text-sm font-medium text-slate-600">Copy of NID / passport <span class="text-red-600">*</span></span>
                        <div>
                            @if ($profile->id_document_path && $idDocument)
                                <p class="mb-2 text-sm text-slate-600"><span class="text-slate-400 line-through">{{ $profile->id_document_name }}</span> will be replaced by <strong>{{ $idDocument->getClientOriginalName() }}</strong> {{ $submitted ? 'once HR approves it' : 'when you save' }}. The old file is then deleted.</p>
                            @elseif ($profile->id_document_path)
                                <p class="mb-2 text-sm">Current file: <a href="{{ route('employees.id-document', $employee) }}" class="text-[var(--brand)] underline">{{ $profile->id_document_name }}</a></p>
                            @else
                                <p class="mb-2 text-sm text-amber-700">Missing · required</p>
                            @endif
                            <x-file-upload wire-model="idDocument" accept=".pdf,.png,.jpg,.jpeg" hint="Scan both sides of the NID, or the photo page of the passport, into one PDF, PNG or JPEG (up to 10 MB)." />
                        </div>
                    </div>
                </div>
            </section>

            <section class="card mb-4 p-0">
                <h3 class="border-b border-slate-100 px-5 py-4 font-semibold text-slate-900">Documents</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50"><tr><th class="th">Document</th><th class="th">Status</th><th class="th">Files</th><th class="th text-right">Upload</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 align-top">
                            <tr>
                                <td class="td font-medium">NID / Passport</td>
                                <td class="td">@if ($profile->id_document_path)<span class="text-emerald-700">Uploaded</span>@else<span class="text-amber-700">Missing</span>@endif</td>
                                <td class="td">@if ($profile->id_document_path)<a href="{{ route('employees.id-document', $employee) }}" class="text-[var(--brand)] hover:underline">{{ $profile->id_document_name }}</a>@else<span class="text-slate-400">No files</span>@endif</td>
                                <td class="td text-right text-xs text-slate-500">Use the card above</td>
                            </tr>
                            @foreach (\App\Models\EmployeeProfile::ATTACHMENT_SLOTS as $slot => $label)
                                <tr wire:key="slot-{{ $slot }}">
                                    <td class="td font-medium">{{ $label }}</td>
                                    <td class="td">@if (! empty($attachments[$slot]))<span class="text-emerald-700">Uploaded</span>@else<span class="text-slate-500">Optional</span>@endif</td>
                                    <td class="td">
                                        @include('livewire.partials.profile.files', ['files' => $attachments[$slot] ?? [], 'remove' => ['list' => 'attachments', 'index' => $slot]])
                                        @error("attachmentFile.$slot")<p class="error">{{ $message }}</p>@enderror
                                    </td>
                                    <td class="td text-right">
                                        <label class="btn relative cursor-pointer px-2 py-1 text-xs">{{ $slot === 'additional' || empty($attachments[$slot]) ? '＋ Upload' : 'Replace' }}
                                            <input type="file" wire:model="attachmentFile.{{ $slot }}" accept="{{ $accept }}" class="sr-only">
                                        </label>
                                        <span wire:loading wire:target="attachmentFile.{{ $slot }}" class="block text-xs text-slate-500">Uploading…</span>
                                    </td>
                                </tr>
                            @endforeach
                            @foreach (['Education certificates' => [$education, 'education'], 'Employment documents' => [$employment, 'employment']] as $label => [$rows, $tabKey])
                                @php $rowFiles = collect($rows)->flatMap(fn ($r) => $r['files'] ?? [])->all(); @endphp
                                <tr>
                                    <td class="td font-medium">{{ $label }}</td>
                                    <td class="td">@if ($rowFiles)<span class="text-emerald-700">Uploaded</span>@else<span class="text-slate-500">Optional</span>@endif</td>
                                    <td class="td">@include('livewire.partials.profile.files', ['files' => $rowFiles])</td>
                                    <td class="td text-right"><button type="button" wire:click="setTab('{{ $tabKey }}')" class="text-xs text-[var(--brand)] hover:underline">Manage on {{ $tabKey === 'education' ? 'Education' : 'Employment History' }}</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="px-5 py-3 text-xs text-slate-500">PDF, Word, JPG or PNG, up to 10 MB each. New files are kept when you save this tab.</p>
            </section>
        @endif

        @if ($submitted)
            <section class="card mb-4">
                <label class="label">Reason for change <span class="text-red-600">*</span></label>
                <textarea wire:model="reason" rows="2" class="input"></textarea>
                @error('reason') <p class="error">{{ $message }}</p> @enderror
            </section>
        @endif

        <div class="flex flex-wrap items-center gap-2">
            @if ($submitted)
                <button class="btn-primary" wire:loading.attr="disabled">Send change request to HR</button>
            @elseif (! $isSelf || $everSubmitted)
                <button class="btn-primary" wire:loading.attr="disabled">Save changes</button>
            @else
                @if ($stepNo > 0)
                    <button type="button" wire:click="setTab('{{ $order[$stepNo - 1] }}')" class="btn">← Back</button>
                @endif
                <button type="button" wire:click="saveDraft" class="btn">Save draft</button>
                @if ($isLast)
                    <button type="button" wire:click="saveAndSubmit" wire:loading.attr="disabled" wire:confirm="Submit your profile to HR? After this, changes need HR approval." class="btn-primary">Save and submit for review</button>
                @else
                    <button class="btn-primary" wire:loading.attr="disabled">Save and continue →</button>
                @endif
            @endif
            <span class="text-xs text-slate-500">* Required to complete a section.</span>
        </div>
        @error('submit') <p class="error mt-2">{{ $message }}</p> @enderror
    </form>
    @endif

    @include('livewire.partials.profile.progress')
</div>
