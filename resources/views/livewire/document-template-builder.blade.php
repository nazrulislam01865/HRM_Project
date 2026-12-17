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

    <div class="grid gap-6 xl:grid-cols-2">
        {{-- Builder --}}
        <div>
            <h2 class="mb-3 text-lg font-semibold">Template Builder &amp; Content</h2>
            <section class="card space-y-4">
                <div>
                    <label class="label" for="tpl-title">Document Title *</label>
                    <input id="tpl-title" wire:model.live.debounce.400ms="title" class="input" placeholder="e.g. Employment Offer Letter - Senior Executive">
                    @error('title')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label class="label" for="tpl-category">Category / Type *</label>
                        <select id="tpl-category" wire:model="category" class="input">
                            <option value="">Select…</option>
                            @foreach ($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                        </select>
                        @error('category')<p class="error">{{ $message }}</p>@enderror
                        @can('master-data.manage')<a href="{{ route('document-types') }}" wire:navigate class="mt-1 inline-block text-xs text-brand hover:underline">Manage categories</a>@endcan
                    </div>
                    <div>
                        <label class="label" for="tpl-version">Version *</label>
                        <input id="tpl-version" wire:model="version" class="input" placeholder="1.0">
                        @error('version')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="tpl-source">Document Source *</label>
                        <select id="tpl-source" wire:model.live="source" class="input">
                            <option value="text">Text Template / Rich Editor</option>
                            <option value="file">PDF / DOCX Upload</option>
                        </select>
                    </div>
                </div>

                <div x-show="$wire.source === 'text'">
                    <div class="mb-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <p class="mb-2 text-sm font-medium text-slate-700">Insert Variables (click to insert):</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($variables as $key)
                                <button type="button" class="chip" x-on:mousedown.prevent x-on:click="insertVar(@js($key))" title="{{ $labels[$key] ?? $key }}">&#123;&#123;{{ $key }}&#125;&#125;</button>
                            @endforeach
                        </div>
                        <form class="mt-2 flex items-center gap-2" x-on:submit.prevent="if (custom.trim()) { insertVar(custom); custom = '' }">
                            <input x-model="custom" class="input w-48 py-1 text-xs" placeholder="custom_variable" aria-label="Custom variable name" data-no-keynav>
                            <button class="btn px-2 py-1 text-xs" x-on:mousedown.prevent>Insert custom</button>
                            <span class="text-xs text-slate-500">Variables that aren't filled from the employee become fields HR types in when assigning.</span>
                        </form>
                    </div>

                    <div class="overflow-hidden rounded-lg border border-slate-300 focus-within:border-[var(--brand)] focus-within:ring-2 focus-within:ring-[var(--brand)]/20">
                        <x-editor-toolbar />
                        <div wire:ignore>
                            <div x-ref="editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Document text"
                                 data-placeholder="Start writing the document. Use the variables above for details that change per employee."
                                 x-on:input="sync()" x-on:blur="sync()" x-on:keyup="remember()" x-on:mouseup="remember()"
                                 class="doc-body editor-area max-h-[32rem] min-h-80 overflow-y-auto bg-white px-4 py-3 text-sm leading-relaxed outline-none"></div>
                        </div>
                    </div>
                    @error('content')<p class="error">{{ $message }}</p>@enderror
                </div>

                <div x-show="$wire.source === 'file'" x-cloak>
                    <label class="label">Document file (PDF / DOCX, max 10 MB) *</label>
                    @if ($template?->file_name && $source === 'file')
                        <p class="mb-2 text-sm text-slate-600">Current file: <a href="{{ route('documents.template-file', $template) }}" target="_blank" class="text-brand underline">{{ $template->file_name }}</a>. Upload a new one to replace it.</p>
                    @endif
                    <x-file-upload wire-model="file" accept=".pdf,.docx" hint="Sent to employees exactly as uploaded" />
                </div>

                <div>
                    <label class="label">Upload Supplemental Files (PDF / DOCX max 10MB)</label>
                    @if ($template?->attachment_name && ! $removeAttachment)
                        <p class="mb-2 flex items-center gap-2 text-sm text-slate-600">
                            Attached: <button type="button" wire:click="downloadAttachment" class="text-brand underline">{{ $template->attachment_name }}</button>
                            <button type="button" wire:click="$set('removeAttachment', true)" class="text-xs text-slate-500 hover:text-red-600">Remove</button>
                        </p>
                    @endif
                    <x-file-upload wire-model="attachment" accept=".pdf,.docx" hint="Emailed together with the document" />
                </div>

                <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" class="btn">Save Draft</button>
                    <a href="{{ route('documents') }}" wire:navigate class="btn">Cancel</a>
                    <button type="button" wire:click="publish" wire:loading.attr="disabled" class="btn-primary">{{ $templateId ? 'Publish Template' : 'Add Template' }}</button>
                </div>
            </section>
        </div>

        {{-- Live preview --}}
        <div>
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
                <div class="max-h-[46rem] overflow-auto bg-slate-100 p-6">
                    <div x-show="$wire.source === 'text'" :style="`zoom: ${zoom / 100}`">
                        <div class="doc-page" x-ref="page">
                            <p class="doc-head flex items-center gap-2">
                                <span class="flex h-6 w-6 items-center justify-center rounded bg-brand text-[10px] font-bold text-white" x-text="company.slice(0, 2).toUpperCase()"></span>
                                <span x-text="company.toUpperCase() + '  |  ' + (title || 'Untitled template').toUpperCase()"></span>
                            </p>
                            <div class="doc-body" x-html="previewHtml()"></div>
                            <template x-if="!html.replace(/<[^>]*>|&nbsp;/g, '').trim()">
                                <p class="text-slate-400">The preview fills in as you type.</p>
                            </template>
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
    <livewire:document-merge />
</div>
