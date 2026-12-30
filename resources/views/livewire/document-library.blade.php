<div>
    <x-page-header title="Document Library" subtitle="Create, manage, and version company document templates, agreements, and policies." :crumbs="['Employee Onboarding & Profile', 'HR Document Library']">
        <button type="button" x-on:click="$dispatch('open-merge')" class="btn">Merge Word Template</button>
        <a href="{{ route('documents.create') }}" wire:navigate class="btn-primary">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
            Add Template
        </a>
        <button type="button" wire:click="openAssign" class="btn">Assign Template</button>
        <a href="{{ route('documents.tracking') }}" wire:navigate class="btn">Assignments &amp; Tracking</a>
    </x-page-header>

    @if (session('status'))
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="stat"><p class="stat-label">Total Templates</p><p class="stat-value">{{ $stats['total'] }} {{ Str::plural('Template', $stats['total']) }}</p><p class="stat-hint">Available in library</p></div>
        <div class="stat"><p class="stat-label">Used in Workflows</p><p class="stat-value">{{ $stats['used'] }} Active</p><p class="stat-hint">Assigned to employees</p></div>
        <div class="stat"><p class="stat-label">Policy Documents</p><p class="stat-value">{{ $stats['policies'] }} Active</p><p class="stat-hint">Published policies</p></div>
        <div class="stat"><p class="stat-label">Drafts / Under Review</p><p class="stat-value">{{ $stats['drafts'] }} {{ Str::plural('Template', $stats['drafts']) }}</p><p class="stat-hint">Not yet published</p></div>
    </div>

    <section class="card p-0">
        <div class="flex gap-2 overflow-x-auto border-b border-slate-200 px-4 text-sm" role="tablist">
            <button type="button" role="tab" wire:click="setTab('all')" @class(['tab whitespace-nowrap', 'tab-active' => $tab === 'all'])>All Templates ({{ $tabTotal }})</button>
            @foreach ($tabs as $name => $count)
                <button type="button" role="tab" wire:click="setTab(@js($name))" @class(['tab whitespace-nowrap', 'tab-active' => $tab === $name])>{{ Str::plural($name) }} ({{ $count }})</button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2 px-4 py-4">
            <div class="relative min-w-60 flex-1 sm:max-w-sm">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
                <input type="search" wire:model.live.debounce.300ms="search" class="input pl-9" placeholder="Search template by name, category..." aria-label="Search templates">
            </div>
            <select wire:model.live="category" class="input w-auto" aria-label="Category">
                <option value="">Category: All</option>
                @foreach ($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
            </select>
            <select wire:model.live="source" class="input w-auto" aria-label="Source">
                <option value="">Source: All</option>
                <option value="text">Text Template</option>
                <option value="file">File Upload</option>
            </select>
            <select wire:model.live="sort" class="input w-auto" aria-label="Sort">
                <option value="newest">Sort by: Newest</option>
                <option value="oldest">Sort by: Oldest</option>
                <option value="name">Sort by: Name</option>
                <option value="most_used">Sort by: Most used</option>
            </select>
            <label class="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" wire:model.live="showArchived"> Show archived</label>
            <a href="{{ route('documents.create') }}" wire:navigate class="btn ml-auto">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                New Template
            </a>
        </div>

        <div class="overflow-x-auto px-4">
            <table class="min-w-full divide-y divide-slate-200 rounded-lg border border-slate-200">
                <thead class="bg-slate-50"><tr>
                    <th class="th">Template Name</th><th class="th">Category</th><th class="th">Version</th><th class="th">Source</th>
                    <th class="th">Last Modified</th><th class="th">Assigned To</th><th class="th">Status</th><th class="th text-right">Actions</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($documents as $doc)
                        <tr wire:key="doc-{{ $doc->id }}" class="hover:bg-slate-50/60">
                            <td class="td font-semibold text-slate-900">{{ $doc->title }}</td>
                            <td class="td"><span class="pill bg-blue-50 text-blue-700 ring-blue-200">{{ $doc->category }}</span></td>
                            <td class="td whitespace-nowrap">v{{ $doc->version }}</td>
                            <td class="td"><span class="pill bg-slate-50 text-slate-600 ring-slate-200">{{ $doc->source === 'text' ? 'Text Template' : 'File Upload' }}</span></td>
                            <td class="td whitespace-nowrap">{{ $doc->updated_at->format('j M Y') }}@if ($doc->updater)<span class="block text-xs text-slate-500">by {{ $doc->updater->name }}</span>@endif</td>
                            <td class="td whitespace-nowrap">{{ $employeeTotal > 0 && $doc->assignments_count >= $employeeTotal ? 'All Staff' : $doc->assignments_count.' '.Str::plural('Employee', $doc->assignments_count) }}</td>
                            <td class="td">
                                @php $label = $doc->statusLabel(); @endphp
                                <span @class(['pill', 'bg-green-50 text-green-700 ring-green-200' => $label === 'Active', 'bg-amber-50 text-amber-700 ring-amber-200' => $label === 'Draft', 'bg-slate-100 text-slate-600 ring-slate-200' => $label === 'Archived'])>{{ $label }}</span>
                            </td>
                            <td class="td">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('documents.edit', $doc) }}" wire:navigate class="btn px-2.5 py-1 text-xs">Edit</a>
                                    @if ($label === 'Active')
                                        <button type="button" wire:click="openAssign({{ $doc->id }})" class="btn px-2.5 py-1 text-xs">Assign</button>
                                    @endif
                                    <x-actions-menu :label="'More actions for '.$doc->title">
                                        <button type="button" role="menuitem" tabindex="-1" class="menu-item" wire:click="view({{ $doc->id }})">Preview</button>
                                        <button type="button" role="menuitem" tabindex="-1" class="menu-item" wire:click="createVersion({{ $doc->id }})">Create New Version</button>
                                        @can('templates.publish')<button type="button" role="menuitem" tabindex="-1" class="menu-item" wire:click="toggleArchive({{ $doc->id }})">{{ $doc->archived_at ? 'Restore' : 'Archive' }}</button>@endcan
                                    </x-actions-menu>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="td py-10 text-center text-slate-500">
                            No templates match. <a href="{{ route('documents.create') }}" wire:navigate class="text-brand underline">Create a template</a>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 text-sm text-slate-600">
            <p>Showing {{ $documents->firstItem() ?? 0 }}–{{ $documents->lastItem() ?? 0 }} of {{ $documents->total() }} {{ Str::plural('template', $documents->total()) }}</p>
            <div>{{ $documents->links() }}</div>
        </div>
    </section>

    @if ($viewing)
        <x-modal :title="$viewing->title" :subtitle="$viewing->category.' · v'.$viewing->version.' · '.$viewing->statusLabel()" close="closeView" size="max-w-3xl">
            <div class="max-h-[70vh] overflow-y-auto bg-slate-100 p-6">
                @if ($viewing->source === 'text')
                    <div class="doc-page min-h-0">
                        <x-doc.head :company="auth()->user()->company" :title="$viewing->title" />
                        <div class="doc-body">{{ app(\App\Services\DocumentService::class)->previewHtml((string) $viewing->content, [], $viewing->is_html) }}</div>
                        <x-doc.foot :footer="app(\App\Services\DocumentService::class)->fillFooter($viewing->footer, ['company_name' => auth()->user()->company?->name], $viewing->title, $viewing->version, true)" />
                    </div>
                @elseif (str_ends_with(strtolower((string) $viewing->file_name), '.pdf'))
                    <iframe src="{{ route('documents.template-file', $viewing) }}" class="h-[60vh] w-full rounded-md border border-slate-300 bg-white" title="{{ $viewing->title }}"></iframe>
                @else
                    <p class="rounded-md border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-600">{{ $viewing->file_name }} — a preview isn't available for DOCX files. Use Download.</p>
                @endif
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 px-6 py-4">
                <button type="button" wire:click="download({{ $viewing->id }}, 'pdf')" class="btn">Download</button>
                <a href="{{ route('documents.edit', $viewing) }}" wire:navigate class="btn">Edit</a>
                @if ($viewing->statusLabel() === 'Active')
                    <button type="button" wire:click="openAssign({{ $viewing->id }})" class="btn-primary">Assign</button>
                @endif
            </div>
        </x-modal>
    @endif
    @if ($assigning)
        <x-modal title="Assign Documents" close="closeAssign" size="max-w-xl">
            <form wire:submit="assignDocuments" x-data="{ ids: $wire.$entangle('assignIds') }">
                <div class="space-y-4 px-6 py-5">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label" for="assign-employee">Employee <span class="text-red-600" aria-hidden="true">*</span></label>
                            <select id="assign-employee" wire:model="assignEmployeeId" class="input">
                                <option value="">Select employee…</option>
                                @foreach ($assignEmployees as $e)<option value="{{ $e->id }}">{{ $e->display_name }} · {{ $e->employee_code }}</option>@endforeach
                            </select>
                            @error('assignEmployeeId')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="label" for="assign-due">Due Date <span class="text-red-600" aria-hidden="true">*</span></label>
                            <input id="assign-due" type="date" wire:model="assignDue" min="{{ now()->toDateString() }}" class="input">
                            @error('assignDue')<p class="error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <fieldset>
                        <legend class="label">Select templates <span class="text-red-600" aria-hidden="true">*</span></legend>
                        <div class="max-h-72 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200">
                            @forelse ($assignTemplates as $t)
                                <label wire:key="assign-tpl-{{ $t->id }}" class="relative flex cursor-pointer items-center gap-3 px-3 py-2 text-sm hover:bg-slate-50">
                                    <input type="checkbox" value="{{ $t->id }}" x-model="ids">
                                    <span class="flex-1 text-slate-800">{{ $t->title }}</span>
                                    <span class="text-xs text-slate-500">v{{ $t->version }}</span>
                                </label>
                            @empty
                                <p class="px-3 py-4 text-sm text-slate-500">No published templates yet.</p>
                            @endforelse
                        </div>
                        <p class="mt-1 text-sm text-slate-500"><span x-text="ids.length"></span> selected</p>
                        @error('assignIds')<p class="error">{{ $message }}</p>@enderror
                        @error('assignIds.*')<p class="error">{{ $message }}</p>@enderror
                    </fieldset>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 px-6 py-4">
                    <a href="{{ route('documents.assign', count($assignIds) === 1 ? ['template' => $assignIds[0]] : []) }}" wire:navigate class="text-sm text-brand hover:underline">Fill in values / assign to many</a>
                    <div class="flex gap-2">
                        <button type="button" wire:click="closeAssign" class="btn">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" class="btn-primary">Assign Documents</button>
                    </div>
                </div>
            </form>
        </x-modal>
    @endif

    <livewire:document-merge />
</div>
