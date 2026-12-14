<div>
    <x-page-header title="Employee Directory" subtitle="Browse, filter, and manage your workforce across all locations" :crumbs="['Employee Onboarding & Profile', 'Employee directory']">
        @can('employees.manage')
            <a href="{{ route('employees.create') }}" wire:navigate class="btn-primary">＋ Add Employee</a>
        @endcan
    </x-page-header>

    @if (session('credentials'))
        <div class="mb-4 rounded-md border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
            <p class="font-semibold">Login for the new employee (shown once, local development only)</p>
            <p>Email: <code>{{ session('credentials')['email'] }}</code> · Temporary password: <code>{{ session('credentials')['password'] }}</code></p>
            <p class="mt-1 text-xs">Sign out, then sign in with these to see the employee's side.</p>
        </div>
    @endif
    @if (session('status'))
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    <div class="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card"><p class="text-sm text-slate-500">Total Employees</p><p class="text-3xl font-bold">{{ $total }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">Active</p><p class="text-3xl font-bold">{{ $active }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">On Leave</p><p class="text-3xl font-bold">{{ $onLeave }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">Remote</p><p class="text-3xl font-bold">{{ $remote }}</p></div>
    </div>

    <div class="card mb-5">
        <div class="grid gap-3 md:grid-cols-4">
            <div class="md:col-span-1">
                <label class="label">Search</label>
                <input wire:model.live.debounce.300ms="search" placeholder="Name, ID, email or position" class="input">
            </div>
            <div>
                <label class="label">Work Country</label>
                <select wire:model.live="country" class="input">
                    <option value="">All Countries</option>
                    @foreach ($countries as $c) <option>{{ $c }}</option> @endforeach
                </select>
            </div>
            <div>
                <label class="label">Department</label>
                <select wire:model.live="departmentId" class="input">
                    <option value="">All Departments</option>
                    @foreach ($departments as $d) <option value="{{ $d->id }}">{{ $d->name }}</option> @endforeach
                </select>
            </div>
            <div>
                <label class="label">Status</label>
                <select wire:model.live="status" class="input">
                    <option value="">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="on_leave">On leave</option>
                    <option value="pre_join">Pre-join</option>
                </select>
            </div>
        </div>
        <div class="mt-3"><button wire:click="clearFilters" class="btn">Clear filters</button></div>
    </div>

    <div class="card overflow-x-auto p-0">
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50">
                <tr>
                    <th class="th">Employee</th><th class="th">Employee ID</th><th class="th">Role &amp; Department</th>
                    <th class="th">Work Location</th><th class="th">Contact Email</th><th class="th">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($employees as $employee)
                    <tr wire:key="emp-{{ $employee->id }}">
                        <td class="td"><p class="font-medium">@can('view', $employee)<a href="{{ route('employees.show', $employee) }}" wire:navigate class="hover:underline">{{ $employee->display_name }}</a>@else{{ $employee->display_name }}@endcan</p><p class="text-xs text-slate-500">Joined {{ $employee->join_date->format('M Y') }}</p></td>
                        <td class="td">{{ $employee->employee_code }}</td>
                        <td class="td"><p>{{ $employee->position->name }}</p><p class="text-xs text-slate-500">{{ $employee->department->name }}</p></td>
                        <td class="td">{{ $employee->office_city }}, {{ $employee->work_country }}</td>
                        <td class="td">{{ $employee->work_email }}</td>
                        <td class="td">
                            <span @class(['badge', 'bg-green-100 text-green-700' => $employee->status === 'active', 'bg-amber-100 text-amber-700' => $employee->status === 'on_leave', 'bg-slate-100 text-slate-600' => $employee->status === 'pre_join'])>
                                {{ ['active' => 'Active', 'on_leave' => 'On leave', 'pre_join' => 'Pre-join'][$employee->status] ?? $employee->status }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="td text-center text-slate-500">No employees found.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="flex items-center justify-between border-t border-slate-200 px-4 py-3 text-sm">
            <span>Showing {{ $employees->firstItem() ?? 0 }}–{{ $employees->lastItem() ?? 0 }} of {{ $employees->total() }} employees</span>
            <label class="flex items-center gap-2">Rows per page
                <select wire:model.live="perPage" class="input w-20"><option value="10">10</option><option value="20">20</option></select>
            </label>
        </div>
        <div class="px-4 pb-3">{{ $employees->links() }}</div>
    </div>
</div>
