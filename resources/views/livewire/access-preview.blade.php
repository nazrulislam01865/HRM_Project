<div>
    <x-page-header title="Preview access" subtitle="See what a person can do, whose records they reach and which fields they see. Nothing is changed." :crumbs="['Access and approval', 'Preview access']">
        @can('users.view')<a href="{{ route('users', array_filter(['user' => $user?->id])) }}" wire:navigate class="btn">Employee Access</a>@endcan
    </x-page-header>
    <div class="card mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">@include('livewire.partials.access-pickers')
        <div><label class="label" for="pm">Module</label><select id="pm" wire:model.live="module" class="input"><option value="">All modules</option>@foreach ($modules as $m)<option>{{ $m }}</option>@endforeach</select></div>
        <div><label class="label" for="ps">Search</label><input id="ps" type="search" wire:model.live.debounce.300ms="search" class="input" placeholder="Feature or action"></div></div>
    @if (! $report)
        <div class="card py-10 text-center text-sm text-slate-500">Choose a user to see their access.</div>
    @else
        <p class="mb-3 text-sm text-slate-700"><span>Roles</span>: @forelse ($roles as $name)<span class="badge bg-slate-100 text-slate-800">{{ $name }}</span> @empty<span>No active role</span>@endforelse</p>
        @unless ($user->is_active)<p class="mb-3 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700">This login is switched off, so none of this can be used now.</p>@endunless
        <div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-3">
            <section class="card xl:col-span-2"><h2 class="mb-3 font-semibold text-slate-900">Operations</h2>@include('livewire.partials.access-actions')</section>
            <div class="space-y-5">
                <section class="card"><h2 class="mb-3 font-semibold text-slate-900">Field access</h2>@include('livewire.partials.access-fields', ['rows' => $report->fields()])</section>
                <section class="card"><h2 class="mb-3 font-semibold text-slate-900">Security validation</h2>
                    <ul class="divide-y divide-slate-100 text-sm">@foreach ($report->checks() as $c)<li class="flex items-center justify-between gap-3 py-2"><span><span>{{ $c['item'] }}</span> · <span>{{ $c['action'] }}</span></span><span class="badge {{ $c['allowed'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">{{ $c['allowed'] ? 'Allowed' : 'Restricted' }}</span></li>@endforeach</ul></section>
            </div>
        </div>
    @endif
</div>
