@php
    $edit = 'M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z';
    $trash = 'M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0';
@endphp
<div>
    <x-page-header title="Document Setup" subtitle="The documents employees can be asked to upload on the Documents tab of their profile." :crumbs="['Master Data Setup', 'Document', 'Document setup']">
        <a href="{{ route('document-requirements') }}" wire:navigate class="btn">Document requirements →</a>
        @can('document_setup.create')<button type="button" wire:click="openModal" class="btn-primary">+ Add Document</button>@endcan
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700">{{ session('error') }}</p>
    @endif

    {{-- How it fits together, in three steps. --}}
    <ol class="mb-4 grid gap-3 text-sm sm:grid-cols-3">
        @foreach ([['1', 'Set up the documents', 'List every document you may ask employees for. Add instructions so they know what to upload.'], ['2', 'Decide who needs what', 'On Document requirements, mark each document mandatory, optional or not needed — for everyone, or per role.'], ['3', 'Employees upload', 'Each employee sees only the documents for their role. Mandatory ones must be uploaded before the profile can be submitted.']] as [$n, $title, $text])
            <li class="flex gap-3 rounded-xl border border-slate-200 bg-white p-3">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[var(--brand)] text-xs font-semibold text-white">{{ $n }}</span>
                <span><span class="block font-medium text-slate-900">{{ $title }}</span><span class="text-slate-500">{{ $text }}</span></span>
            </li>
        @endforeach
    </ol>

    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[44rem] text-sm">
                <thead class="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th class="w-16 px-4 py-3 font-medium"><span class="sr-only">Order</span></th>
                        <th class="px-4 py-3 font-medium">Document</th>
                        <th class="px-4 py-3 font-medium">Files</th>
                        <th class="px-4 py-3 font-medium">Requirement rules</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr class="bg-slate-50/50">
                        <td class="px-4 py-3"></td>
                        <td class="px-4 py-3">
                            <span class="font-medium text-slate-900">NID / Passport</span>
                            <span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-500">Built in</span>
                            <p class="text-xs text-slate-500">Always mandatory for every employee, uploaded on the Personal Information tab.</p>
                        </td>
                        <td class="px-4 py-3 text-slate-600">One file</td>
                        <td class="px-4 py-3"><span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-red-200">Always mandatory</span></td>
                        <td class="px-4 py-3"><span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-200">Active</span></td>
                        <td class="px-4 py-3"></td>
                    </tr>
                    @foreach ($types as $type)
                        <tr wire:key="edt-{{ $type->id }}">
                            <td class="px-4 py-3">
                                <div class="flex flex-col">
                                    @can('document_setup.update')<button type="button" wire:click="move({{ $type->id }}, -1)" @disabled($loop->first) class="rounded p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-30" aria-label="Move {{ $type->name }} up">▲</button>@endcan
                                    @can('document_setup.update')<button type="button" wire:click="move({{ $type->id }}, 1)" @disabled($loop->last) class="rounded p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-30" aria-label="Move {{ $type->name }} down">▼</button>@endcan
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span @class(['font-medium', 'text-slate-900' => $type->is_active, 'text-slate-400 line-through' => ! $type->is_active])>{{ $type->name }}</span>
                                @if ($type->is_system)<span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-500">Built in</span>@endif
                                @if ($type->instructions)<p class="text-xs text-slate-500">{{ $type->instructions }}</p>@endif
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $type->allows_multiple ? 'Several files' : 'One file' }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                @if ($type->mandatory_count || $type->optional_count)
                                    @if ($type->mandatory_count)<span class="mr-1 rounded-full bg-red-50 px-2 py-0.5 font-medium text-red-700 ring-1 ring-red-200">{{ $type->mandatory_count }} mandatory</span>@endif
                                    @if ($type->optional_count)<span class="rounded-full bg-slate-100 px-2 py-0.5 font-medium text-slate-600 ring-1 ring-slate-200">{{ $type->optional_count }} optional</span>@endif
                                @else
                                    <span class="text-slate-400">Default: {{ \App\Models\DocumentRequirement::LEVELS[$type->defaultLevel()] }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span @class(['rounded-full px-2 py-0.5 text-xs font-medium ring-1', 'bg-emerald-50 text-emerald-700 ring-emerald-200' => $type->is_active, 'bg-slate-100 text-slate-500 ring-slate-200' => ! $type->is_active])>{{ $type->is_active ? 'Active' : 'Inactive' }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    @can('document_setup.update')<button type="button" wire:click="openModal({{ $type->id }})" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" title="Edit" aria-label="Edit {{ $type->name }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $edit }}"/></svg>
                                    </button>@endcan
                                    @unless ($type->is_system)
                                        @can('document_setup.delete')<button type="button" wire:click="delete({{ $type->id }})" wire:confirm="Delete {{ $type->name }}? Its requirement rules are deleted too." class="rounded-lg p-1.5 text-slate-500 hover:bg-red-50 hover:text-red-600" title="Delete" aria-label="Delete {{ $type->name }}">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $trash }}"/></svg>
                                        </button>@endcan
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    <tr class="bg-slate-50/50">
                        <td class="px-4 py-3"></td>
                        <td class="px-4 py-3">
                            <span class="font-medium text-slate-900">Additional documents</span>
                            <span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-500">Built in</span>
                            <p class="text-xs text-slate-500">Anything else the employee wants to share. Always optional.</p>
                        </td>
                        <td class="px-4 py-3 text-slate-600">Several files</td>
                        <td class="px-4 py-3"><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 ring-1 ring-slate-200">Always optional</span></td>
                        <td class="px-4 py-3"><span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-200">Active</span></td>
                        <td class="px-4 py-3"></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    @if ($showModal)
        <x-modal :title="$editingId ? 'Edit Document' : 'Add Document'" close="closeModal" wire:key="edt-modal">
            <form wire:submit="save" class="space-y-5 px-6 py-5">
                <div>
                    <label class="label" for="edt-name">Document name <span class="text-red-600" aria-hidden="true">*</span></label>
                    <input id="edt-name" wire:model="name" placeholder="e.g. Academic certificates, Tax ID (TIN), Driving licence" class="input">
                    @error('name') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="edt-instructions">Instructions for the employee</label>
                    <textarea id="edt-instructions" wire:model="instructions" rows="2" placeholder="e.g. A clear scan of both sides, valid for at least 6 more months." class="input"></textarea>
                    @error('instructions') <p class="error">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" wire:model="allowsMultiple" class="mt-0.5 h-4 w-4 rounded border-slate-300">
                    <span><span class="font-medium text-slate-800">Allow several files</span><span class="block text-slate-500">For documents that come in parts, e.g. certificates for each degree. Otherwise a new upload replaces the old file.</span></span>
                </label>
                <div>
                    <span class="label">Status</span>
                    <label class="flex items-center gap-3 text-sm">
                        <input type="checkbox" wire:model.live="active" class="peer sr-only">
                        <span class="toggle"></span>
                        <span>{{ $active ? 'Active — shown to employees whose role needs it' : 'Inactive — hidden from every employee' }}</span>
                    </label>
                </div>
                <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                    <button type="button" wire:click="closeModal" class="btn">Cancel</button>
                    <button type="submit" class="btn-primary">Save Document</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
