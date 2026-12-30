<div x-data="templateEditor({ html: $wire.$entangle('content'), labels: @js($labels), title: $wire.$entangle('title'), company: @js(auth()->user()->company?->name ?? 'Company') })">
    <x-page-header :title="$templateId ? 'Edit Template' : 'Create New Template'" subtitle="Draft a document template, insert dynamic variables, and check it in the live Word preview."
                   :crumbs="['Employee Onboarding & Profile', 'HR Document Library', $templateId ? 'Edit Template' : 'Create Template']">
        <button type="button" x-on:click="$dispatch('open-merge')" class="btn">Merge Word Template</button>
    </x-page-header>

    @if ($template)
        <p class="mb-4 text-sm text-slate-500">
            Currently <strong>{{ $template->statusLabel() }}</strong>. Last modified {{ $template->updated_at->format('j M Y, H:i') }}{{ $template->updater ? ' by '.$template->updater->name : '' }}.
            Changes only affect documents assigned from now on.
        </p>
    @endif

    {{-- Layout: the document details sit in one compact row; below, the editor and the live preview are side by side.
         While writing, the variables and the formatting bar stay pinned above the text and the preview stays in view,
         so nothing has to be scrolled back to. The preview can be hidden for a full-width editor. --}}
    <section class="card mb-6">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,0.6fr)_minmax(0,1.2fr)]">
            <div class="sm:col-span-2 lg:col-span-1">
                <label class="label" for="tpl-title">Document Title <span class="text-red-600" aria-hidden="true">*</span></label>
                <input id="tpl-title" wire:model.live.debounce.400ms="title" class="input" placeholder="e.g. Employment Offer Letter - Senior Executive">
                @error('title')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="tpl-category">Category / Type <span class="text-red-600" aria-hidden="true">*</span></label>
                <select id="tpl-category" wire:model.live="category" class="input">
                    <option value="">Select…</option>
                    @foreach ($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                </select>
                @error('category')<p class="error">{{ $message }}</p>@enderror
                @can('document_types.view')<a href="{{ route('document-types') }}" wire:navigate class="mt-1 inline-block text-xs text-brand hover:underline">Manage categories</a>@endcan
            </div>
            <div>
                <label class="label" for="tpl-version">Version <span class="text-red-600" aria-hidden="true">*</span></label>
                <input id="tpl-version" wire:model="version" class="input" placeholder="1.0">
                @error('version')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="tpl-source">Document Source <span class="text-red-600" aria-hidden="true">*</span></label>
                <select id="tpl-source" wire:model.live="source" class="input">
                    <option value="text">Text Template / Rich Editor</option>
                    <option value="file">PDF / DOCX Upload</option>
                </select>
            </div>
        </div>
    </section>

    <div class="grid gap-6" :class="showPreview && 'xl:grid-cols-2'">
        {{-- Builder --}}
        <div class="min-w-0 space-y-6">
            <div>
                <h2 class="mb-3 text-lg font-semibold">Template Builder &amp; Content</h2>
                <section class="card">
                    <div x-show="$wire.source === 'text'">
                        {{-- Pinned while the page scrolls (large screens): variables + formatting bar. --}}
                        <div class="z-10 bg-white lg:sticky lg:top-[4.25rem] lg:-mx-2 lg:px-2 lg:pt-2">
                            {{-- Variables: suggestions for this kind of document, the custom ones used in this template, and a
                                 search over everything saved before (employee fields + the company's custom variables),
                                 where a new custom variable can also be created. --}}
                            <div class="mb-3 rounded-lg border border-slate-200 bg-slate-50 p-3"
                                 x-data="variablePicker({ catalog: @js($catalog), autoKeys: @js($autoKeys), aliases: @js($aliases) })" x-on:keydown.escape="close()">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-sm font-medium text-slate-700">Insert Variables (click to insert):</p>
                                    <div class="relative w-full sm:w-96" x-on:click.outside="close()" x-on:scroll.window.throttle.100ms="if (open) { const r = $refs.search.getBoundingClientRect(); if (r.bottom < 64 || r.top > window.innerHeight) close() }">
                                        <svg class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                                        <input type="search" x-ref="search" x-model="query" x-on:focus="open = true" x-on:input="open = true; active = 0; creating = false"
                                               x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" x-on:keydown.enter.prevent="choose()" x-on:keydown.escape.prevent.stop="close()"
                                               placeholder="Search saved variables or create one…" aria-label="Search variables" role="combobox" :aria-expanded="open"
                                               class="input h-9 bg-white py-1 pl-8 text-sm" data-no-keynav>

                                        <div x-show="open" x-cloak x-transition.opacity.duration.100ms
                                             class="absolute inset-x-0 z-20 mt-1 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
                                            {{-- Results --}}
                                            <div x-show="!creating" class="max-h-[min(20rem,55vh)] overflow-y-auto overscroll-contain py-1" role="listbox">
                                                <template x-for="(group, g) in groups()" :key="group.name">
                                                    <div>
                                                        <p class="sticky top-0 bg-white/95 px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-slate-400" x-text="group.name"></p>
                                                        <template x-for="item in group.items" :key="item.key">
                                                            <button type="button" x-on:mousedown.prevent x-on:click="pick(item.key)" x-on:mouseenter="active = item.index"
                                                                    :class="active === item.index ? 'bg-blue-50' : ''" class="flex w-full items-start gap-3 px-3 py-2 text-left" role="option" :aria-selected="active === item.index">
                                                                <span class="min-w-0 flex-1">
                                                                    <span class="flex flex-wrap items-baseline gap-x-2">
                                                                        <span class="text-sm font-medium text-slate-800" x-text="item.label"></span>
                                                                        <code class="max-w-full truncate text-[11px] text-slate-400" x-text="'{' + '{' + item.key + '}' + '}'"></code>
                                                                    </span>
                                                                    <span class="block truncate text-xs text-slate-500" x-text="item.from"></span>
                                                                </span>
                                                                <span x-show="item.uses" class="shrink-0 rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-500" x-text="'used in ' + item.uses"></span>
                                                            </button>
                                                        </template>
                                                    </div>
                                                </template>
                                                <p x-show="!total() && !query.trim()" class="px-3 py-3 text-sm text-slate-500">Type to search.</p>
                                                <p x-show="!total() && query.trim() && !existingKey()" class="px-3 pt-3 text-sm text-slate-500">No saved variable matches “<span x-text="query.trim()"></span>”.</p>
                                                <button type="button" x-show="canCreate()" x-on:mousedown.prevent x-on:click="startCreate()"
                                                        :class="active === total() ? 'bg-blue-50' : ''" class="mt-1 flex w-full items-center gap-2 border-t border-slate-100 px-3 py-2.5 text-left text-sm font-medium text-[var(--brand)]">
                                                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-[var(--brand)] text-xs text-white">+</span>
                                                    <span>Create “<span x-text="query.trim()"></span>” as a new variable</span>
                                                </button>
                                                {{-- The name is already an existing field (e.g. "joining date" is the employee's join date). --}}
                                                <button type="button" x-show="existingKey()" x-on:mousedown.prevent x-on:click="pick(existingKey())"
                                                        class="mt-1 flex w-full items-start gap-2 border-t border-slate-100 px-3 py-2.5 text-left text-sm">
                                                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-xs text-white">✓</span>
                                                    <span>“<span x-text="query.trim()"></span>” already exists. <span class="font-medium text-[var(--brand)]">Insert <code x-text="'{' + '{' + existingKey() + '}' + '}'"></code></span></span>
                                                </button>
                                            </div>

                                            {{-- New custom variable --}}
                                            <form x-show="creating" x-on:submit.prevent="create()" class="space-y-3 p-4" data-no-keynav>
                                                <div class="flex items-center justify-between">
                                                    <p class="text-sm font-semibold text-slate-900">New custom variable</p>
                                                    <code class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-600" x-text="'{' + '{' + slug(draft.label) + '}' + '}'"></code>
                                                </div>
                                                <div>
                                                    <label class="label" for="nv-label">Name <span class="text-red-600" aria-hidden="true">*</span></label>
                                                    <input id="nv-label" x-ref="newLabel" x-model="draft.label" class="input h-9 py-1 text-sm" maxlength="60">
                                                </div>
                                                <fieldset>
                                                    <legend class="label">Value comes from</legend>
                                                    <div class="grid grid-cols-2 gap-1 rounded-lg bg-slate-100 p-1 text-xs font-medium">
                                                        <button type="button" x-on:click="draft.source = 'input'" :class="draft.source === 'input' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'" class="rounded-md px-2 py-1.5">HR enters it</button>
                                                        <button type="button" x-on:click="draft.source = 'profile'" :class="draft.source === 'profile' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'" class="rounded-md px-2 py-1.5">Employee field</button>
                                                    </div>
                                                </fieldset>
                                                <div x-show="draft.source === 'profile'">
                                                    <label class="label" for="nv-field">Employee field <span class="text-red-600" aria-hidden="true">*</span></label>
                                                    <select id="nv-field" x-model="draft.field" class="input h-9 py-1 text-sm">
                                                        <option value="">Choose a field…</option>
                                                        @foreach ($fieldChoices as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                                                    </select>
                                                </div>
                                                <div x-show="draft.source === 'input'">
                                                    <label class="label" for="nv-default">Default value <span class="font-normal text-slate-400">(optional)</span></label>
                                                    <input id="nv-default" x-model="draft.default" class="input h-9 py-1 text-sm" placeholder="Pre-filled when assigning; HR can change it">
                                                </div>
                                                <p x-show="error" class="error" x-text="error"></p>
                                                <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                                                    <button type="button" x-on:click="creating = false" class="btn px-3 py-1.5 text-xs">Back</button>
                                                    <button type="submit" class="btn-primary px-3 py-1.5 text-xs" :disabled="saving">
                                                        <span x-text="saving ? 'Saving…' : 'Create & insert'"></span>
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>

                                <p class="mb-1.5 mt-3 text-xs font-medium text-slate-500">Suggested for {{ $category !== '' ? $category : 'this document' }}</p>
                                <div class="flex max-h-24 flex-wrap gap-1.5 overflow-y-auto">
                                    @foreach ($variables as $key)
                                        <button type="button" class="chip" x-on:mousedown.prevent x-on:click="insertVar(@js($key))" title="{{ $labels[$key] ?? $key }}">&#123;&#123;{{ $key }}&#125;&#125;</button>
                                    @endforeach
                                </div>

                                <template x-if="customKeys().length">
                                    <div>
                                        <p class="mb-1.5 mt-3 text-xs font-medium text-slate-500">Custom in this template</p>
                                        <div class="flex max-h-16 flex-wrap gap-1.5 overflow-y-auto">
                                            <template x-for="key in customKeys()" :key="key">
                                                <button type="button" class="chip border-dashed border-violet-300 bg-violet-50 text-violet-800 hover:bg-violet-100" x-on:mousedown.prevent x-on:click="insertVar(key)" :title="labelFor(key)" x-text="'{' + '{' + key + '}' + '}'"></button>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                                <p class="mt-3 text-xs text-slate-500">Employee details fill in automatically. Custom variables are typed in by HR when the document is assigned, unless they read an employee field.</p>
                            </div>

                            <div class="overflow-hidden rounded-t-lg border border-b-0 border-slate-300">
                                <x-editor-toolbar />
                            </div>
                        </div>

                        <div wire:ignore class="rounded-b-lg border border-t-0 border-slate-300 focus-within:border-[var(--brand)] focus-within:ring-2 focus-within:ring-[var(--brand)]/20">
                            <div x-ref="editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Document text"
                                 data-placeholder="Start writing the document. Use the variables above for details that change per employee."
                                 x-on:input="sync()" x-on:blur="sync()" x-on:keyup="remember()" x-on:mouseup="remember()"
                                 class="doc-body editor-area max-h-[32rem] min-h-80 overflow-y-auto rounded-b-lg bg-white px-4 py-3 text-sm leading-relaxed outline-none lg:max-h-none lg:min-h-[28rem] lg:overflow-visible"></div>
                        </div>
                        @error('content')<p class="error">{{ $message }}</p>@enderror
                    </div>

                    <div x-show="$wire.source === 'file'" x-cloak>
                        <label class="label">Document file (PDF / DOCX, max 10 MB) <span class="text-red-600" aria-hidden="true">*</span></label>
                        @if ($template?->file_name && $source === 'file')
                            <p class="mb-2 text-sm text-slate-600">Current file: <a href="{{ route('documents.template-file', $template) }}" target="_blank" class="text-brand underline">{{ $template->file_name }}</a>. Upload a new one to replace it.</p>
                        @endif
                        <x-file-upload wire-model="file" :selected="$file" accept=".pdf,.docx" hint="Sent to employees exactly as uploaded" />
                    </div>
                </section>
            </div>

            <section class="card space-y-4">
                {{-- Page footer: HR decides what goes left, centre and right. Header branding comes from Company setup. --}}
                <div x-show="$wire.source === 'text'" class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                    <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <p class="text-sm font-semibold text-slate-800">Page footer</p>
                            <p class="text-xs text-slate-500">Printed at the bottom of every page. The header's logo, company name and colour come from
                                @can('company.update')<a href="{{ route('company') }}" wire:navigate class="text-brand hover:underline">Company setup</a>@else Company setup @endcan.</p>
                        </div>
                        <button type="button" wire:click="resetFooter" class="text-xs font-medium text-slate-500 hover:text-brand">Reset to default</button>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        @foreach (['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'] as $slot => $name)
                            <div>
                                <label for="footer-{{ $slot }}" class="mb-1 flex items-center gap-1.5 text-xs font-medium text-slate-600">
                                    <span class="flex h-4 w-6 items-end gap-px rounded-sm border border-slate-300 bg-white p-px" aria-hidden="true">
                                        <span class="h-1 w-1/3 rounded-[1px] {{ $slot === 'left' ? 'bg-[var(--brand)]' : 'bg-slate-200' }}"></span>
                                        <span class="h-1 w-1/3 rounded-[1px] {{ $slot === 'center' ? 'bg-[var(--brand)]' : 'bg-slate-200' }}"></span>
                                        <span class="h-1 w-1/3 rounded-[1px] {{ $slot === 'right' ? 'bg-[var(--brand)]' : 'bg-slate-200' }}"></span>
                                    </span>
                                    {{ $name }}
                                </label>
                                <input id="footer-{{ $slot }}" type="text" wire:model="footer.{{ $slot }}" x-on:focus="footerSlot = '{{ $slot }}'" x-ref="footer_{{ $slot }}"
                                       maxlength="200" placeholder="Empty" class="input py-1.5 text-sm" :class="footerSlot === '{{ $slot }}' && 'border-[var(--brand)]'">
                                @error('footer.'.$slot)<p class="error">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-1.5">
                        <span class="mr-1 text-xs text-slate-500">Add to <span class="font-medium text-slate-700" x-text="{ left: 'left', center: 'centre', right: 'right' }[footerSlot]"></span>:</span>
                        @foreach ($footerTokens as $token => $chip)
                            <button type="button" class="rounded-full border border-slate-300 bg-white px-2.5 py-0.5 text-xs text-slate-700 hover:border-[var(--brand)] hover:text-[var(--brand)]"
                                    x-on:click="addToFooter(@js($token))">{{ $chip }}</button>
                        @endforeach
                    </div>
                </div>

                <div>
                    <label class="label">Upload Supplemental Files (PDF / DOCX max 10MB)</label>
                    @if ($template?->attachment_name && ! $removeAttachment)
                        <p class="mb-2 flex items-center gap-2 text-sm text-slate-600">
                            Attached: <button type="button" wire:click="downloadAttachment" class="text-brand underline">{{ $template->attachment_name }}</button>
                            <button type="button" wire:click="$set('removeAttachment', true)" class="text-xs text-slate-500 hover:text-red-600">Remove</button>
                        </p>
                    @endif
                    <x-file-upload wire-model="attachment" :selected="$attachment" accept=".pdf,.docx" hint="Emailed together with the document" />
                </div>
            </section>
        </div>

        {{-- Live preview: stays in view beside the editor on large screens. --}}
        <div x-show="showPreview" class="min-w-0 xl:sticky xl:top-[4.25rem] xl:self-start">
            <h2 class="mb-3 text-lg font-semibold">Live Word Document Preview</h2>
            <section class="card overflow-hidden p-0">
                <div class="border-b border-slate-200 px-4 py-2 text-sm font-medium text-slate-700">Live Preview - Microsoft Word Format (.docx)</div>
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-2 text-sm">
                    <label class="text-slate-500" for="tpl-zoom">Zoom</label>
                    <select id="tpl-zoom" x-model.number="zoom" class="input w-auto py-1" data-no-keynav>
                        <option value="75">75%</option><option value="100">100%</option><option value="125">125%</option>
                    </select>
                    <button type="button" x-on:click="printPreview()" class="btn px-2 py-1" title="Print" aria-label="Print preview">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2M6 14h12v7H6z"/></svg>
                    </button>
                    <button type="button" x-on:click="sync(); $wire.downloadDocx()" class="btn px-2 py-1" x-show="$wire.source === 'text'">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v11m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                        Download DOCX
                    </button>
                    <span class="ml-auto text-slate-500">Page 1 of 1</span>
                </div>
                <div class="max-h-[46rem] overflow-auto bg-slate-100 p-6 xl:max-h-[calc(100vh-17rem)]">
                    <div x-show="$wire.source === 'text'" :style="`zoom: ${zoom / 100}`">
                        <div class="doc-page" x-ref="page">
                            <div class="doc-head flex flex-wrap items-center gap-x-2 gap-y-1">
                                @if (auth()->user()->company?->logo_path)
                                    <img src="{{ asset('storage/'.auth()->user()->company->logo_path) }}" alt="" class="h-7 w-auto max-w-[7rem] shrink-0 object-contain">
                                @else
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded bg-brand text-[10px] font-bold text-white" x-text="company.slice(0, 2).toUpperCase()"></span>
                                @endif
                                <span class="text-brand" x-text="company.toUpperCase()"></span>
                                <span class="text-slate-400">|</span>
                                <span x-text="(title || 'Untitled template').toUpperCase()"></span>
                            </div>
                            <div class="doc-body" x-html="previewHtml()"></div>
                            <template x-if="!html.replace(/<[^>]*>|&nbsp;/g, '').trim()">
                                <p class="text-slate-400">The preview fills in as you type.</p>
                            </template>
                            <div class="doc-foot-wrap" x-show="($wire.footer.left + $wire.footer.center + $wire.footer.right).trim() !== ''"><div class="doc-foot">
                                <span class="text-left" x-html="footerPreview($wire.footer.left)"></span>
                                <span class="text-center" x-html="footerPreview($wire.footer.center)"></span>
                                <span class="text-right" x-html="footerPreview($wire.footer.right)"></span>
                            </div></div>
                        </div>
                    </div>
                    <div x-show="$wire.source === 'file'" x-cloak>
                        @if ($template?->file_path && str_ends_with(strtolower((string) $template->file_name), '.pdf'))
                            <iframe src="{{ route('documents.template-file', $template) }}" class="h-[40rem] w-full rounded-md border border-slate-300 bg-white" title="Document preview"></iframe>
                        @else
                            <p class="rounded-md border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500">A preview is shown here for saved PDF files. DOCX files are sent exactly as uploaded.</p>
                        @endif
                    </div>
                </div>
                <p class="px-4 py-2 text-xs text-slate-500"><mark class="rounded bg-amber-200 px-0.5">[Highlighted]</mark> variables are filled in per employee when the document is assigned.</p>
            </section>
        </div>
    </div>

    {{-- Actions stay reachable at the bottom of the screen. --}}
    <div class="sticky bottom-0 z-20 -mx-4 -mb-4 mt-6 flex flex-wrap items-center gap-2 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur md:-mx-6 md:-mb-6 md:px-6">
        <button type="button" x-on:click="togglePreview()" class="btn" :aria-pressed="showPreview">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7S2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.5"/></svg>
            <span x-text="showPreview ? 'Hide preview' : 'Show preview'"></span>
        </button>
        <div class="ml-auto flex flex-wrap justify-end gap-2">
            <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" class="btn">Save Draft</button>
            <a href="{{ route('documents') }}" wire:navigate class="btn">Cancel</a>
            @can('templates.publish')<button type="button" wire:click="publish" wire:loading.attr="disabled" class="btn-primary">{{ $templateId ? 'Publish Template' : 'Add Template' }}</button>@endcan
        </div>
    </div>
    <livewire:document-merge />
</div>
