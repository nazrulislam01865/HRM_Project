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
                <span>Your profile is submitted. Changes on this tab are sent to {{ $employee->approverLabel() }} for approval with a short reason; your record updates once they approve.</span>
                @if ($pendingRequests)
                    <button type="button" wire:click="setTab('history')" class="font-medium underline">{{ $pendingRequests }} {{ Str::plural('request', $pendingRequests) }} waiting for {{ $employee->approverLabel() }}</button>
                @endif
            </div>
        @elseif (! $isSelf)
            <div class="mb-4 rounded-md border border-blue-200 bg-blue-50 px-4 py-2.5 text-sm text-blue-800">You are editing {{ $employee->display_name }}’s profile as HR. Saved changes apply straight away and are recorded in the audit log.</div>
        @else
            <div class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-1 rounded-md border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-600">
                <span class="font-medium text-slate-800">Step {{ $stepNo + 1 }} of 4 · {{ \App\Models\EmployeeProfile::SECTIONS[$tab] }}</span>
                <span>Fill each tab and save it. On the last tab, submit your profile to {{ $employee->approverLabel() }} for review.</span>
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
                    @if ($title === 'Permanent Address')
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                            <h3 class="font-semibold text-slate-900">{{ $title }}</h3>
                            <button type="button" wire:click="copyPresentAddress" wire:loading.attr="disabled" wire:target="copyPresentAddress" class="btn px-3 py-1.5 text-sm">Same as present address</button>
                        </div>
                    @else
                    <h3 class="border-b border-slate-100 pb-3 font-semibold text-slate-900">{{ $title }}</h3>
                    @endif
                    <div class="divide-y divide-slate-100">
                        @foreach ($fields as $key => [$label, $required, $type])
                            <div class="{{ $row }}">
                                <label for="f-{{ $key }}" class="text-sm font-medium text-slate-600">{{ $label }} @if ($required)<span class="text-red-600">*</span>@endif</label>
                                <div>
                                    @if ($type === 'textarea')
                                        <textarea id="f-{{ $key }}" wire:model="data.{{ $key }}" rows="2" class="input"></textarea>
                                    @elseif ($type === 'phone')
                                        {{-- Emergency contacts may live elsewhere, so only the person's own numbers follow their country. --}}
                                        <x-phone-input wire-model="data.{{ $key }}" id="f-{{ $key }}" :required="$required"
                                            :country="($data['present_country'] ?? '') ?: ($employee->work_country ?? null)"
                                            :country-field="$key === 'emergency_phone' ? null : 'f-present_country'" />
                                    @elseif ($type === 'country')
                                        <select id="f-{{ $key }}" wire:model="data.{{ $key }}" class="input">
                                            <option value="">Select country</option>
                                            @if (($data[$key] ?? '') !== '' && ! array_key_exists($data[$key], config('countries')))
                                                <option value="{{ $data[$key] }}">{{ $data[$key] }}</option>
                                            @endif
                                            @foreach (array_keys(config('countries')) as $name)<option>{{ $name }}</option>@endforeach
                                        </select>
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

        @elseif ($tab === 'education' || $tab === 'employment')
            @php
                $isEdu = $tab === 'education';
                $rows = $isEdu ? $education : $employment;
                $thisYear = (int) now()->year;
                $req = '<span class="text-red-600">*</span>';
                // Field layout follows the prototype: one card per entry, fields in rows of up to three.
                $groups = $isEdu
                    ? [['degree', 'institution', 'field'], ['start_year', 'end_year'], ['location', 'grade', 'activities']]
                    : [['company', 'title', 'employment_type'], ['start_date', 'end_date'], ['country', 'city', 'industry'], ['description', 'achievements']];
                $fields = $isEdu ? [
                    'degree' => ['Qualification', true, 'text', 'e.g. BSc in Computer Science'],
                    'institution' => ['Institution', true, 'text', ''],
                    'field' => ['Field of study', true, 'text', ''],
                    'start_year' => ['Start year', true, 'year', range($thisYear, 1960)],
                    'end_year' => ['Completion year (or expected)', true, 'year', range($thisYear + 6, 1960)],
                    'location' => ['Institution location', true, 'text', 'City, country'],
                    'grade' => ['Grade or result', true, 'text', 'e.g. CGPA 3.60 / 4.00'],
                    'activities' => ['Activities or achievements', false, 'textarea', ''],
                ] : [
                    'company' => ['Employer', true, 'text', ''],
                    'title' => ['Position', true, 'text', ''],
                    'employment_type' => ['Employment type', false, 'select', ['Full-time', 'Part-time', 'Contract', 'Internship', 'Freelance']],
                    'start_date' => ['Start date', true, 'date', ''],
                    'end_date' => ['End date', false, 'date', 'Leave empty if you still work here'],
                    'country' => ['Work country', false, 'text', ''],
                    'city' => ['City / region', false, 'text', ''],
                    'industry' => ['Industry', false, 'text', ''],
                    'description' => ['Responsibilities', false, 'textarea', ''],
                    'achievements' => ['Achievements', false, 'textarea', ''],
                ];
                $list = $isEdu ? 'education' : 'employment';
                $noneProp = $isEdu ? 'noEducation' : 'noEmployment';
            @endphp
            <section class="card mb-4">
                <div class="mb-4 border-b border-slate-100 pb-3">
                    <h3 class="font-semibold text-slate-900">{{ $isEdu ? 'Education' : 'Employment History' }}</h3>
                    <p class="mt-0.5 text-sm text-slate-500">
                        {{ $isEdu ? 'Add each qualification, starting with the most recent. Upload the certificate or transcript for each one.' : 'Add your previous jobs, starting with the most recent. Upload payslips, release or experience letters if you have them.' }}
                        Fields marked {!! $req !!} are required.
                    </p>
                </div>

                @foreach ($rows as $i => $row)
                    <fieldset wire:key="{{ $list }}-{{ $i }}" class="mb-4 min-w-0 rounded-xl border border-slate-200 p-4">
                        <legend class="px-1.5 text-sm font-semibold text-slate-800">{{ $isEdu ? 'Education' : 'Job' }} {{ $i + 1 }}</legend>
                        @foreach ($groups as $g => $keys)
                            <div @class(['grid gap-x-4 gap-y-3 sm:grid-cols-2', 'lg:grid-cols-3' => count($keys) === 3, 'mt-3' => $g > 0])>
                                @foreach ($keys as $key)
                                    @php [$label, $required, $type, $extra] = $fields[$key]; $id = "{$list}-{$i}-{$key}"; @endphp
                                    <div class="min-w-0">
                                        <label for="{{ $id }}" class="label">{{ $label }} @if ($required){!! $req !!}@endif</label>
                                        @if ($type === 'year')
                                            <select id="{{ $id }}" wire:model="{{ $list }}.{{ $i }}.{{ $key }}" class="input">
                                                <option value="">Select year</option>
                                                @foreach ($extra as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach
                                            </select>
                                        @elseif ($type === 'select')
                                            <select id="{{ $id }}" wire:model="{{ $list }}.{{ $i }}.{{ $key }}" class="input">
                                                <option value="">Select…</option>
                                                @foreach ($extra as $o)<option>{{ $o }}</option>@endforeach
                                            </select>
                                        @elseif ($type === 'textarea')
                                            <textarea id="{{ $id }}" wire:model="{{ $list }}.{{ $i }}.{{ $key }}" rows="2" class="input"></textarea>
                                        @else
                                            <input id="{{ $id }}" type="{{ $type }}" wire:model="{{ $list }}.{{ $i }}.{{ $key }}" @if ($extra && $type === 'text') placeholder="{{ $extra }}" @endif class="input">
                                            @if ($extra && $type === 'date')<p class="mt-1 text-xs text-slate-400">{{ $extra }}</p>@endif
                                        @endif
                                        @error("$list.$i.$key")<p class="error">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>
                        @endforeach

                        <div class="mt-4 rounded-lg border border-dashed border-slate-300 bg-slate-50 p-3">
                            <p class="mb-2 text-sm font-medium text-slate-700">{{ $isEdu ? 'Certificates and transcripts' : 'Payslips, resignation / release or recognition letters' }}</p>
                            @include('livewire.partials.profile.files', ['files' => $row['files'] ?? [], 'remove' => ['list' => $list, 'index' => $i]])
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <select wire:model="{{ $isEdu ? 'eduKind' : 'empKind' }}.{{ $i }}" aria-label="File type" class="input h-8 w-auto py-1 text-xs">
                                    @foreach ($isEdu ? \App\Models\EmployeeProfile::EDUCATION_FILE_KINDS : \App\Models\EmployeeProfile::EMPLOYMENT_FILE_KINDS as $kind)<option>{{ $kind }}</option>@endforeach
                                </select>
                                <label class="btn relative h-8 cursor-pointer px-3 py-1 text-xs">
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5l5 5M4 16v3a2 2 0 002 2h12a2 2 0 002-2v-3"/></svg>
                                    Upload file
                                    <input type="file" wire:model="{{ $isEdu ? 'eduFile' : 'empFile' }}.{{ $i }}" accept="{{ $accept }}" class="sr-only">
                                </label>
                                <span class="text-xs text-slate-500">PDF, Word, JPG or PNG, up to 10 MB.</span>
                            </div>
                            @error(($isEdu ? 'eduFile' : 'empFile').".$i")<p class="error">{{ $message }}</p>@enderror
                        </div>

                        <div class="mt-3 flex justify-end">
                            <button type="button" wire:click="{{ $isEdu ? 'removeEducation' : 'removeEmployment' }}({{ $i }})" wire:confirm="Remove {{ $isEdu ? 'education' : 'job' }} {{ $i + 1 }}?" class="rounded px-2 py-1 text-sm font-medium text-red-600 hover:bg-red-50">Remove {{ $isEdu ? 'education entry' : 'job' }}</button>
                        </div>
                    </fieldset>
                @endforeach

                @if ($rows === [])
                    <label class="mb-3 flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" wire:model="{{ $noneProp }}" class="h-4 w-4 rounded border-slate-300">
                        {{ $isEdu ? 'I have no education to add' : 'I have no previous employment to add' }}
                    </label>
                    @error($noneProp)<p class="error -mt-2 mb-3">{{ $message }}</p>@enderror
                @endif
                <button type="button" wire:click="{{ $isEdu ? 'addEducation' : 'addEmployment' }}" class="btn">
                    ＋ {{ $isEdu ? ($rows ? 'Add another education' : 'Add education') : ($rows ? 'Add another job' : 'Add previous job') }}
                </button>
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
                                <p class="mb-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900"><strong>{{ $idDocument->getClientOriginalName() }}</strong> is ready but not saved yet. {{ $submitted ? 'Send the change request below' : 'Save this tab below' }} to replace <span class="line-through">{{ $profile->id_document_name }}</span>{{ $submitted ? '; the current file stays until HR approves the change' : '' }}.</p>
                            @elseif ($profile->id_document_path && $pendingIdFile)
                                <p class="mb-2 text-sm">Current file: <a href="{{ route('employees.id-document', $employee) }}" class="text-[var(--brand)] underline">{{ $profile->id_document_name }}</a> · <span class="text-amber-700">{{ $pendingIdFile }} is waiting for HR approval</span></p>
                            @elseif ($profile->id_document_path)
                                <p class="mb-2 text-sm">Current file: <a href="{{ route('employees.id-document', $employee) }}" class="text-[var(--brand)] underline">{{ $profile->id_document_name }}</a></p>
                            @else
                                <p class="mb-2 text-sm text-amber-700">Missing · required</p>
                            @endif
                            <x-file-upload wire-model="idDocument" :selected="$idDocument" accept=".pdf,.png,.jpg,.jpeg" hint="Scan both sides of the NID, or the photo page of the passport, into one PDF, PNG or JPEG (up to 10 MB)." />
                        </div>
                    </div>
                </div>
            </section>

            <section class="card mb-4 p-0">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h3 class="font-semibold text-slate-900">Documents</h3>
                    <p class="mt-0.5 text-sm text-slate-500">The documents HR needs for your role. Those marked <span class="text-red-600">*</span> are mandatory and must be uploaded before you can submit your profile.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50"><tr><th class="th">Document</th><th class="th">Status</th><th class="th">Files</th><th class="th text-right">Upload</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 align-top">
                            <tr>
                                <td class="td font-medium">NID / Passport</td>
                                <td class="td">
                                    @if ($idDocument)<span class="text-amber-700">New file not saved</span>
                                    @elseif ($pendingIdFile)<span class="text-amber-700">Waiting for HR</span>
                                    @elseif ($profile->id_document_path)<span class="text-emerald-700">Uploaded</span>
                                    @else<span class="text-amber-700">Missing</span>@endif
                                </td>
                                <td class="td">
                                    @if ($idDocument)
                                        <span class="font-medium text-slate-800">{{ $idDocument->getClientOriginalName() }}</span>
                                        @if ($profile->id_document_path)<span class="block text-xs text-slate-400">replaces <span class="line-through">{{ $profile->id_document_name }}</span></span>@endif
                                    @elseif ($profile->id_document_path)
                                        <a href="{{ route('employees.id-document', $employee) }}" class="text-[var(--brand)] hover:underline">{{ $profile->id_document_name }}</a>
                                        @if ($pendingIdFile)<span class="block text-xs text-amber-700">New: {{ $pendingIdFile }} (waiting for HR approval)</span>@endif
                                    @else<span class="text-slate-400">No files</span>@endif
                                </td>
                                <td class="td text-right text-xs text-slate-500">Use the card above</td>
                            </tr>
                            @foreach ($docSlots as $slot => $doc)
                                @php $has = ! empty($attachments[$slot]); @endphp
                                <tr wire:key="slot-{{ $slot }}">
                                    <td class="td">
                                        <span class="font-medium">{{ $doc['label'] }}</span>@if ($doc['level'] === 'mandatory') <span class="text-red-600" aria-hidden="true">*</span>@endif
                                        @if ($doc['instructions'])<p class="text-xs text-slate-500">{{ $doc['instructions'] }}</p>@endif
                                    </td>
                                    <td class="td whitespace-nowrap">
                                        @if ($has)<span class="text-emerald-700">Uploaded</span>
                                        @elseif ($doc['level'] === 'mandatory')<span class="font-medium text-red-700">Mandatory</span>
                                        @elseif ($doc['level'] === 'not_needed')<span class="text-slate-400">No longer needed</span>
                                        @else<span class="text-slate-500">Optional</span>@endif
                                    </td>
                                    <td class="td">
                                        @include('livewire.partials.profile.files', ['files' => $attachments[$slot] ?? [], 'remove' => ['list' => 'attachments', 'index' => $slot]])
                                        @error("attachmentFile.$slot")<p class="error">{{ $message }}</p>@enderror
                                    </td>
                                    <td class="td text-right">
                                        @if ($doc['level'] !== 'not_needed' || $has)
                                            <label class="btn relative cursor-pointer px-2 py-1 text-xs">{{ $doc['multiple'] || ! $has ? '＋ Upload' : 'Replace' }}
                                                <input type="file" wire:model="attachmentFile.{{ $slot }}" accept="{{ $accept }}" class="sr-only">
                                            </label>
                                        @endif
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
