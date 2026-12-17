<div>
    @php $ph = fn (string $k) => '{'.'{'.$k.'}'.'}'; @endphp
    @if ($open)
        <x-modal title="Merge Word Template" :subtitle="'Upload a Word template with named placeholders such as '.$ph('employee_name').', fill the values, preview, then assign.'" close="close" size="max-w-2xl">
            <form wire:submit="assignGenerated" class="max-h-[75vh] space-y-4 overflow-y-auto px-6 py-5">
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="sampleWord" class="btn px-3 py-1.5 text-xs">Sample Word template</button>
                    <button type="button" wire:click="sampleExcel" class="btn px-3 py-1.5 text-xs">Sample Excel data</button>
                </div>

                <div>
                    <label class="label">Word template (.docx) <span class="text-red-600" aria-hidden="true">*</span></label>
                    <x-file-upload wire-model="wordFile" :selected="$wordFile" accept=".docx" :hint="'Placeholders are written like '.$ph('offered_salary')" />
                </div>

                @if ($keys)
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label class="label" for="merge-title">Document title <span class="text-red-600" aria-hidden="true">*</span></label>
                            <input id="merge-title" wire:model="title" class="input">
                            @error('title')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="label" for="merge-category">Category / Type <span class="text-red-600" aria-hidden="true">*</span></label>
                            <select id="merge-category" wire:model="category" class="input">
                                <option value="">Select…</option>
                                @foreach ($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                            </select>
                            @error('category')<p class="error">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label" for="merge-mode">Data source</label>
                            <select id="merge-mode" wire:model.live="mode" class="input">
                                <option value="manual">Manual entry</option>
                                <option value="excel">Excel workbook</option>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="merge-due">Due date <span class="text-red-600" aria-hidden="true">*</span></label>
                            <input id="merge-due" type="date" wire:model="dueDate" min="{{ now()->toDateString() }}" class="input">
                            @error('dueDate')<p class="error">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    @if ($mode === 'manual')
                        <div>
                            <label class="label" for="merge-employee">Employee to assign to <span class="text-red-600" aria-hidden="true">*</span></label>
                            <select id="merge-employee" wire:model.live="employeeId" class="input">
                                <option value="">Select employee…</option>
                                @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->display_name }} · {{ $e->employee_code }}</option>@endforeach
                            </select>
                            @error('employeeId')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($keys as $key)
                                <div wire:key="merge-field-{{ $key }}">
                                    <label class="label" for="merge-value-{{ $key }}">{{ $labels[$key] }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                    <input id="merge-value-{{ $key }}" type="{{ in_array($key, $dateKeys, true) ? 'date' : 'text' }}" wire:model="values.{{ $key }}" class="input">
                                    @error('values.'.$key)<p class="error">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div>
                            <label class="label">Excel workbook (.xlsx) <span class="text-red-600" aria-hidden="true">*</span></label>
                            <x-file-upload wire-model="excelFile" :selected="$excelFile" accept=".xlsx" hint="First row: employee_code, then one column per placeholder. One row per employee." />
                            @if ($rows)<p class="mt-1 text-sm text-green-700">{{ count($rows) }} {{ Str::plural('row', count($rows)) }} read.</p>@endif
                        </div>
                    @endif

                    <p class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">{{ $title ?: 'Template' }} · {{ count($keys) }} merge {{ Str::plural('field', count($keys)) }}: {{ implode(', ', $keys) }}</p>

                    @if ($previews)
                        <div class="space-y-3">
                            <p class="text-sm font-medium text-green-700">{{ count($previews) }} {{ Str::plural('document', count($previews)) }} ready to assign.</p>
                            @foreach ($previews as $i => $p)
                                <div wire:key="merge-preview-{{ $i }}" class="rounded-lg border border-slate-200">
                                    <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-3 py-2 text-sm">
                                        <span class="font-medium text-slate-800">{{ $p['name'] }} · {{ $p['code'] }}</span>
                                        <button type="button" wire:click="downloadGenerated({{ $i }})" class="btn px-2.5 py-1 text-xs">Download Word File</button>
                                    </div>
                                    <div class="max-h-56 overflow-y-auto whitespace-pre-line bg-slate-50 px-4 py-3 text-sm text-slate-700">{{ $p['text'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @endif
            </form>
            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 px-6 py-4">
                <button type="button" wire:click="close" class="btn">Cancel</button>
                <button type="button" wire:click="generatePreview" wire:loading.attr="disabled" class="btn" @disabled(! $keys)>Generate Preview</button>
                <button type="button" wire:click="assignGenerated" wire:loading.attr="disabled" class="btn-primary" @disabled(! $keys)>Assign Generated Documents</button>
            </div>
        </x-modal>
    @endif
</div>
