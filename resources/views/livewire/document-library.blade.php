<div>
    <x-page-header title="Document Library" subtitle="Create, version and assign company document templates, agreements and policies." :crumbs="['Employee Onboarding & Profile', 'HR Document Library']" />

    @if (session('status'))
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card overflow-x-auto p-0">
                <div class="flex items-center justify-between px-4 py-3">
                    <h2 class="font-semibold">Document Templates</h2>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="showArchived"> Show archived</label>
                </div>
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50"><tr><th class="th">Template</th><th class="th">Actions</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($documents as $doc)
                            <tr wire:key="doc-{{ $doc->id }}">
                                <td class="td">
                                    <p class="font-medium">{{ $doc->title }} @if ($doc->archived_at)<span class="badge bg-slate-100 text-slate-600">Archived</span>@endif</p>
                                    <p class="text-xs text-slate-500">{{ $doc->category }} · v{{ $doc->version }} · {{ $doc->source === 'text' ? 'Text Template' : 'File Upload' }} · Modified {{ $doc->updated_at->format('j M Y') }}{{ $doc->updater ? ' by '.$doc->updater->name : '' }}</p>
                                </td>
                                <td class="td"><div class="flex flex-wrap gap-2">
                                    <button wire:click="edit({{ $doc->id }})" class="btn">Edit</button>
                                    <button wire:click="downloadTemplate({{ $doc->id }})" class="btn">Download</button>
                                    @unless ($doc->archived_at)<button wire:click="startAssign({{ $doc->id }})" class="btn">Assign</button>@endunless
                                    <button wire:click="toggleArchive({{ $doc->id }})" class="btn">{{ $doc->archived_at ? 'Restore' : 'Archive' }}</button>
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="td py-6 text-center text-slate-500">No templates yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>

            @if ($assigningId && $assigning)
                <section class="card" id="assign-panel">
                    <h2 class="mb-1 font-semibold">Assign “{{ $assigning->title }}”</h2>
                    @if ($step === 'select')
                        <p class="mb-2 text-sm text-slate-600">Step 1 of 2 — choose who receives it. You'll preview and edit the document next.</p>
                        <div class="max-h-64 space-y-1 overflow-y-auto">
                            @foreach ($employees as $employee)
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="employeeIds" value="{{ $employee->id }}"> {{ $employee->display_name }} ({{ $employee->employee_code }})</label>
                            @endforeach
                        </div>
                        @error('employeeIds') <p class="error">{{ $message }}</p> @enderror
                        <div class="mt-3 flex gap-2"><button wire:click="preview" class="btn-primary">Preview document</button><button wire:click="cancelAssign" class="btn">Cancel</button></div>
                    @else
                        <p class="mb-3 text-sm text-slate-600">Step 2 of 2 — check the document, fill the placeholders, then assign. The employee gets an email with a PDF copy and sees it in their profile.</p>
                        @if (count($previewEmployees) > 1)
                            <div class="mb-3"><label class="label">Previewing for</label>
                                <select wire:model.live="previewEmployeeId" class="input">@foreach ($previewEmployees as $e)<option value="{{ $e->id }}">{{ $e->display_name }} ({{ $e->employee_code }})</option>@endforeach</select>
                                <p class="mt-1 text-xs text-slate-500">Each person's own details fill in automatically. Values you change here are applied to everyone selected.</p>
                            </div>
                        @endif
                        <div class="grid gap-4 md:grid-cols-5">
                            @if ($assigning->source === 'text')
                                <div class="md:col-span-2">
                                    <div class="mb-1 flex items-center justify-between">
                                        <h3 class="text-sm font-semibold">Edit the document text</h3>
                                        <button type="button" wire:click="resetDraft" class="text-xs text-[var(--brand)] underline">Reset to template</button>
                                    </div>
                                    <textarea wire:model.live.debounce.500ms="draft" rows="10" class="input font-mono text-xs"></textarea>
                                    @error('draft') <p class="error">{{ $message }}</p> @enderror
                                    <p class="mb-3 mt-1 text-xs text-slate-500">Changes here apply to this assignment only — the library template stays as it is. Tags like <code>&#123;&#123;position&#125;&#125;</code> are filled in below.</p>

                                    <h3 class="mb-2 text-sm font-semibold">Placeholders <span class="font-normal text-slate-500">(editable)</span></h3>
                                    @forelse ($values as $key => $val)
                                        <div class="mb-2"><label class="label">{{ \App\Services\DocumentService::KNOWN[$key] ?? \Illuminate\Support\Str::headline($key) }}</label><input wire:model.live.debounce.400ms="values.{{ $key }}" class="input"></div>
                                    @empty
                                        <p class="text-sm text-slate-500">No placeholders in this text. Type a tag such as <code>&#123;&#123;employee_name&#125;&#125;</code> above to add an editable field.</p>
                                    @endforelse
                                </div>
                                <div class="md:col-span-3">
                                    <h3 class="mb-2 text-sm font-semibold">Document preview</h3>
                                    <div class="max-h-[28rem] overflow-y-auto rounded-md border border-slate-300 bg-white p-6 text-sm leading-relaxed shadow-inner">
                                        <p class="doc-head">{{ auth()->user()->company?->name }}</p>
                                        <h4 class="mb-2 text-lg font-bold">{{ $assigning->title }}</h4>
                                        <div>{{ $previewHtml }}</div>
                                        <p class="mt-6 border-t pt-2 text-xs text-slate-500">Employee signature: ____________________</p>
                                    </div>
                                    <p class="mt-1 text-xs text-slate-500"><mark class="rounded bg-amber-200 px-0.5">[Highlighted]</mark> placeholders are still empty and will print as a blank line.</p>
                                </div>
                            @else
                                <div class="md:col-span-5">
                                    <p class="mb-2 text-sm text-slate-600">Uploaded file: <strong>{{ $assigning->file_name }}</strong>. Uploaded files are sent exactly as they are.</p>
                                    @if (str_ends_with(strtolower((string) $assigning->file_name), '.pdf'))
                                        <iframe src="{{ route('documents.template-file', $assigning) }}" class="h-[28rem] w-full rounded-md border border-slate-300" title="Document preview"></iframe>
                                    @else
                                        <p class="rounded-md border border-dashed p-4 text-sm text-slate-500">A preview isn't available for DOCX files. Use Download to open it.</p>
                                    @endif
                                </div>
                            @endif
                        </div>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <button wire:click="assign" wire:loading.attr="disabled" class="btn-primary">Assign &amp; email {{ count($employeeIds) }} {{ count($employeeIds) === 1 ? 'employee' : 'employees' }}</button>
                            <button wire:click="downloadPreview" class="btn">Download PDF</button>
                            <button wire:click="backToSelect" class="btn">Back</button>
                            <button wire:click="cancelAssign" class="btn">Cancel</button>
                        </div>
                    @endif
                </section>
            @endif

            <section class="card overflow-x-auto p-0">
                <h2 class="px-4 py-3 font-semibold">Assignments &amp; Tracking</h2>
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50"><tr><th class="th">Employee</th><th class="th">Document</th><th class="th">Status</th><th class="th">Signature</th><th class="th">Actions</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($tracking as $row)
                            <tr>
                                <td class="td">{{ $row->employee->display_name }}</td>
                                <td class="td">{{ $row->title }} · v{{ $row->version }}</td>
                                <td class="td"><span @class(['badge', 'bg-green-100 text-green-700' => $row->accepted_at, 'bg-amber-100 text-amber-700' => ! $row->accepted_at])>{{ $row->accepted_at ? 'Completed' : 'Pending Signature' }}</span></td>
                                <td class="td">{{ $row->accepted_at ? $row->signature_name.' · '.$row->accepted_at->format('d/m/Y') : '—' }}</td>
                                <td class="td"><div class="flex gap-2">
                                    <a href="{{ route('employee-documents.download', $row) }}" class="btn">Download</a>
                                    @unless ($row->accepted_at)<button wire:click="resend({{ $row->id }})" class="btn">Resend email</button>@endunless
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="td py-6 text-center text-slate-500">Nothing assigned yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
        </div>

        <section class="card h-fit">
            <h2 class="font-semibold">{{ $editingId ? 'Edit template' : 'Create New Template' }}</h2>
            <p class="mb-3 text-sm text-slate-600">Draft a new template or upload a file</p>
            <form wire:submit="save" class="space-y-3">
                <div><label class="label">Document Title *</label><input wire:model="title" class="input">@error('title')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label">Category / Type *</label><select wire:model="category" class="input">@foreach ($categories as $c)<option>{{ $c }}</option>@endforeach</select>@error('category')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label">Version *</label><input wire:model="version" class="input">@error('version')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label">Document Source *</label><select wire:model.live="source" class="input"><option value="text">Text Template</option><option value="file">PDF / DOCX Upload</option></select></div>
                @if ($source === 'text')
                    <div><label class="label">Content / Template Text *</label><textarea wire:model="content" rows="8" class="input"></textarea>@error('content')<p class="error">{{ $message }}</p>@enderror
                        <p class="mt-1 text-xs text-slate-500">Use placeholders like <code>&#123;&#123;employee_name&#125;&#125;</code>, <code>&#123;&#123;position&#125;&#125;</code>, <code>&#123;&#123;join_date&#125;&#125;</code>, <code>&#123;&#123;department&#125;&#125;</code>, <code>&#123;&#123;company_name&#125;&#125;</code> — filled from the employee, editable at assign time. Any other name (e.g. <code>&#123;&#123;salary&#125;&#125;</code>) becomes a field you type in.</p></div>
                @else
                    <div><label class="label">Upload PDF / DOCX (max 10 MB)</label><input type="file" wire:model="file" accept=".pdf,.docx" class="text-sm">@error('file')<p class="error">{{ $message }}</p>@enderror</div>
                @endif
                <div class="flex gap-2"><button class="btn-primary">{{ $editingId ? 'Save template' : 'Create Template' }}</button>@if ($editingId)<button type="button" wire:click="cancel" class="btn">Cancel</button>@endif</div>
            </form>
        </section>
    </div>
</div>
