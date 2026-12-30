<div>
    <x-page-header title="Access preview" subtitle="Check what someone can open, whose data they reach and which fields they see. Nothing is changed." :crumbs="['Settings', 'Access preview']" />

    <div class="card mb-5 grid gap-4 p-5 sm:grid-cols-2">
        <div><label class="label" for="ap-u">See the system as</label>
            <select id="ap-u" wire:model.live="userId" class="input"><option value="">Choose a person…</option>@foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>@endforeach</select></div>
        <div><label class="label" for="ap-e">Opening the profile of</label>
            <select id="ap-e" wire:model.live="employeeId" class="input" @disabled(! $user)><option value="">Choose an employee…</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->employee_code }})</option>@endforeach</select></div>
    </div>

    @if (! $user)
        <div class="card py-10 text-center text-sm text-slate-500">Choose a person to see their access.</div>
    @else
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
            <div class="space-y-5 lg:col-span-2">
                @foreach ($modules as $module)
                    <section class="card overflow-x-auto p-0" wire:key="apm-{{ $loop->index }}">
                        <h2 class="px-5 py-3 font-semibold text-slate-900">{{ $module['label'] }}</h2>
                        <table class="stack-table w-full text-sm">
                            <thead class="bg-slate-50"><tr><th class="th">Screen</th><th class="th">Can do</th><th class="th">Whose data</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($module['rows'] as $row)
                                    <tr><td class="td stack-title font-medium text-slate-900">{{ $row['label'] }}</td><td class="td" data-label="Can do">{{ implode(', ', $row['actions']) }}</td>
                                        <td class="td" data-label="Whose data">@if ($row['scope']){{ $row['scope'] }}<span class="block text-xs text-slate-500">{{ $row['reach'] }} employees</span>@else — @endif</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </section>
                @endforeach
            </div>
            <aside class="space-y-5 text-sm">
                <section class="card p-5">
                    <h2 class="mb-2 font-semibold text-slate-900">Roles</h2>
                    @forelse ($roles as $role)<span class="badge bg-slate-100 text-slate-800">{{ $role->name }}</span> @empty<p class="text-slate-500">No active role.</p>@endforelse
                    @unless ($user->is_active)<p class="mt-2 text-red-700">This login is switched off, so none of this can be used now.</p>@endunless
                </section>
                @if ($employee)
                    <section class="card p-5">
                        <h2 class="mb-2 font-semibold text-slate-900">Profile of {{ $employee->display_name }}</h2>
                        @if (! $opens)
                            <p class="text-slate-700">Cannot open this profile.</p>
                        @else
                            <ul class="space-y-1.5">
                                <li class="flex justify-between gap-3"><span>Basic information</span><span class="font-medium text-green-800">Shown</span></li>
                                @foreach ($fields as $f)
                                    <li class="flex justify-between gap-3"><span>{{ $f['label'] }}</span><span @class(['font-medium', 'text-green-800' => $f['sees'], 'text-slate-500' => ! $f['sees']])>{{ $f['sees'] ? 'Shown' : 'Hidden' }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endif
                @if ($approvers->isNotEmpty())
                    <section class="card p-5">
                        <h2 class="mb-2 font-semibold text-slate-900">Who approves their requests</h2>
                        @foreach ($approvers as $a)
                            <p class="font-medium text-slate-800">{{ $a['label'] }}</p>
                            <ol class="mb-3 list-decimal pl-5 text-slate-600">@foreach ($a['steps'] as $s)<li>{{ $s['who'] }}</li>@endforeach</ol>
                        @endforeach
                    </section>
                @endif
            </aside>
        </div>
    @endif
</div>
