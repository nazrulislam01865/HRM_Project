<div>
    <x-page-header title="Edit Profile" :crumbs="['Edit Profile']">
        <a href="{{ route('employees.show', $employee) }}" wire:navigate class="text-sm text-[var(--brand)]">My Profile</a>
    </x-page-header>

    @if (session('status'))
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif
    @error('submit') <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-700">{{ $message }}</div> @enderror

    <section class="card mb-5">
        <p class="font-semibold">{{ $employee->display_name }} · {{ $employee->employee_code }}</p>
        <p class="mb-2 text-sm text-slate-600">{{ $percent }}% complete · {{ count(array_filter($steps)) }} of {{ count($steps) }} steps · Due {{ $employee->deadline()->format('j M Y') }}</p>
        <progress class="progress" value="{{ $percent }}" max="100"></progress>
    </section>

    @if ($submitted)
        <div class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-800">Your profile is submitted. Every change (personal details, education, employment and ID document) is sent to HR for approval and needs a reason.</div>
    @endif

    <p class="mb-2 text-xs text-slate-500">* Required to complete a section.</p>
    <div class="mb-3 flex flex-wrap gap-1 border-b border-slate-200 text-sm">
        @foreach (\App\Models\EmployeeProfile::SECTIONS as $key => $label)
            <button type="button" wire:click="setTab('{{ $key }}')" @class(['tab', 'tab-active' => $tab === $key])>{{ $label }} {{ $profile->isSectionSaved($key) ? '✔' : '' }}</button>
        @endforeach
    </div>

    <form wire:submit="saveAndContinue">
        @if ($tab === 'personal')
            <section class="card mb-4">
                <h3 class="mb-3 font-semibold">Profile photo</h3>
                <div class="flex flex-wrap items-center gap-4">
                    @if ($photo && method_exists($photo, 'isPreviewable') && $photo->isPreviewable())
                        <img src="{{ $photo->temporaryUrl() }}" alt="Photo preview" class="h-24 w-24 rounded-full border border-slate-200 object-cover">
                    @elseif ($employee->photo_path)
                        <img src="{{ route('employees.photo', $employee) }}?v={{ $employee->updated_at->timestamp }}" alt="Current photo" class="h-24 w-24 rounded-full border border-slate-200 object-cover">
                    @else
                        <div class="flex h-24 w-24 items-center justify-center rounded-full bg-slate-200 text-3xl font-bold text-slate-500">{{ strtoupper(substr($employee->display_name, 0, 1)) }}</div>
                    @endif
                    <div class="min-w-0 flex-1">
                        <input type="file" wire:model="photo" accept="image/png,image/jpeg" class="text-sm">
                        <p class="mt-1 text-xs text-slate-500">{{ \App\Livewire\ProfileEdit::PHOTO_HINT }}</p>
                        @error('photo') <p class="error">{{ $message }}</p> @enderror
                        <div wire:loading wire:target="photo" class="mt-1 text-xs text-slate-500">Uploading…</div>
                        <div class="mt-2 flex gap-2">
                            <button type="button" wire:click="savePhoto" class="btn" @disabled(! $photo)>Save photo</button>
                            @if ($employee->photo_path)<button type="button" wire:click="removePhoto" wire:confirm="Remove your photo?" class="btn text-red-600">Remove</button>@endif
                        </div>
                    </div>
                </div>
            </section>
            @foreach ($sections as $title => $fields)
                <section class="card mb-4">
                    <h3 class="mb-3 font-semibold">{{ $title }}</h3>
                    <div class="grid gap-4 md:grid-cols-2">
                        @foreach ($fields as $key => [$label, $required, $type])
                            <div @class(['md:col-span-2' => $type === 'textarea'])>
                                <label class="label">{{ $label }} @if ($required)<span class="text-red-600">*</span>@endif</label>
                                @if ($type === 'textarea')
                                    <textarea wire:model="data.{{ $key }}" rows="3" class="input"></textarea>
                                @else
                                    <input type="{{ $type === 'text' ? 'text' : $type }}" wire:model="data.{{ $key }}" class="input">
                                @endif
                                @error("data.$key") <p class="error">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        @elseif ($tab === 'education')
            <section class="card mb-4 space-y-4">
                @foreach ($education as $i => $row)
                    <div class="grid gap-3 border-b border-slate-100 pb-4 md:grid-cols-2" wire:key="edu-{{ $i }}">
                        <div><label class="label">Institution *</label><input wire:model="education.{{ $i }}.institution" class="input">@error("education.$i.institution")<p class="error">{{ $message }}</p>@enderror</div>
                        <div><label class="label">Degree *</label><input wire:model="education.{{ $i }}.degree" class="input">@error("education.$i.degree")<p class="error">{{ $message }}</p>@enderror</div>
                        <div><label class="label">Field of study</label><input wire:model="education.{{ $i }}.field" class="input"></div>
                        <div class="grid grid-cols-2 gap-2">
                            <div><label class="label">Start year</label><input wire:model="education.{{ $i }}.start_year" maxlength="4" class="input">@error("education.$i.start_year")<p class="error">{{ $message }}</p>@enderror</div>
                            <div><label class="label">End year</label><input wire:model="education.{{ $i }}.end_year" maxlength="4" class="input">@error("education.$i.end_year")<p class="error">{{ $message }}</p>@enderror</div>
                        </div>
                        <div><button type="button" wire:click="removeEducation({{ $i }})" class="btn text-red-600">Remove</button></div>
                    </div>
                @endforeach
                <button type="button" wire:click="addEducation" class="btn">＋ Add education</button>
                <p class="text-xs text-slate-500">You can save with no entries if you have none to add.</p>
            </section>
        @elseif ($tab === 'employment')
            <section class="card mb-4 space-y-4">
                @foreach ($employment as $i => $row)
                    <div class="grid gap-3 border-b border-slate-100 pb-4 md:grid-cols-2" wire:key="emp-{{ $i }}">
                        <div><label class="label">Company *</label><input wire:model="employment.{{ $i }}.company" class="input">@error("employment.$i.company")<p class="error">{{ $message }}</p>@enderror</div>
                        <div><label class="label">Job title *</label><input wire:model="employment.{{ $i }}.title" class="input">@error("employment.$i.title")<p class="error">{{ $message }}</p>@enderror</div>
                        <div><label class="label">Start date</label><input type="date" wire:model="employment.{{ $i }}.start_date" class="input"></div>
                        <div><label class="label">End date</label><input type="date" wire:model="employment.{{ $i }}.end_date" class="input">@error("employment.$i.end_date")<p class="error">{{ $message }}</p>@enderror</div>
                        <div class="md:col-span-2"><label class="label">Description</label><textarea wire:model="employment.{{ $i }}.description" rows="2" class="input"></textarea></div>
                        <div><button type="button" wire:click="removeEmployment({{ $i }})" class="btn text-red-600">Remove</button></div>
                    </div>
                @endforeach
                <button type="button" wire:click="addEmployment" class="btn">＋ Add employment</button>
                <p class="text-xs text-slate-500">You can save with no entries if this is your first job.</p>
            </section>
        @else
            <section class="card mb-4">
                <h3 class="mb-2 font-semibold">ID Document <span class="text-red-600">*</span></h3>
                @if ($profile->id_document_path)
                    <p class="mb-2 text-sm">Uploaded: <a href="{{ route('employees.id-document', $employee) }}" class="text-[var(--brand)] underline">{{ $profile->id_document_name }}</a></p>
                @else
                    <p class="mb-2 text-sm text-amber-700">Missing · required</p>
                @endif
                <input type="file" wire:model="idDocument" accept=".pdf,.png,.jpg,.jpeg" class="text-sm">
                <p class="mt-1 text-xs text-slate-500">PDF, PNG or JPEG, up to 10 MB.</p>
                @error('idDocument') <p class="error">{{ $message }}</p> @enderror
            </section>
        @endif

        @if ($submitted)
            <section class="card mb-4">
                <label class="label">Reason for change <span class="text-red-600">*</span></label>
                <textarea wire:model="reason" rows="2" class="input"></textarea>
                @error('reason') <p class="error">{{ $message }}</p> @enderror
            </section>
        @endif

        <div class="flex flex-wrap gap-2">
            @unless ($submitted)<button type="button" wire:click="saveDraft" class="btn">Save tab as draft</button>@endunless
            <button class="btn-primary">{{ $submitted ? 'Send change request' : 'Save and continue' }}</button>
            @unless ($submitted)
                <button type="button" wire:click="submitProfile" wire:confirm="Submit your profile? Later changes will need HR approval." class="btn border-[var(--brand)] text-[var(--brand)]">Submit Profile</button>
            @endunless
        </div>
    </form>
</div>
