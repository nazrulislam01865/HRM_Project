<div>
    <x-page-header title="Department & Position Master List" subtitle="Overview of configured departments, tagged positions, and default grades" :crumbs="['Master Data Setup', 'Departments & positions']" />

    @if (session('status'))
        <p class="mb-4 rounded-lg bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700">{{ session('error') }}</p>
    @endif

    {{-- Filters and actions --}}
    <div class="mb-4 flex flex-wrap items-end gap-3">
        <div class="min-w-[12rem] flex-1 sm:max-w-xs">
            <label class="label" for="md-search">Search</label>
            <input id="md-search" wire:model.live.debounce.300ms="search" placeholder="Search departments, positions..." class="input">
        </div>
        <div class="min-w-[11rem]">
            <label class="label" for="md-dept">Filter by Department</label>
            <select id="md-dept" wire:model.live="filterDepartmentId" class="input">
                <option value="">All Departments ({{ $totalDepartments }})</option>
                @foreach ($departmentOptions as $department)
                    <option value="{{ $department->id }}">{{ $department->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-[11rem]">
            <label class="label" for="md-grade">Filter by Grade</label>
            <select id="md-grade" wire:model.live="filterGradeId" class="input">
                <option value="">All Grades ({{ $grades->count() }})</option>
                @foreach ($grades as $grade)
                    <option value="{{ $grade->id }}">Grade {{ $grade->level }} - {{ $grade->name }}</option>
                @endforeach
            </select>
        </div>
        @if ($search !== '' || $filterDepartmentId || $filterGradeId)
            <button type="button" wire:click="clearFilters" class="btn">Clear filters</button>
        @endif
        <div class="flex flex-wrap gap-2 sm:ml-auto">
            @can('org_structure.create')<button type="button" wire:click="openDepartment" class="btn-primary">+ Add Department</button>@endcan
            @can('org_structure.create')<button type="button" wire:click="openPosition" class="btn-primary">+ Add Position</button>@endcan
            @can('org_structure.export')<button type="button" wire:click="export" class="btn">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0 0l-4-4m4 4l4-4"/></svg>
                Export
            </button>@endcan
        </div>
    </div>

    {{-- Summary --}}
    <div class="card mb-4 grid gap-4 sm:grid-cols-3 sm:divide-x sm:divide-slate-200">
        <div><p class="text-sm text-slate-500">Departments:</p><p class="text-2xl font-semibold">{{ $totalDepartments }}</p></div>
        <div class="sm:pl-6"><p class="text-sm text-slate-500">Total Positions:</p><p class="text-2xl font-semibold">{{ $totalPositions }}</p></div>
        <div class="sm:pl-6"><p class="text-sm text-slate-500">Grades Configured:</p><p class="text-2xl font-semibold">{{ $gradeRange }}</p></div>
    </div>

    {{-- Master list --}}
    <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[44rem] text-sm">
                <thead class="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th class="px-4 py-3 font-medium">Department / Position Title</th>
                        <th class="px-4 py-3 font-medium">Code</th>
                        <th class="px-4 py-3 font-medium">Default Grade</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                @forelse ($departments as $department)
                    @php $open = $forceOpen || in_array($department->id, $expanded, true); @endphp
                    <tbody class="border-t border-slate-200" wire:key="dept-{{ $department->id }}">
                        <tr class="bg-slate-50/70">
                            <td class="px-4 py-3">
                                <button type="button" wire:click="toggleExpand({{ $department->id }})" class="flex items-center gap-2 text-left font-semibold" aria-expanded="{{ $open ? 'true' : 'false' }}">
                                    <svg class="h-4 w-4 shrink-0 text-slate-500 transition-transform {{ $open ? 'rotate-90' : '' }}" fill="currentColor" viewBox="0 0 20 20"><path d="M7 5l6 5-6 5V5z"/></svg>
                                    <span @class(['text-slate-400' => ! $department->is_active])>
                                        {{ $department->name }} ({{ $department->code }}) — {{ $department->positions->count() }} {{ \Illuminate\Support\Str::plural('Position', $department->positions->count()) }}
                                    </span>
                                </button>
                                @if ($department->parent_id)
                                    <p class="ml-6 text-xs text-slate-500">Under {{ $departmentOptions->firstWhere('id', $department->parent_id)?->name }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $department->code }}</td>
                            <td class="px-4 py-3 text-slate-400">—</td>
                            <td class="px-4 py-3">
                                <span @class(['rounded-full px-2 py-0.5 text-xs font-medium ring-1', 'bg-emerald-50 text-emerald-700 ring-emerald-200' => $department->is_active, 'bg-slate-100 text-slate-500 ring-slate-200' => ! $department->is_active])>{{ $department->is_active ? 'Active' : 'Inactive' }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    @can('org_structure.create')<button type="button" wire:click="openPosition(null, {{ $department->id }})" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" title="Add position to {{ $department->name }}" aria-label="Add position to {{ $department->name }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
                                    </button>@endcan
                                    @can('org_structure.update')<button type="button" wire:click="openDepartment({{ $department->id }})" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" title="Edit" aria-label="Edit {{ $department->name }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                                    </button>@endcan
                                    @can('org_structure.delete')<button type="button" wire:click="deleteDepartment({{ $department->id }})" wire:confirm="Delete {{ $department->name }}? This cannot be undone." class="rounded-lg p-1.5 text-slate-500 hover:bg-red-50 hover:text-red-600" title="Delete" aria-label="Delete {{ $department->name }}">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                                    </button>@endcan
                                </div>
                            </td>
                        </tr>
                        @if ($open)
                            @forelse ($department->visiblePositions as $position)
                                <tr class="border-t border-slate-100" wire:key="pos-{{ $position->id }}">
                                    <td class="py-2.5 pl-12 pr-4">
                                        <span class="flex items-center gap-2">
                                            <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-slate-400"></span>
                                            <span @class(['text-slate-400 line-through' => ! $position->is_active])>{{ $position->name }}</span>
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 text-slate-600">{{ $position->code }}</td>
                                    <td class="px-4 py-2.5">
                                        @if ($position->grade)
                                            <span class="rounded-full px-2 py-0.5 text-xs font-medium text-white {{ $position->grade->badgeClass() }}">Grade {{ $position->grade->level }}</span>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span @class(['rounded-full px-2 py-0.5 text-xs font-medium ring-1', 'bg-emerald-50 text-emerald-700 ring-emerald-200' => $position->is_active, 'bg-slate-100 text-slate-500 ring-slate-200' => ! $position->is_active])>{{ $position->is_active ? 'Active' : 'Inactive' }}</span>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <div class="flex justify-end gap-1">
                                            @can('org_structure.update')<button type="button" wire:click="openPosition({{ $position->id }})" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" title="Edit" aria-label="Edit {{ $position->name }}">
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                                            </button>@endcan
                                            @can('org_structure.delete')<button type="button" wire:click="deletePosition({{ $position->id }})" wire:confirm="Delete {{ $position->name }}? This cannot be undone." class="rounded-lg p-1.5 text-slate-500 hover:bg-red-50 hover:text-red-600" title="Delete" aria-label="Delete {{ $position->name }}">
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                                            </button>@endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr class="border-t border-slate-100"><td colspan="5" class="py-2.5 pl-12 text-slate-500">No positions yet. Use + Add Position to tag one to this department.</td></tr>
                            @endforelse
                        @endif
                    </tbody>
                @empty
                    <tbody><tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">
                        @if ($totalDepartments === 0)
                            No departments yet. Add a department first, then grades, then positions.
                        @else
                            Nothing matches the current search or filters.
                        @endif
                    </td></tr></tbody>
                @endforelse
            </table>
        </div>
    </div>

    {{-- Add / edit department --}}
    @if ($showDepartmentModal)
        <x-modal :title="$editingDepartmentId ? 'Edit Department' : 'Add New Department'" subtitle="Create a new department and define its organizational placement." close="closeDepartment" wire:key="department-modal">
            <form wire:submit="addDepartment" class="space-y-5 px-6 py-5">
                <div>
                    <label class="label" for="dept-name">Department Name <span class="text-red-600">*</span></label>
                    <input id="dept-name" wire:model="departmentName" placeholder="Research & Development" class="input">
                    <p class="mt-1 text-xs text-slate-500">e.g. Research & Development, Marketing</p>
                    @error('departmentName') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="dept-code">Department Code <span class="text-red-600">*</span></label>
                    <input id="dept-code" wire:model="departmentCode" placeholder="DEPT-RND" class="input">
                    <p class="mt-1 text-xs text-slate-500">Generated automatically. You can change it, for example DEPT-RND.</p>
                    @error('departmentCode') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="dept-parent">Parent Department / Division (Optional)</label>
                    <select id="dept-parent" wire:model="parentDepartmentId" class="input">
                        <option value="">None (top level)</option>
                        @foreach ($departmentOptions->where('id', '!=', $editingDepartmentId) as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Select parent department or division</p>
                    @error('parentDepartmentId') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="dept-desc">Description</label>
                    <textarea id="dept-desc" wire:model="departmentDescription" rows="3" class="input" placeholder="What this department is responsible for"></textarea>
                    @error('departmentDescription') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <span class="label">Status</span>
                    <label class="flex items-center gap-3 text-sm">
                        <input type="checkbox" wire:model.live="departmentActive" class="peer sr-only">
                        <span class="toggle"></span>
                        <span>{{ $departmentActive ? 'Active' : 'Inactive' }}</span>
                    </label>
                </div>
                <p class="rounded-lg bg-slate-100 px-3 py-2 text-sm text-slate-600"><b>Note:</b> Department Heads and Employees will be assigned later during Employee Onboarding, Promotion, or Transfer.</p>

                <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                    <button type="button" wire:click="closeDepartment" class="btn">Cancel</button>
                    @unless ($editingDepartmentId)
                        <button type="button" wire:click="addDepartmentAndAddAnother" class="btn">Save &amp; Add Another</button>
                    @endunless
                    <button type="submit" class="btn-primary">Save Department</button>
                </div>
            </form>
        </x-modal>
    @endif

    {{-- Add / edit position --}}
    @if ($showPositionModal)
        <x-modal :title="$editingPositionId ? 'Edit Position' : 'Add New Position'" close="closePosition" wire:key="position-modal">
            <form wire:submit="addPosition" class="space-y-5 px-6 py-5">
                <div>
                    <label class="label" for="pos-department">Department <span class="text-red-600" aria-hidden="true">*</span></label>
                    <select id="pos-department" wire:model="selectedDepartmentId" class="input">
                        <option value="">Select a department</option>
                        @foreach ($activeDepartments as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                    @error('selectedDepartmentId') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="pos-title">Position Title <span class="text-red-600" aria-hidden="true">*</span></label>
                    <input id="pos-title" wire:model="positionName" placeholder="e.g. Senior Software Engineer" class="input">
                    @error('positionName') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="pos-code">Position Code</label>
                    <input id="pos-code" wire:model="positionCode" placeholder="Leave empty to generate (POS-001)" class="input">
                    @error('positionCode') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="pos-grade">Default Grade</label>
                    <select id="pos-grade" wire:model="positionGradeId" class="input">
                        <option value="">No default grade</option>
                        @foreach ($activeGrades as $grade)
                            <option value="{{ $grade->id }}">Grade {{ $grade->level }} - {{ $grade->name }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Grade Master Setup: <a href="{{ route('grades') }}" wire:navigate class="underline">add or edit grades</a> first.</p>
                    @error('positionGradeId') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <span class="label">Status</span>
                    <label class="flex items-center gap-3 text-sm">
                        <input type="checkbox" wire:model.live="positionActive" class="peer sr-only">
                        <span class="toggle"></span>
                        <span>{{ $positionActive ? 'Active' : 'Inactive' }}</span>
                    </label>
                </div>
                <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                    <button type="button" wire:click="closePosition" class="btn">Cancel</button>
                    @unless ($editingPositionId)
                        <button type="button" wire:click="addPositionAndAddAnother" class="btn">Save &amp; Add Another</button>
                    @endunless
                    <button type="submit" class="btn-primary">Save Position</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
