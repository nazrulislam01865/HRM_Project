<div>
    <x-page-header title="My Profile" :crumbs="['Workspace', 'My profile']" />
    <section class="card w-full">
        <h2 class="font-semibold">{{ auth()->user()->name }}</h2>
        <p class="text-sm text-slate-600">{{ auth()->user()->email }} · {{ auth()->user()->activeRoles()->pluck('name')->implode(', ') ?: 'No role' }}</p>
        <p class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">No employee record is linked to your account yet, so there is no onboarding profile to show. Ask HR to link your account to an employee record.</p>
        <div class="mt-4 flex gap-2">
            <a href="{{ route('account') }}" wire:navigate class="btn-primary">Account and security</a>
            @can('directory.view')<a href="{{ route('employees') }}" wire:navigate class="btn">Employee directory</a>@endcan
        </div>
    </section>
</div>
