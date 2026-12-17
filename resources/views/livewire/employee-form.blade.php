<div>
    <x-page-header title="Add Employee" :crumbs="['Onboarding & Profile', 'Add Employee']">
        <a href="{{ route('employees') }}" wire:navigate class="text-sm text-[var(--brand)]">Employee Directory</a>
    </x-page-header>

    @if (session('status'))
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    @if ($drafts->isNotEmpty())
        <div class="card mb-5 p-0">
            <h2 class="border-b border-slate-200 px-5 py-3 text-sm font-semibold">Saved drafts ({{ $drafts->count() }})</h2>
            <ul class="divide-y divide-slate-100 text-sm">
                @foreach ($drafts as $draft)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-2.5" wire:key="draft-{{ $draft->id }}">
                        <div>
                            <span class="font-medium">{{ $draft->label }}</span>
                            @if ($draft->id === $draftId)<span class="badge ml-1 bg-blue-50 text-blue-700 ring-1 ring-blue-200">Editing now</span>@endif
                            <p class="text-xs text-slate-500">Saved {{ $draft->updated_at->diffForHumans() }}{{ $draft->author ? ' by '.$draft->author->name : '' }}</p>
                        </div>
                        <div class="flex gap-2">
                            @if ($draft->id !== $draftId)
                                <a href="{{ route('employees.create', ['draft' => $draft->id]) }}" wire:navigate class="btn px-2.5 py-1 text-xs">Continue</a>
                            @endif
                            <button type="button" wire:click="deleteDraft({{ $draft->id }})" wire:confirm="Delete the draft for {{ $draft->label }}?" class="btn px-2.5 py-1 text-xs text-red-600">Delete</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <form wire:submit="save" class="card w-full">
        <h2 class="font-semibold">Required work details</h2>
        <p class="mb-4 text-sm text-slate-600">The profile deadline starts on the invitation date.</p>

        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label class="label">First name <span class="text-red-600">*</span></label>
                <input wire:model.live.blur="firstName" class="input" autocomplete="given-name">
                @error('firstName') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label">Last name <span class="text-red-600">*</span></label>
                <input wire:model.live.blur="lastName" class="input" autocomplete="family-name">
                @error('lastName') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label">Work email <span class="text-red-600">*</span></label>
                <input type="email" wire:model.live.blur="workEmail" class="input">
                @error('workEmail') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label">Work phone <span class="text-red-600">*</span></label>
                <input wire:model="workPhone" class="input">
                @error('workPhone') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="label">Department <span class="text-red-600">*</span></label>
                <select wire:model.live="departmentId" class="input">
                    <option value="">Select department</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}">{{ $department->name }}</option>
                    @endforeach
                </select>
                @error('departmentId') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label">Position <span class="text-red-600">*</span></label>
                <select wire:model="positionId" class="input" @disabled(! $departmentId)>
                    <option value="">{{ $departmentId ? 'Select position' : 'Select a department first' }}</option>
                    @foreach ($positions as $position)
                        <option value="{{ $position->id }}">{{ $position->name }}</option>
                    @endforeach
                </select>
                @error('positionId') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="label">Join date <span class="text-red-600">*</span></label>
                <input type="date" wire:model="joinDate" class="input">
                @error('joinDate') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label">Work country <span class="text-red-600">*</span></label>
                <select wire:model.live="workCountry" class="input">
                    <option value="">Select country</option>
                    @foreach ($countries as $country) <option>{{ $country }}</option> @endforeach
                </select>
                @error('workCountry') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="label">Office city <span class="text-red-600">*</span></label>
                @php $cityOptions = \App\Models\Employee::citiesFor($workCountry); @endphp
                @if ($cityOptions)
                    <select wire:model="officeCity" class="input" wire:key="city-{{ $workCountry }}">
                        <option value="">Select city</option>
                        @foreach ($cityOptions as $city) <option>{{ $city }}</option> @endforeach
                    </select>
                @else
                    <input wire:model="officeCity" class="input" @disabled($workCountry === '') placeholder="{{ $workCountry === '' ? 'Choose the work country first' : 'Type the city' }}">
                @endif
                @error('officeCity') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label">Employment type <span class="text-red-600">*</span></label>
                <select wire:model="employmentType" class="input">
                    @foreach ($types as $type) <option>{{ $type }}</option> @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">Leave policy follows the employment type on the requested leave date.</p>
                @error('employmentType') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="label">Reporting manager</label>
                <select wire:model="reportingManagerId" class="input">
                    <option value="">None</option>
                    @foreach ($managers as $manager)
                        <option value="{{ $manager->id }}">{{ $manager->display_name }} ({{ $manager->employee_code }})</option>
                    @endforeach
                </select>
                @error('reportingManagerId') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label">Office / site</label>
                <input wire:model="officeSite" class="input">
                @error('officeSite') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="label">Work arrangement <span class="text-red-600">*</span></label>
                <select wire:model="workArrangement" class="input">
                    @foreach ($arrangements as $arrangement) <option>{{ $arrangement }}</option> @endforeach
                </select>
                @error('workArrangement') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="label">Profile completion deadline <span class="text-red-600">*</span></label>
                <select wire:model.live="deadlineChoice" class="input">
                    <option value="policy">Use policy (5 calendar days)</option>
                    <option value="3">3 calendar days</option>
                    <option value="7">7 calendar days</option>
                    <option value="10">10 calendar days</option>
                    <option value="14">14 calendar days</option>
                    <option value="custom">Custom days</option>
                </select>
                @error('deadlineChoice') <p class="error">{{ $message }}</p> @enderror
            </div>
            @if ($deadlineChoice === 'custom')
                <div>
                    <label class="label">Custom days <span class="text-red-600">*</span></label>
                    <input type="number" min="1" max="60" wire:model="customDays" class="input">
                    @error('customDays') <p class="error">{{ $message }}</p> @enderror
                </div>
            @endif
        </div>

        <div class="mt-6 rounded-md border border-blue-200 bg-blue-50 p-3">
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="createLogin" class="mt-1">
                <span><strong>Create a login and email the details</strong><br><span class="text-slate-600">The employee gets their work email and a temporary password so they can sign in, complete their profile and accept documents.</span></span>
            </label>
        </div>

        <div class="mt-6">
            <h3 class="font-semibold">Documents for employee acknowledgment</h3>
            <div class="mt-2 grid gap-1 sm:grid-cols-2">
                @forelse ($templates as $template)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="documentIds" value="{{ $template->id }}"> {{ $template->title }} · v{{ $template->version }}</label>
                @empty
                    <p class="text-sm text-slate-500">No templates yet.
                        @can('documents.manage')<a href="{{ route('documents') }}" wire:navigate class="text-[var(--brand)] underline">Open HR document library</a>@endcan
                    </p>
                @endforelse
            </div>
            @error('documentIds.*') <p class="error">{{ $message }}</p> @enderror
        </div>

        <div class="mt-6 flex flex-wrap gap-2">
            <button type="submit" class="btn-primary">Add employee</button>
            <button type="button" wire:click="saveDraft" class="btn">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h11l3 3v13H5zM8 4v5h7V4M8 20v-6h8v6"/></svg>
                Save draft
            </button>
            <a href="{{ route('employees') }}" wire:navigate class="btn">Cancel</a>
        </div>
    </form>
</div>
