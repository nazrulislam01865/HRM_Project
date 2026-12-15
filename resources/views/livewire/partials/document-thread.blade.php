{{-- Employee ↔ HR conversation about one assigned document. --}}
<div>
    <h3 class="mb-2 font-semibold">{{ ($viewerIsHr ?? false) ? 'Conversation with the employee' : 'Conversation with HR' }}</h3>
    <ol class="space-y-2">
        @foreach ($messages as $message)
            @php $hr = $message->author === 'hr'; @endphp
            <li @class(['rounded-lg border p-3 text-sm', 'border-blue-200 bg-blue-50' => $hr, 'border-purple-200 bg-purple-50' => ! $hr])>
                <p class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <span @class(['font-semibold', 'text-blue-800' => $hr, 'text-purple-800' => ! $hr])>
                        {{ $hr ? ($message->user?->name ?? 'HR') : ($message->user?->name ?? 'Employee') }} · {{ $message->label() }}
                    </span>
                    <span class="text-slate-500">{{ $message->created_at->format('j M Y, h:i A') }}</span>
                </p>
                @if ($message->body !== '')<p class="mt-1 whitespace-pre-line text-slate-800">{{ $message->body }}</p>@endif
            </li>
        @endforeach
    </ol>
</div>
