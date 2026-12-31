<div>
    <x-page-header title="Role dashboard" :crumbs="['Workspace', 'Role dashboard']" />

    {{-- Who am I here --}}
    <section class="card mb-4 flex flex-wrap items-center gap-4">
        @if ($me?->photo_path)
            <img src="{{ route('employees.photo', $me) }}" alt="" class="h-16 w-16 rounded-full object-cover">
        @else
            <span class="flex h-16 w-16 items-center justify-center rounded-full bg-brand text-2xl font-bold text-white">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
        @endif
        <div class="min-w-52 flex-1">
            <p class="text-lg font-semibold">{{ auth()->user()->name }}</p>
            <p class="text-sm text-slate-600">
                <span class="badge bg-blue-100 text-blue-700">{{ auth()->user()->activeRoles()->pluck('name')->implode(', ') ?: 'No role' }}</span>
                @if ($me) {{ $me->position?->name }} · {{ $me->department?->name }} @endif
            </p>
            @if ($me)
                <p class="text-xs text-slate-500">{{ $me->employee_code }} · {{ $me->office_city }}, {{ $me->work_country }}@if ($me->manager) · Reports to {{ $me->manager->display_name }}@endif</p>
            @endif
        </div>
        @if ($me)
            <div class="w-full sm:w-64">
                <p class="mb-1 text-xs text-slate-500">Profile {{ $percent }}% complete @if ($deadline) · due {{ $deadline->format('j M Y') }} @endif</p>
                <progress class="progress" value="{{ $percent }}" max="100"></progress>
            </div>
        @endif
    </section>

    {{-- HR / manager numbers: only for people whose role allows them --}}
    @if ($employees !== null || $awaitingReview !== null || $unsigned !== null)
        <div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @if ($teamSize > 0 && $employees !== null)
                <a href="{{ route('employees', ['circle' => 'team']) }}" wire:navigate class="card block hover:border-brand"><p class="text-sm text-slate-500">My team</p><p class="text-3xl font-bold">{{ $teamSize }}</p></a>
            @elseif ($employees !== null)
                <a href="{{ route('employees') }}" wire:navigate class="card block hover:border-brand"><p class="text-sm text-slate-500">Employees</p><p class="text-3xl font-bold">{{ $employees }}</p></a>
            @endif
            @if ($awaitingReview !== null)
                <a href="{{ route('profile-changes') }}" wire:navigate class="card block hover:border-brand"><p class="text-sm text-slate-500">{{ $decides ? 'Profile changes awaiting review' : 'Team profile changes with HR' }}</p><p class="text-3xl font-bold">{{ $awaitingReview }}</p></a>
            @endif
            @if ($unsigned !== null)
                <a href="{{ auth()->user()->can('templates.view') ? route('documents') : route('documents.tracking') }}" wire:navigate class="card block hover:border-brand"><p class="text-sm text-slate-500">{{ $teamDocs ? 'Team documents awaiting signature' : 'Documents awaiting signature' }}</p><p class="text-3xl font-bold">{{ $unsigned }}</p></a>
            @endif
        </div>
    @endif

    @if ($me)
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <section class="card">
                <h2 class="mb-3 font-semibold">My tasks</h2>
                @if (count($tasks) === 0)
                    <p class="text-sm text-green-700">You're all caught up. Nothing is waiting on you.</p>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($tasks as $task)
                            <li class="flex items-center justify-between gap-2 py-2 text-sm">
                                <span>{{ $task['label'] }}</span>
                                <a href="{{ $task['url'] }}" wire:navigate class="btn">Do this</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($receivesDocs)
            <section class="card">
                <h2 class="mb-3 font-semibold">Documents waiting for you</h2>
                @forelse ($pendingDocs as $doc)
                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 py-2 text-sm last:border-0">
                        <div class="min-w-0"><p class="truncate font-medium">{{ $doc->title }}</p><p class="text-xs text-slate-500">v{{ $doc->version }} · sent {{ $doc->assigned_at->diffForHumans() }}</p></div>
                        <a href="{{ route('my-documents.review', $doc) }}" wire:navigate class="btn-primary whitespace-nowrap">Review &amp; {{ strtolower($doc->verb()) }}</a>
                    </div>
                @empty
                    <p class="text-sm text-slate-600">No documents are waiting for you.</p>
                @endforelse
                <p class="mt-3 text-xs"><a href="{{ route('employees.show', ['employee' => $me, 'tab' => 'hrdocs']) }}" wire:navigate class="text-brand underline">All my HR documents</a></p>
            </section>
            @endif

            <section class="card">
                <h2 class="mb-3 font-semibold">Recent updates</h2>
                @forelse ($notifications as $n)
                    <div class="border-b border-slate-100 py-2 text-sm last:border-0">
                        <p class="{{ $n->read_at ? '' : 'font-semibold' }}">{{ $n->data['title'] ?? 'Notification' }}</p>
                        <p class="text-xs text-slate-500">{{ $n->data['body'] ?? '' }} · {{ $n->created_at->diffForHumans() }}</p>
                    </div>
                @empty
                    <p class="text-sm text-slate-600">No updates yet.</p>
                @endforelse
                <p class="mt-3 text-xs"><a href="{{ route('notifications') }}" wire:navigate class="text-brand underline">All notifications</a></p>
            </section>

            <section class="card">
                <h2 class="mb-3 font-semibold">My change requests</h2>
                @forelse ($requests as $r)
                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 py-2 text-sm last:border-0">
                        <span class="truncate">{{ $r->reason }}</span>
                        <span @class(['badge', 'bg-amber-100 text-amber-700' => $r->status === 'pending', 'bg-green-100 text-green-700' => in_array($r->status, ['approved', 'partial']), 'bg-red-100 text-red-700' => $r->status === 'rejected'])>{{ ucfirst($r->status) }}</span>
                    </div>
                @empty
                    <p class="text-sm text-slate-600">You haven't asked HR to change anything.</p>
                @endforelse
            </section>
        </div>
    @else
        <p class="card text-sm text-slate-600">No employee record is linked to your account, so there is no personal work to show.</p>
    @endif
</div>
