{{-- Onboarding progress card. Needs: $employee, $steps, $percent. --}}
<section class="card mt-5">
    <h3 class="font-semibold text-slate-900">Onboarding progress</h3>
    <p class="mb-3 mt-1 text-sm text-slate-600">{{ $percent }}% complete · {{ count(array_filter($steps)) }} of {{ count($steps) }} steps · Due {{ $employee->deadline()->format('j M Y') }}</p>
    <progress class="progress mb-3" value="{{ $percent }}" max="100"></progress>
    <ul class="flex gap-2 overflow-x-auto pb-1 text-sm">
        @foreach ($steps as $label => $done)
            <li class="flex min-w-[8.5rem] flex-1 items-center gap-2 border-r border-slate-100 pr-2 last:border-0">
                <input type="checkbox" disabled @checked($done) class="h-4 w-4 rounded border-slate-300" aria-label="{{ $label }}">
                <span @class(['font-medium text-slate-800' => $done, 'text-slate-500' => ! $done])>{{ $label }}</span>
            </li>
        @endforeach
    </ul>
</section>
