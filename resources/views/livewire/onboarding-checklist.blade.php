<div>
    <x-page-header title="Onboarding Checklist" subtitle="Employee onboarding progress" :crumbs="['Master Data Setup', 'Onboarding & profile', 'Onboarding checklist']" />
    <div class="grid gap-4 md:grid-cols-2">
        @forelse ($employees as $employee)
            @php($steps = $employee->onboardingSteps())
            <section class="card" wire:key="chk-{{ $employee->id }}">
                <div class="flex items-start justify-between gap-2">
                    <div><p class="font-semibold">{{ $employee->display_name }} · {{ $employee->employee_code }}</p><p class="text-sm text-slate-600">{{ $employee->profileStatus() }}</p></div>
                    <a href="{{ route('employees.show', $employee) }}" wire:navigate class="btn">View profile</a>
                </div>
                <p class="my-2 text-sm text-slate-600">{{ $employee->onboardingPercent() }}% complete · {{ count(array_filter($steps)) }} of {{ count($steps) }} steps · Due {{ $employee->deadline()->format('j M Y') }}</p>
                <progress class="progress mb-3" value="{{ $employee->onboardingPercent() }}" max="100"></progress>
                <ul class="grid gap-1 text-sm sm:grid-cols-2">
                    @foreach ($steps as $label => $done)<li>{{ $done ? '✔' : '○' }} <span @class(['text-slate-400' => ! $done])>{{ $label }}</span></li>@endforeach
                </ul>
            </section>
        @empty
            <div class="card text-sm text-slate-500">No employees yet.</div>
        @endforelse
    </div>
</div>
