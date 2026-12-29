<div>
    <x-page-header :title="$editing ? 'Edit work details' : 'Add Employee'" :subtitle="$editing ? $editing->display_name.' · '.$editing->employee_code : null" :crumbs="$editing ? ['Onboarding & Profile', 'Employee directory', 'Edit work details'] : ['Onboarding & Profile', 'Add Employee']">
        <a href="{{ $editing ? route('employees.show', $editing) : route('employees') }}" wire:navigate class="text-sm text-[var(--brand)]">{{ $editing ? 'Back to profile' : 'Employee Directory' }}</a>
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
                                <a href="{{ route('employees.create', ['draft' => $draft->id]) }}" data-loading-toast="Loading draft…" wire:navigate class="btn px-2.5 py-1 text-xs">Continue</a>
                            @endif
                            <button type="button" wire:click="deleteDraft({{ $draft->id }})" wire:confirm="Delete the draft for {{ $draft->label }}?" class="btn px-2.5 py-1 text-xs text-red-600">Delete</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <form wire:submit="{{ $editing ? 'update' : 'save' }}" @unless ($editing) x-on:submit="$dispatch('employee-adding')" @endunless class="card relative w-full">
        {{-- While the employee is being created: lock the form and show what is happening, step by step.
             The steps advance on a timer (the server does them in one request), and the last one holds
             until the page moves on to the directory. --}}
        <div wire:loading.flex wire:target="save" class="fixed inset-0 z-[60] items-center justify-center bg-slate-900/30 p-4 backdrop-blur-[2px]" role="status" aria-live="polite">
            <div x-data="{ steps: ['Checking the details', 'Creating the employee record', 'Setting up their sign-in', 'Sending the invitation email', 'Sending reviewed documents'], at: 0, timer: null }"
                 x-on:employee-adding.window="at = 0; clearInterval(timer); timer = setInterval(() => { if (at < steps.length - 1) at++ }, 900)"
                 class="w-[min(24rem,90%)] rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-xl">
                <svg class="mx-auto h-10 w-10 animate-spin text-[var(--brand)]" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".15" stroke-width="3"/><path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                <p class="mt-4 font-semibold text-slate-900">Adding employee…</p>
                <ol class="mt-4 space-y-1.5 text-left text-sm">
                    <template x-for="(step, i) in steps" :key="i">
                        <li class="flex items-center gap-2" :class="i < at ? 'text-slate-500' : (i === at ? 'font-medium text-slate-900' : 'text-slate-300')">
                            <svg x-show="i < at" class="h-4 w-4 shrink-0 text-green-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                            <span x-show="i === at" class="h-4 w-4 shrink-0 rounded-full border-2 border-[var(--brand)] border-t-transparent animate-spin" aria-hidden="true"></span>
                            <span x-show="i > at" class="h-4 w-4 shrink-0 rounded-full border-2 border-slate-200" aria-hidden="true"></span>
                            <span x-text="step"></span>
                        </li>
                    </template>
                </ol>
                <div class="mt-5 h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="toast-indeterminate h-full w-1/3 rounded-full bg-[var(--brand)]"></div></div>
                <p class="mt-3 text-xs text-slate-500">Please keep this page open.</p>
            </div>
        </div>
        <h2 class="font-semibold">Required work details</h2>
        <p class="mb-4 text-sm text-slate-600">{{ $editing ? 'Changes apply straight away. A new work email also becomes their sign-in email.' : 'The profile deadline starts on the invitation date.' }}</p>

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
                <x-phone-input wire-model="workPhone" id="work-phone" :country="$workCountry" country-field="work-country" required />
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
                <select id="work-country" wire:model.live="workCountry" class="input">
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
                <select wire:model="reportingManagerId" class="input" @disabled(! $departmentId) aria-describedby="rm-hint">
                    <option value="">{{ $departmentId ? 'None' : 'Choose a department first' }}</option>
                    @foreach ($managers as $manager)
                        <option value="{{ $manager->id }}">{{ $manager->display_name }} ({{ $manager->employee_code }})</option>
                    @endforeach
                </select>
                <p id="rm-hint" class="mt-1 text-xs text-slate-500">Only people in the same department are listed.</p>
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

        @unless ($editing)
        <div class="mt-6 rounded-md border border-blue-200 bg-blue-50 p-3">
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model.live="createLogin" class="mt-1">
                <span><strong>Create a login and email the details</strong><br><span class="text-slate-600">The employee gets their work email and a temporary password so they can sign in, complete their profile and accept documents.</span></span>
            </label>
        </div>

        <div class="mt-6">
            <h3 class="font-semibold">Documents for employee acknowledgment</h3>
            <p class="mt-0.5 text-sm text-slate-500">Tick a document and review it — details, wording, due date — before adding the employee. Reviewed documents are sent when you press <strong>Add employee</strong>.</p>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                @forelse ($templates as $template)
                    @php($ticked = in_array((string) $template->id, array_map('strval', $documentIds), true))
                    @php($reviewed = $ticked && ($docReview[$template->id]['reviewed'] ?? false))
                    <div wire:key="doc-{{ $template->id }}" @class(['flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1.5 rounded-lg border px-3 py-2 text-sm transition', 'border-[var(--brand)] bg-blue-50/50' => $ticked, 'border-slate-200 hover:bg-slate-50' => ! $ticked])>
                        <label class="flex min-w-[12rem] flex-1 cursor-pointer items-center gap-2">
                            <input type="checkbox" wire:model.live="documentIds" value="{{ $template->id }}" class="h-4 w-4 shrink-0 rounded border-slate-300">
                            <span class="min-w-0 flex-1 truncate" title="{{ $template->title }}">{{ $template->title }}</span>
                            <span class="shrink-0 text-xs text-slate-400">v{{ $template->version }}</span>
                        </label>
                        @if ($ticked)
                            <span class="ml-auto flex shrink-0 items-center gap-2">
                            @if ($reviewed && ! $createLogin)
                                <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800" title="Sent when you invite the employee to the portal">Reviewed · on hold until invited</span>
                            @elseif ($reviewed && ($docReview[$template->id]['waits'] ?? false))
                                <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-sky-100 px-2 py-0.5 text-[11px] font-medium text-sky-800" title="Sent once the employee submits their profile">Reviewed · waits for profile</span>
                            @elseif ($reviewed)
                                <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-green-100 px-2 py-0.5 text-[11px] font-medium text-green-700">
                                    <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-7.5 7.5a1 1 0 01-1.4 0L3.3 9.7a1 1 0 111.4-1.4l3.8 3.8 6.8-6.8a1 1 0 011.4 0z" clip-rule="evenodd"/></svg>Reviewed
                                </span>
                            @else
                                <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800">Needs review</span>
                            @endif
                            <button type="button" wire:click="reviewDocument({{ $template->id }})" wire:loading.attr="disabled" wire:target="reviewDocument({{ $template->id }})"
                                    class="shrink-0 rounded-md border border-slate-300 bg-white px-2 py-0.5 text-xs font-medium text-slate-700 hover:border-[var(--brand)] hover:text-[var(--brand)]">{{ $reviewed ? 'Edit' : 'Review' }}</button>
                            </span>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No templates yet.
                        @can('templates.view')<a href="{{ route('documents') }}" wire:navigate class="text-[var(--brand)] underline">Open HR document library</a>@endcan
                    </p>
                @endforelse
            </div>
            @error('documentIds.*') <p class="error">{{ $message }}</p> @enderror
            @error('documentIds') <p class="error">{{ $message }}</p> @enderror
        </div>

        @endunless

        <div class="mt-6 flex flex-wrap gap-2">
            @if ($editing)
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="update">Save changes</button>
                <a href="{{ route('employees.show', $editing) }}" wire:navigate class="btn">Cancel</a>
            @else
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">
                <svg wire:loading wire:target="save" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                <span wire:loading.remove wire:target="save">Add employee</span>
                <span wire:loading wire:target="save">Adding employee…</span>
            </button>
            <button type="button" wire:click="saveDraft" class="btn">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h11l3 3v13H5zM8 4v5h7V4M8 20v-6h8v6"/></svg>
                Save draft
            </button>
            <a href="{{ route('employees') }}" wire:navigate class="btn">Cancel</a>
            @endif
        </div>
    </form>

    {{-- Review a ticked document before the employee is added --}}
    @if ($reviewing)
        <x-modal :title="'Review: '.$reviewing->title" :subtitle="$createLogin ? 'Sent to '.$reviewName.' when you add the employee. Nothing is sent before that.' : 'Kept on hold until you invite '.$reviewName.' to the portal.'" close="closeReview" size="max-w-6xl" scroll>
            <div class="grid lg:h-full lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
                <div class="space-y-4 border-b border-slate-200 p-4 sm:p-5 lg:max-h-[calc(100dvh-12rem)] lg:overflow-y-auto lg:border-b-0 lg:border-r">
                    @unless ($createLogin)
                        <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                            <p class="font-semibold">No login will be created</p>
                            <p class="mt-1 text-xs">{{ $reviewName }} can't open documents without one, so this is kept on hold. It is sent when you use <strong>Invite to portal</strong> on their profile — or tick “Create a login” to send it now.</p>
                        </div>
                    @endunless
                    @if ($reviewWaiting)
                        <div class="rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900">
                            <p class="flex items-center gap-1.5 font-semibold">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                Filled in by {{ $reviewName }}
                            </p>
                            <p class="mt-1 text-xs text-sky-800">You don't need these. The document waits until the employee submits their profile, then it is sent with their details filled in. If anything is still empty then, it comes back to you as a draft.</p>
                            <ul class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($reviewWaiting as $key)
                                    <li class="rounded-full bg-white px-2 py-0.5 text-xs text-sky-800 ring-1 ring-sky-200">{{ $reviewLabels[$key] ?? $key }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if (! $reviewWaiting && $createLogin)
                        <p class="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600 ring-1 ring-slate-200">Nothing in this document is filled in by {{ $reviewName }}, so it is sent as soon as you add the employee.</p>
                    @endif
                    @if (array_diff(array_keys($reviewValues), $reviewWaiting))
                        <div>
                            <p class="mb-2 text-sm font-semibold text-slate-800">Document details</p>
                            <div class="space-y-3">
                                @foreach (array_diff_key($reviewValues, array_flip($reviewWaiting)) as $key => $value)
                                    <div wire:key="rv-{{ $key }}">
                                        <label for="rv-{{ $key }}" class="mb-1 flex items-center justify-between gap-2 text-sm font-medium text-slate-700">
                                            <span>{{ $reviewLabels[$key] ?? $key }} <span class="text-red-600" aria-hidden="true">*</span></span>
                                            @if (in_array($key, $reviewAuto, true) && in_array($key, $reviewRecord, true))
                                                <span class="rounded-full bg-green-50 px-2 py-0.5 text-[11px] font-medium text-green-700">From the form</span>
                                            @elseif (in_array($key, $reviewAuto, true))
                                                <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-medium text-blue-700">Default value</span>
                                            @else
                                                <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800">You enter</span>
                                            @endif
                                        </label>
                                        <input id="rv-{{ $key }}" type="text" wire:model.live.debounce.400ms="reviewValues.{{ $key }}" class="input">
                                        @error('reviewValues.'.$key)<p class="error">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-1">
                        <div>
                            <label for="rv-due" class="label">Due date <span class="text-red-600" aria-hidden="true">*</span></label>
                            <input id="rv-due" type="date" wire:model="reviewDue" min="{{ now()->toDateString() }}" class="input">
                            @error('reviewDue')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <label class="flex items-start gap-2 self-end rounded-lg border border-slate-200 px-3 py-2 text-sm">
                            <input type="checkbox" wire:model.live="reviewSignature" class="mt-0.5 h-4 w-4 rounded border-slate-300">
                            <span>Signature required<span class="block text-xs text-slate-500">Off: the employee only acknowledges it.</span></span>
                        </label>
                    </div>

                    @if ($reviewing->source === 'text')
                        @if ($reviewWording === null)
                            <button type="button" wire:click="customizeReviewWording" class="text-sm font-medium text-brand hover:underline">Edit the wording for this employee only</button>
                        @else
                            <div wire:key="rw-{{ $reviewing->id }}" x-data="templateEditor({ html: $wire.$entangle('reviewWording'), labels: {}, title: '', company: '' })"
                                 x-on:input.debounce.700ms="$wire.$commit()">
                                <div class="mb-1 flex items-center justify-between">
                                    <p class="text-sm font-medium text-slate-700">Wording <span class="font-normal text-slate-500">(this employee only)</span></p>
                                    <button type="button" wire:click="resetReviewWording" class="text-xs text-brand hover:underline">Reset to template</button>
                                </div>
                                <div class="overflow-hidden rounded-lg border border-slate-300 focus-within:border-[var(--brand)] focus-within:ring-2 focus-within:ring-[var(--brand)]/20">
                                    <x-editor-toolbar />
                                    <div wire:ignore>
                                        <div x-ref="editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Document wording"
                                             x-on:input="sync()" x-on:blur="sync(); $wire.$commit()" x-on:keyup="remember()" x-on:mouseup="remember()"
                                             class="doc-body editor-area max-h-72 min-h-40 overflow-y-auto bg-white px-3 py-2 text-sm leading-relaxed outline-none"></div>
                                    </div>
                                </div>
                                @error('reviewWording')<p class="error">{{ $message }}</p>@enderror
                                <p class="mt-1 text-xs text-slate-500">The library template is not changed.</p>
                            </div>
                        @endif
                    @endif
                </div>

                <div class="bg-slate-100 p-3 sm:p-5 lg:max-h-[calc(100dvh-12rem)] lg:overflow-y-auto">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500 lg:hidden">Preview</p>
                    @if ($reviewing->source === 'text')
                        <div class="doc-page min-h-0 px-6 py-6 sm:px-10 sm:py-8">
                            <x-doc.head :company="auth()->user()->company" :title="$reviewing->title" />
                            <div class="doc-body">{{ $reviewPreview }}</div>
                            @if ($reviewSignature)
                                <div class="mt-8 text-sm">
                                    <div class="mb-1 w-56 max-w-full border-b border-slate-500"></div>
                                    <p>[Signature Line]</p>
                                    <p>{{ $reviewName }}</p>
                                    <p>Date: ________________</p>
                                </div>
                            @endif
                            <x-doc.foot :footer="$reviewFooter" />
                        </div>
                    @else
                        <p class="rounded-md border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-600">{{ $reviewing->file_name }} is sent exactly as uploaded.</p>
                    @endif
                </div>
            </div>
            <x-slot:footer>
            <div class="flex flex-wrap items-center justify-end gap-2 px-4 py-3 sm:px-5">
                <p class="mr-auto hidden text-xs text-slate-500 sm:block"><mark class="rounded bg-amber-200 px-0.5">[Highlighted]</mark> details are still empty.</p>
                <button type="button" wire:click="closeReview" class="btn">Cancel</button>
                <button type="button" wire:click="confirmReview" wire:loading.attr="disabled" wire:target="confirmReview" class="btn-primary">Mark as reviewed</button>
            </div>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
