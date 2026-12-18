<div>
    <x-page-header title="Grades Master" subtitle="Pay and seniority bands. Level 1 is the most senior band; positions use a grade as their default." :crumbs="['Master Data Setup', 'Grades master']">
        @can('grades.create')<button type="button" wire:click="openModal" class="btn-primary">+ Add Grade</button>@endcan
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700">{{ session('error') }}</p>
    @endif

    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[40rem] text-sm">
                <thead class="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th class="px-4 py-3 font-medium">Code</th>
                        <th class="px-4 py-3 font-medium">Grade</th>
                        <th class="px-4 py-3 font-medium">Description</th>
                        <th class="px-4 py-3 font-medium">Used by</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($grades as $grade)
                        <tr wire:key="grade-{{ $grade->id }}">
                            <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ $grade->code }}</td>
                            <td class="px-4 py-3">
                                <span class="mr-2 rounded-full px-2 py-0.5 text-xs font-medium text-white {{ $grade->badgeClass() }}">Grade {{ $grade->level }}</span>
                                <span @class(['text-slate-400 line-through' => ! $grade->is_active])>{{ $grade->name }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-500">{{ $grade->description ?: '—' }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ $grade->positions_count }} positions · {{ $grade->employees_count }} employees</td>
                            <td class="px-4 py-3">
                                <span @class(['rounded-full px-2 py-0.5 text-xs font-medium ring-1', 'bg-emerald-50 text-emerald-700 ring-emerald-200' => $grade->is_active, 'bg-slate-100 text-slate-500 ring-slate-200' => ! $grade->is_active])>{{ $grade->is_active ? 'Active' : 'Inactive' }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    @can('grades.update')<button type="button" wire:click="openModal({{ $grade->id }})" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" title="Edit" aria-label="Edit {{ $grade->name }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                                    </button>@endcan
                                    @can('grades.delete')<button type="button" wire:click="delete({{ $grade->id }})" wire:confirm="Delete {{ $grade->name }}? This cannot be undone." class="rounded-lg p-1.5 text-slate-500 hover:bg-red-50 hover:text-red-600" title="Delete" aria-label="Delete {{ $grade->name }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                                    </button>@endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No grades yet. Add Grade 1, Grade 2 and so on, then tag them to positions.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($showModal)
        <x-modal :title="$editingId ? 'Edit Grade' : 'Add New Grade'" subtitle="Grade level and name are used to rank positions." close="closeModal" wire:key="grade-modal">
            <form wire:submit="addGrade" class="space-y-5 px-6 py-5">
                <div>
                    <label class="label" for="grade-name">Grade Name <span class="text-red-600">*</span></label>
                    <input id="grade-name" wire:model="gradeName" placeholder="e.g. Senior Specialist" class="input">
                    @error('gradeName') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="grade-level">Grade Level <span class="text-red-600">*</span></label>
                    <input id="grade-level" wire:model="gradeLevel" type="number" min="1" max="99" class="input">
                    <p class="mt-1 text-xs text-slate-500">A number from 1 to 99. Each level can be used once.</p>
                    @error('gradeLevel') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="grade-desc">Description</label>
                    <textarea id="grade-desc" wire:model="gradeDescription" rows="3" class="input" placeholder="Optional"></textarea>
                    @error('gradeDescription') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <span class="label">Status</span>
                    <label class="flex items-center gap-3 text-sm">
                        <input type="checkbox" wire:model.live="gradeActive" class="peer sr-only">
                        <span class="toggle"></span>
                        <span>{{ $gradeActive ? 'Active' : 'Inactive' }}</span>
                    </label>
                </div>
                <p class="rounded-lg bg-slate-100 px-3 py-2 text-sm text-slate-600">The grade code (GR-001, GR-002, ...) is generated automatically.</p>
                <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                    <button type="button" wire:click="closeModal" class="btn">Cancel</button>
                    @unless ($editingId)
                        <button type="button" wire:click="addGradeAndAddAnother" class="btn">Save &amp; Add Another</button>
                    @endunless
                    <button type="submit" class="btn-primary">Save Grade</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
