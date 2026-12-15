<div x-data="{ zoom: 100 }">
    <x-page-header title="Assign Document Template" subtitle="Assign agreements, policies, or contracts to employees, capture variable data, and set up signing workflows."
                   :crumbs="['Employee Onboarding & Profile', 'HR Document Library', 'Assign Document']">
        <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" class="btn">Save Draft</button>
        <a href="{{ route('documents') }}" wire:navigate class="btn">Cancel</a>
        <button type="button" wire:click="send" wire:loading.attr="disabled" class="btn-primary">Assign &amp; Send Document</button>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-2">
        <div>
            <h2 class="mb-3 text-lg font-semibold">Step-by-Step Assignment Form</h2>
            <section class="card space-y-6">
                {{-- 1. Template --}}
                <div>
                    <h3 class="mb-2 font-semibold">1. Select Document Template</h3>
                    <select wire:model.live="templateId" class="input" aria-label="Document template">
                        <option value="">Choose a published template…</option>
                        @foreach ($templates as $t)
                            <option value="{{ $t->id }}">{{ $t->title }} (v{{ $t->version }})</option>
                        @endforeach
                    </select>
                    @error('templateId')<p class="error">{{ $message }}</p>@enderror
                    @if ($template)
                        <p class="mt-2 inline-block rounded-md bg-blue-50 px-2 py-1 text-xs text-blue-700 ring-1 ring-blue-100">
                            {{ $template->category }} · v{{ $template->version }} · {{ $template->source === 'text' ? 'Text Template' : 'File Upload' }} · Last Modified {{ $template->updated_at->format('j M Y') }}{{ $template->updater ? ' by '.$template->updater->name : '' }}
                        </p>
                    @elseif ($templates->isEmpty())
                        <p class="mt-2 text-sm text-slate-500">No published templates yet. <a href="{{ route('documents.create') }}" wire:navigate class="text-brand underline">Create one</a>.</p>
                    @endif
                </div>

                {{-- 2. Assignees --}}
                <div>
                    <h3 class="mb-2 font-semibold">2. Select Assignee</h3>
                    <div class="space-y-2">
                        @foreach ($selected as $i => $e)
                            <div wire:key="sel-{{ $e->id }}" @class(['flex items-center gap-3 rounded-lg border p-3', 'border-brand/40 bg-blue-50/40' => $e->id === $previewEmployeeId, 'border-slate-200' => $e->id !== $previewEmployeeId])>
                                <x-avatar :employee="$e" size="h-10 w-10" />
                                <div class="min-w-0 flex-1">
                                    <p class="flex flex-wrap items-center gap-2 font-semibold text-slate-900">
                                        {{ $e->display_name }}
                                        @if ($i === 0)<span class="pill bg-blue-50 text-blue-700 ring-blue-200">Primary Signer</span>@endif
                                    </p>
                                    <p class="truncate text-xs text-slate-500">{{ collect([$e->position?->name, $e->department?->name])->filter()->implode(' - ') }}</p>
                                    <p class="truncate text-xs text-slate-500">{{ $e->work_email }}</p>
                                </div>
                                @if (count($selected) > 1 && $e->id !== $previewEmployeeId)
                                    <button type="button" wire:click="$set('previewEmployeeId', {{ $e->id }})" class="text-xs text-brand hover:underline">Preview</button>
                                @endif
                                <button type="button" wire:click="removeEmployee({{ $e->id }})" class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Remove {{ $e->display_name }}">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        @endforeach
                    </div>
                    <div class="relative mt-2" x-data="{ open: false }" x-on:click.outside="open = false">
                        <input type="search" wire:model.live.debounce.250ms="employeeSearch" x-on:focus="open = true" x-on:input="open = true"
                               wire:keydown.enter.prevent="addFirstMatch" data-no-keynav
                               class="input" placeholder="{{ count($selected) ? 'Add another employee…' : 'Search employee by name, ID or email…' }}" aria-label="Search employees">
                        @if ($matches->isNotEmpty())
                            <div x-show="open" class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
                                @foreach ($matches as $m)
                                    <button type="button" wire:key="m-{{ $m->id }}" wire:click="addEmployee({{ $m->id }})" class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-slate-50 focus:bg-slate-50 focus:outline-none">
                                        <x-avatar :employee="$m" size="h-8 w-8" />
                                        <span class="min-w-0"><span class="block truncate text-sm font-medium">{{ $m->display_name }} <span class="font-normal text-slate-500">({{ $m->employee_code }})</span></span>
                                        <span class="block truncate text-xs text-slate-500">{{ collect([$m->position?->name, $m->department?->name])->filter()->implode(' - ') }}</span></span>
                                    </button>
                                @endforeach
                            </div>
                        @elseif (trim($employeeSearch) !== '')
                            <p class="mt-1 text-xs text-slate-500">No matching employees.</p>
                        @endif
                    </div>
                    @error('employeeIds')<p class="error">{{ $message }}</p>@enderror
                    @if (count($selected) > 1)
                        <p class="mt-1 text-xs text-slate-500">Each person's own details are filled in automatically. Values you type below are used for everyone selected.</p>
                    @endif
                </div>

                {{-- 3. Variables --}}
                <div>
                    <h3 class="font-semibold">3. Template Variables &amp; Data Capture</h3>
                    <p class="mb-3 text-sm text-slate-500">Review variables from the template. Auto-filled from the employee profile, or enter missing values.</p>
                    @if (! $template)
                        <p class="rounded-md border border-dashed border-slate-300 p-4 text-sm text-slate-500">Select a template to see its variables.</p>
                    @elseif ($template->source === 'file')
                        <p class="rounded-md border border-dashed border-slate-300 p-4 text-sm text-slate-500">This template is an uploaded file and is sent exactly as it is, with no variables.</p>
                    @endif

                    @if ($template?->source === 'text')
                        @if ($wording === null)
                            <button type="button" wire:click="customizeWording" class="mb-3 text-sm font-medium text-brand hover:underline">Edit the wording for this assignment only</button>
                        @else
                            <div class="mb-4" wire:key="wording-{{ $templateId }}"
                                 x-data="templateEditor({ html: $wire.$entangle('wording'), labels: {}, title: '', company: '' })"
                                 x-on:input.debounce.700ms="$wire.$commit()">
                                <div class="mb-1 flex items-center justify-between">
                                    <p class="text-sm font-medium text-slate-700">Document wording <span class="font-normal text-slate-500">(this assignment only)</span></p>
                                    <button type="button" wire:click="resetWording" class="text-xs text-brand hover:underline">Reset to template</button>
                                </div>
                                <div class="overflow-hidden rounded-lg border border-slate-300 focus-within:border-[var(--brand)] focus-within:ring-2 focus-within:ring-[var(--brand)]/20">
                                    <x-editor-toolbar />
                                    <div wire:ignore>
                                        <div x-ref="editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Document wording"
                                             x-on:input="sync()" x-on:blur="sync(); $wire.$commit()" x-on:keyup="remember()" x-on:mouseup="remember()"
                                             class="doc-body editor-area max-h-80 min-h-40 overflow-y-auto bg-white px-4 py-3 text-sm leading-relaxed outline-none"></div>
                                    </div>
                                </div>
                                @error('wording')<p class="error">{{ $message }}</p>@enderror
                                <p class="mt-1 text-xs text-slate-500">The library template is not changed. Type a tag such as <code>&#123;&#123;bonus&#125;&#125;</code> to add a field below.</p>
                            </div>
                        @endif
                    @endif

                    @if (! $template || $template->source === 'file')
                    @elseif (! $values)
                        <p class="rounded-md border border-dashed border-slate-300 p-4 text-sm text-slate-500">This template has no variables.</p>
                    @else
                        <div class="grid gap-4 sm:grid-cols-2">
                            @foreach ($values as $key => $value)
                                @php
                                    $isDate = \App\Services\DocumentService::isDate($key);
                                    $filled = trim((string) $value) !== '';
                                    // Auto-filled = still the employee's own data; Entered = HR typed or changed it; Missing = empty.
                                    $state = ! $filled ? 'missing' : (in_array($key, $autoFilled, true) && trim((string) $value) === trim((string) ($defaults[$key] ?? '')) ? 'auto' : 'entered');
                                @endphp
                                <div wire:key="var-{{ $key }}">
                                    <div class="mb-1 flex items-center justify-between gap-2">
                                        <label for="var-{{ $key }}" class="font-mono text-xs font-medium text-slate-700">&#123;&#123;{{ $key }}&#125;&#125;<span class="text-red-600"> *</span></label>
                                        @if ($state === 'auto')
                                            <span class="pill bg-green-50 text-green-700 ring-green-200">Auto-filled</span>
                                        @elseif ($state === 'entered')
                                            <span class="pill bg-blue-50 text-blue-700 ring-blue-200">Entered</span>
                                        @else
                                            <span class="pill bg-amber-50 text-amber-700 ring-amber-200">Missing - Input Required</span>
                                        @endif
                                    </div>
                                    <input id="var-{{ $key }}" type="{{ $isDate ? 'date' : 'text' }}" wire:model.live.debounce.300ms="values.{{ $key }}"
                                           @class(['input', 'bg-slate-50' => $state === 'auto', 'border-amber-400' => $state === 'missing'])
                                           placeholder="{{ $labels[$key] ?? $key }}">
                                    @error('values.'.$key)<p class="error">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- 4. Workflow --}}
                <div>
                    <h3 class="mb-2 font-semibold">4. Signing Workflow &amp; Due Date</h3>
                    <label class="mb-3 flex items-center gap-2 text-sm"><input type="checkbox" wire:model="requireSignature"> Require Digital E-Signature via HRMS</label>
                    <div class="flex flex-wrap items-end gap-4">
                        <div>
                            <label class="label" for="due-date">Due Date / Deadline *</label>
                            <input id="due-date" type="date" wire:model.live="dueDate" min="{{ now()->format('Y-m-d') }}" class="input w-48">
                            @error('dueDate')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <label class="mb-2 flex items-center gap-2 text-sm"><input type="checkbox" wire:model="remind" @disabled($dueDate === '')> Send reminder 3 days before deadline</label>
                    </div>
                </div>
            </section>
        </div>

        {{-- Live preview --}}
        <div>
            <h2 class="mb-3 text-lg font-semibold">Live Customized Document Preview</h2>
            <section class="card overflow-hidden p-0">
                <div class="border-b border-slate-200 px-4 py-2 text-sm font-medium text-slate-700">Live Preview - Microsoft Word Format (.docx)</div>
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-2 text-sm">
                    <label class="text-slate-500" for="as-zoom">Zoom</label>
                    <select id="as-zoom" x-model.number="zoom" class="input w-auto py-1" data-no-keynav>
                        <option value="75">75%</option><option value="100">100%</option><option value="125">125%</option>
                    </select>
                    <button type="button" x-on:click="printElement($refs.page, @js($template?->title ?? 'Document'))" class="btn px-2 py-1" title="Print" aria-label="Print preview" @disabled(! $template)>
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2M6 14h12v7H6z"/></svg>
                    </button>
                    <button type="button" wire:click="downloadDocx" class="btn px-2 py-1" @disabled(! $template)>
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v11m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                        {{ $template?->source === 'file' ? 'Download file' : 'Download DOCX' }}
                    </button>
                    <span class="ml-auto text-slate-500">Page 1 of 1</span>
                </div>
                <div class="max-h-[52rem] overflow-auto bg-slate-100 p-6">
                    @if (! $template)
                        <p class="rounded-md border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">Select a template to preview the document.</p>
                    @elseif ($template->source === 'file')
                        @if (str_ends_with(strtolower((string) $template->file_name), '.pdf'))
                            <iframe src="{{ route('documents.template-file', $template) }}" class="h-[40rem] w-full rounded-md border border-slate-300 bg-white" title="Document preview"></iframe>
                        @else
                            <p class="rounded-md border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">{{ $template->file_name }} — a preview isn't available for DOCX files.</p>
                        @endif
                    @else
                        <div :style="`zoom: ${zoom / 100}`">
                            <div class="doc-page" x-ref="page">
                                <p class="doc-head flex items-center gap-2">
                                    <span class="flex h-6 w-6 items-center justify-center rounded bg-brand text-[10px] font-bold text-white">{{ strtoupper(substr(auth()->user()->company?->name ?? 'HR', 0, 2)) }}</span>
                                    {{ strtoupper(auth()->user()->company?->name ?? '') }} &nbsp;|&nbsp; {{ strtoupper($template->title) }}
                                </p>
                                <div class="doc-body">{{ $previewHtml }}</div>
                                @if ($requireSignature)
                                    <div class="mt-10 text-sm">
                                        <div class="mb-1 w-56 border-b border-slate-500"></div>
                                        <p>[Signature Line]</p>
                                        <p>{{ $previewEmployee?->display_name ?? 'Employee name' }}</p>
                                        <p>Date: ________________</p>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
                @if ($template?->source === 'text')
                    <p class="px-4 py-2 text-xs text-slate-500">
                        @if ($previewEmployee)Previewing for <strong>{{ $previewEmployee->display_name }}</strong>. @endif
                        <mark class="rounded bg-amber-200 px-0.5">[Highlighted]</mark> variables are still empty.
                    </p>
                @endif
            </section>
        </div>
    </div>
</div>
