<div>
    <x-page-header title="Access and Approval Overview" subtitle="Who can do what, and which requests need attention." :crumbs="['Access and approval', 'Overview']">
        <a href="{{ route('access-preview') }}" wire:navigate class="btn">Preview access</a>
        @if (auth()->user()->isSuperAdmin())<a href="{{ route('roles', ['new' => 1]) }}" wire:navigate class="btn-primary">Create role</a>@endif
    </x-page-header>
    <div class="mb-5 grid grid-cols-2 gap-3 xl:grid-cols-4">
        @foreach ([['Existing employees', $people, $without.' without roles', route('users')], ['Active roles', $roles, $actions.' operation permissions available', route('roles')], ['Published workflows', $published, $drafts.' awaiting setup', route('approval-rules')], ['Open exceptions', $overdue + $blocked, 'Overdue or blocked requests', route('approval-monitoring')]] as [$label, $n, $hint, $url])
            <a href="{{ $url }}" wire:navigate class="stat p-4 hover:border-[var(--brand)]"><p class="stat-label">{{ $label }}</p><p class="stat-value">{{ $n }}</p><p class="stat-hint">{{ $hint }}</p></a>
        @endforeach
    </div>
    <div class="mb-5 grid gap-5 lg:grid-cols-2">
        <section class="card"><h2 class="mb-2 font-semibold text-slate-900">Configuration checklist</h2>
            <ul class="divide-y divide-slate-100 text-sm">@foreach ([['Roles & Permissions', 'Set what each role can do and see', 'Manage', route('roles')], ['Employee Access', 'Assign roles to existing employees', 'Assign', route('users')], ['Approval Workflows', 'Choose who approves each process', 'Configure', route('approval-rules')], ['Effective access', 'Check the result for one person', 'Preview', route('access-preview')]] as [$l, $d, $b, $url])<li class="flex items-center justify-between gap-3 py-3"><span><span class="block font-medium text-slate-900">{{ $l }}</span><span class="block text-slate-500">{{ $d }}</span></span><a href="{{ $url }}" wire:navigate class="btn">{{ $b }}</a></li>@endforeach</ul></section>
        <section class="card"><h2 class="mb-2 font-semibold text-slate-900">Needs attention</h2>
            <ul class="divide-y divide-slate-100 text-sm">@foreach ([['Employees without roles', $without, route('users', ['status' => 'unassigned'])], ['Overdue approvals', $overdue, route('approval-monitoring', ['status' => 'overdue'])], ['Blocked requests', $blocked, route('approval-monitoring', ['status' => 'blocked'])]] as [$l, $n, $url])<li><a href="{{ $url }}" wire:navigate class="flex items-center justify-between gap-3 py-3 hover:underline"><span class="font-medium text-slate-900">{{ $l }}</span><span class="badge {{ $n ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }}">{{ $n }}</span></a></li>@endforeach</ul></section>
    </div>
    <section class="card overflow-x-auto p-0"><h2 class="px-5 py-3 font-semibold text-slate-900">Recent activity</h2>
        <table class="table-stack w-full text-sm"><thead class="bg-slate-50"><tr><th class="th">When</th><th class="th">Who</th><th class="th">What</th><th class="th">Record</th></tr></thead>
            <tbody class="divide-y divide-slate-100">@forelse ($recent as $r)<tr><td class="td whitespace-nowrap" data-label="When">{{ $r->created_at->format('d M Y, H:i') }}</td><td class="td" data-label="Who">{{ $r->actor_name }}</td><td class="td stack-title font-medium text-slate-900">{{ $r->event }}</td><td class="td" data-label="Record">{{ $r->record_label }}</td></tr>@empty<tr><td colspan="4" class="td text-center text-slate-500">Nothing yet.</td></tr>@endforelse</tbody></table></section>
</div>
