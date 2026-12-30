<div>
    <x-page-header title="Check in and out" subtitle="Times are taken from the server, not from your device." :crumbs="['Attendance', 'Check in and out']" />
    @include('livewire.leave.flash')

    @if (! $me)
        <p class="card text-sm text-slate-600">Your login has no employee record, so there is no attendance to record.</p>
    @else
        <div class="grid gap-4 lg:grid-cols-3">
            <section class="card p-6 lg:col-span-2">
                <p class="text-sm text-slate-600">{{ \Carbon\Carbon::parse($date)->format('l, d M Y') }}</p>
                {{-- Counts on from what the server worked out, using the elapsed time so a sleeping phone stays right. --}}
                <p class="my-4 text-center text-5xl font-bold tabular-nums text-slate-900" role="timer" aria-label="Net work time" data-no-translate wire:key="clock-{{ $events->count() }}-{{ $worked }}"
                   x-data="{ base: {{ $worked }}, since: Date.now(), now: Date.now(), timer: null, init() { if ({{ $running ? 'true' : 'false' }}) this.timer = setInterval(() => this.now = Date.now(), 1000) }, destroy() { clearInterval(this.timer) },
                       get text() { const s = this.base + Math.floor((this.now - this.since) / 1000); return [s / 3600, s / 60 % 60, s % 60].map(n => String(Math.floor(n)).padStart(2, '0')).join(':') } }"
                   x-text="text">{{ gmdate('H:i:s', $worked) }}</p>
                <p class="mb-5 text-center text-sm text-slate-600">
                    @switch($state)
                        @case(null)<span>Not checked in yet</span>@break
                        @case('break')<span>On a break</span>@break
                        @case('out')<span>Checked out. See you next time.</span>@break
                        @default<span>Working</span>
                    @endswitch
                </p>
                @can('my_attendance.create')
                    @if ($events->isEmpty() && count($modes) > 1)
                        <fieldset class="mb-4 flex flex-wrap justify-center gap-4 text-sm"><legend class="sr-only">Working from</legend>
                            @foreach ($modes as $m)<label class="flex items-center gap-2"><input type="radio" name="mode" value="{{ $m }}" wire:model="mode"> <span>{{ $m === 'remote' ? 'Working from home' : 'Working at the office' }}</span></label>@endforeach
                        </fieldset>
                    @endif
                    <div class="flex flex-wrap justify-center gap-3">
                        @if ($refusal && $modes === ['office'])<p class="rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900">{{ $refusal }}</p>@else
                        @if (in_array('in', $allowed))<button type="button" wire:click="punch('in')" wire:loading.attr="disabled" class="btn-primary min-w-36 py-3">Check in</button>@endif
                        @if (in_array('break', $allowed))<button type="button" wire:click="punch('break')" wire:loading.attr="disabled" class="btn min-w-36 py-3">Take a break</button>@endif
                        @if (in_array('resume', $allowed))<button type="button" wire:click="punch('resume')" wire:loading.attr="disabled" class="btn-primary min-w-36 py-3">Resume work</button>@endif
                        @if (in_array('out', $allowed))<button type="button" wire:click="punch('out')" wire:confirm="Check out for today? You cannot check in again until tomorrow." wire:loading.attr="disabled" class="btn min-w-36 py-3">Check out</button>@endif
                        @endif
                    </div>
                    @error('punch')<p class="error text-center">{{ $message }}</p>@enderror
                @endcan
            </section>
            <section class="card p-5 text-sm">
                <h2 class="mb-3 font-semibold text-slate-900">Today's shift</h2>
                <p>{{ $schedule->name }}</p>
                <p class="text-slate-600">{{ $schedule->start_time }} to {{ $schedule->end_time }}</p>
                @if ($location)<p class="mt-3">{{ $location->name }}</p><p class="text-slate-600">{{ \App\Models\AttendanceLocation::METHODS[$location->method] }}</p>@endif
                @if ($rule)
                    <p class="mt-3">{{ $rule->policy->name }}</p>
                    <p class="text-slate-600">{{ $rule->policy->late_grace_minutes }} min late grace · {{ $rule->policy->early_grace_minutes }} min early grace</p>
                @else
                    <p class="mt-3 text-slate-600">No attendance policy applies to you. Your punches are kept, but nobody marks you absent.</p>
                @endif
                <h2 class="mb-2 mt-5 font-semibold text-slate-900">Today's punches</h2>
                @forelse ($events as $e)
                    <p class="flex justify-between gap-3 border-t border-slate-100 py-1.5" wire:key="e-{{ $e->id }}"><span>{{ \App\Models\AttendanceEvent::KINDS[$e->kind] }}</span><span class="tabular-nums text-slate-600">{{ $e->at->copy()->setTimezone($schedule->timezone)->format('H:i:s') }} · <span>{{ $e->place() }}</span></span></p>
                @empty
                    <p class="text-slate-500">Nothing recorded yet.</p>
                @endforelse
                <a href="{{ route('attendance.history') }}" wire:navigate class="mt-4 inline-block text-[var(--brand)] hover:underline">My attendance history</a>
            </section>
        </div>
    @endif
</div>
