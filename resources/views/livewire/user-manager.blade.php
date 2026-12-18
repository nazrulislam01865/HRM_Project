<div>
    <x-page-header title="Users" subtitle="Who can sign in, what role they have, and whether their account is active." :crumbs="['Reporting & Admin', 'Users']" />

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800">{{ session('error') }}</div>@endif

    <div class="mb-3"><input wire:model.live.debounce.300ms="search" placeholder="Search name or email" class="input max-w-sm"></div>
    <p class="mb-3 text-xs text-slate-500">You can change people ranked below you. Super Admin appoints Admins; Admins manage employee accounts.</p>

    <section class="card overflow-x-auto p-0">
        <table class="table-stack min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50"><tr><th class="th">User</th><th class="th">Role</th><th class="th">Status</th><th class="th">Actions</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($users as $u)
                    @php $refusal = $this->refusal($u); $canManage = $refusal === null && auth()->user()->can('users.update'); @endphp
                    <tr wire:key="user-{{ $u->id }}">
                        <td class="td stack-title"><p class="font-medium">{{ $u->name }}</p><p class="text-xs text-slate-500">{{ $u->email }}</p></td>
                        <td class="td" data-label="Role">
                            @if ($canManage)
                                <select wire:change="changeRole({{ $u->id }}, $event.target.value)" class="input w-44" aria-label="Role for {{ $u->name }}">
                                    @foreach ($assignableRoles as $r)<option value="{{ $r->id }}" @selected($u->role_id === $r->id)>{{ $r->name }}</option>@endforeach
                                </select>
                            @else
                                <span class="font-medium text-slate-800">{{ $u->role?->name ?? 'No role' }}</span>
                            @endif
                        </td>
                        <td class="td" data-label="Status"><span @class(['badge', 'bg-green-100 text-green-700' => $u->is_active, 'bg-slate-200 text-slate-600' => ! $u->is_active])>{{ $u->is_active ? 'Active' : 'Deactivated' }}</span></td>
                        <td class="td stack-actions" data-label="Actions">
                            @if ($u->id === auth()->id())
                                <span class="text-xs text-slate-500">This is you</span>
                            @elseif ($canManage)
                                <button wire:click="toggleActive({{ $u->id }})" wire:confirm="{{ $u->is_active ? 'Deactivate this account? They will be unable to sign in.' : 'Reactivate this account?' }}" class="btn">{{ $u->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                            @else
                                <span class="text-xs text-slate-500">Managed by a higher role</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
</div>
