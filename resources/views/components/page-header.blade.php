@props(['title', 'subtitle' => null, 'crumbs' => []])
<div class="mb-5">
    <nav class="mb-2 text-sm text-slate-500">
        <a href="{{ route('dashboard') }}" wire:navigate class="hover:underline">Home</a>
        @foreach ($crumbs as $crumb)
            <span class="mx-1">/</span><span @if ($loop->last) class="font-semibold text-slate-900" aria-current="page" @endif>{{ $crumb }}</span>
        @endforeach
    </nav>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ $title }}</h1>
            @if ($subtitle)<p class="mt-1 text-sm text-slate-600">{{ $subtitle }}</p>@endif
        </div>
        <div class="flex flex-wrap gap-2">{{ $slot }}</div>
    </div>
</div>
