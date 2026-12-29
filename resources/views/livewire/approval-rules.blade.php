<div>
    @php $types = config('approvals.approver_types'); $canEdit = auth()->user()->can('approval_rules.update'); @endphp
    <x-page-header title="Approver rules" subtitle="Choose who approves each workflow by type, so the request goes to the right person from the employee's own record." :crumbs="['Settings', 'Workflows', 'Approver rules']" />
    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <form wire:submit="save" class="card space-y-4 p-5 lg:col-span-2">
            <div>
                <label for="workflow" class="label">Workflow</label>
                <select id="workflow" wire:model.live="workflow" class="input">
                    @foreach (config('approvals.workflows') as $key => $def)<option value="{{ $key }}">{{ $def['label'] }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="type" class="label">Approver</label>
                <select id="type" wire:model.live="type" class="input" @disabled(! $canEdit)>
                    @foreach ($types as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select>
                @error('type')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            @if ($type === 'specific_employee')
                <div><label for="employeeId" class="label">Employee</label>
                    <select id="employeeId" wire:model="employeeId" class="input"><option value="">Choose…</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->employee_code }})</option>@endforeach</select>
                    @error('employeeId')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
            @elseif ($type === 'system_role')
                <div><label for="roleId" class="label">Role</label>
                    <select id="roleId" wire:model="roleId" class="input"><option value="">Choose…</option>@foreach ($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select>
                    @error('roleId')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
            @endif

            <div class="border-t border-slate-200 pt-4">
                <label for="fallbackType" class="label">If nobody is found, ask</label>
                <select id="fallbackType" wire:model.live="fallbackType" class="input" @disabled(! $canEdit)>
                    <option value="">Super Admin</option>
                    @foreach ($types as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select>
                @error('fallbackType')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            @if ($fallbackType === 'specific_employee')
                <div><label for="fallbackEmployeeId" class="label">Fallback employee</label>
                    <select id="fallbackEmployeeId" wire:model="fallbackEmployeeId" class="input"><option value="">Choose…</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->employee_code }})</option>@endforeach</select>
                    @error('fallbackEmployeeId')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
            @elseif ($fallbackType === 'system_role')
                <div><label for="fallbackRoleId" class="label">Fallback role</label>
                    <select id="fallbackRoleId" wire:model="fallbackRoleId" class="input"><option value="">Choose…</option>@foreach ($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select>
                    @error('fallbackRoleId')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
            @endif

            <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="reassign" class="mt-1" @disabled(! $canEdit)>
                <span>When the employee's Reporting Manager changes, send their waiting requests to the new manager.</span></label>
            @if ($canEdit)<button type="submit" class="btn-primary">Save rule</button>@endif
        </form>

        <aside class="card p-5 text-sm text-slate-700">
            <h2 class="mb-2 font-semibold text-slate-900">How it works</h2>
            <ul class="list-disc space-y-1.5 pl-5">
                <li>The approver is found from the requester's own profile. <strong>Reporting Manager</strong> means the request goes to whoever the requester reports to.</li>
                <li>Nobody approves their own request. If the approver would be the requester, the fallback is used.</li>
                <li>Only the person it is assigned to (or whoever covers for them) can decide it.</li>
                <li>Assignments, reassignments and decisions are written to the audit log.</li>
            </ul>
            <h2 class="mb-2 mt-5 font-semibold text-slate-900">Current rules</h2>
            @foreach (config('approvals.workflows') as $key => $def)
                <p class="py-1"><span class="font-medium">{{ $def['label'] }}:</span> {{ ($def['super_admin_only'] ?? false) ? 'Super Admin (fixed)' : $types[$rules[$key]->approver_type ?? $def['default_type'] ?? 'hr_representative'] }}</p>
            @endforeach
        </aside>
    </div>
</div>
