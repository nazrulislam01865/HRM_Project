<div>
    <x-page-header title="Document Category / Type" subtitle="The category / type choices offered when HR creates a document template (offer letter, policy, agreement...)." :crumbs="['Master Data Setup', 'Document', 'Category / Type']">
        @can('document_types.create')<button type="button" wire:click="openModal" class="btn-primary">+ Add Category / Type</button>@endcan
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700">{{ session('error') }}</p>
    @endif

    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[32rem] text-sm">
                <thead class="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th class="px-4 py-3 font-medium">Category / Type</th>
                        <th class="px-4 py-3 font-medium">Shown under</th>
                        <th class="px-4 py-3 font-medium">Templates</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($categories as $category)
                        <tr wire:key="cat-{{ $category->id }}">
                            <td @class(['px-4 py-3', 'text-slate-400 line-through' => ! $category->is_active])>{{ $category->name }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ \App\Models\DocumentCategory::STAGES[$category->stage] ?? $category->stage }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ $counts[$category->name] ?? 0 }}</td>
                            <td class="px-4 py-3">
                                <span @class(['rounded-full px-2 py-0.5 text-xs font-medium ring-1', 'bg-emerald-50 text-emerald-700 ring-emerald-200' => $category->is_active, 'bg-slate-100 text-slate-500 ring-slate-200' => ! $category->is_active])>{{ $category->is_active ? 'Active' : 'Inactive' }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    @can('document_types.update')<button type="button" wire:click="openModal({{ $category->id }})" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" title="Edit" aria-label="Edit {{ $category->name }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                                    </button>@endcan
                                    @can('document_types.delete')<button type="button" wire:click="delete({{ $category->id }})" wire:confirm="Delete {{ $category->name }}? This cannot be undone." class="rounded-lg p-1.5 text-slate-500 hover:bg-red-50 hover:text-red-600" title="Delete" aria-label="Delete {{ $category->name }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                                    </button>@endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No document types yet. Templates use the built-in list until you add your own.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($showModal)
        <x-modal :title="$editingId ? 'Edit Category / Type' : 'Add Category / Type'" close="closeModal" wire:key="doctype-modal">
            <form wire:submit="save" class="space-y-5 px-6 py-5">
                <div>
                    <label class="label" for="doctype-name">Document type <span class="text-red-600">*</span></label>
                    <input id="doctype-name" wire:model="name" placeholder="e.g. NDA" class="input">
                    @error('name') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="doctype-stage">Shown under <span class="text-red-600">*</span></label>
                    <select id="doctype-stage" wire:model="stage" class="input">
                        @foreach (\App\Models\DocumentCategory::STAGES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Groups the employee's HR Documents tab: onboarding paperwork, or later letters such as promotions and salary revisions.</p>
                    @error('stage') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <span class="label">Status</span>
                    <label class="flex items-center gap-3 text-sm">
                        <input type="checkbox" wire:model.live="active" class="peer sr-only">
                        <span class="toggle"></span>
                        <span>{{ $active ? 'Active' : 'Inactive' }}</span>
                    </label>
                </div>
                <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                    <button type="button" wire:click="closeModal" class="btn">Cancel</button>
                    <button type="submit" class="btn-primary">Save Category / Type</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
