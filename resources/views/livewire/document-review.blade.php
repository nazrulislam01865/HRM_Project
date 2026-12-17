@php
    $state = $doc->state();
    $verb = $doc->verb();
    $company = $employee->company?->name ?? '';
    $headerPill = match ($state) {
        'completed' => [($doc->requires_signature ? 'Signed' : 'Accepted').' • '.$doc->accepted_at->format('j M Y'), 'bg-green-50 text-green-700 ring-green-200'],
        'overdue' => ['Overdue • Was due '.$doc->due_at->format('j M Y'), 'bg-red-50 text-red-700 ring-red-200'],
        'declined' => ['Clarification Requested', 'bg-purple-50 text-purple-700 ring-purple-200'],
        'revoked' => ['Revoked by HR', 'bg-slate-100 text-slate-600 ring-slate-200'],
        'draft' => ['Draft (not sent)', 'bg-slate-100 text-slate-600 ring-slate-200'],
        'scheduled' => ['Waiting for '.$doc->waitingFor().' (not sent)', 'bg-sky-50 text-sky-700 ring-sky-200'],
        default => ['Action Required'.($doc->due_at ? ' • Due '.$doc->due_at->format('j M Y') : ''), 'bg-amber-50 text-amber-700 ring-amber-200'],
    };
@endphp
<div x-data="{ zoom: 100, name: $wire.$entangle('signatureName'), method: $wire.$entangle('method'), full() { const el = $refs.viewer; document.fullscreenElement ? document.exitFullscreen() : el.requestFullscreen?.() } }">
    <nav class="mb-2 text-sm text-slate-500">
        <a href="{{ route('dashboard') }}" wire:navigate class="hover:underline">Home</a>
        <span class="mx-1">/</span><a href="{{ route('employees.show', $employee) }}" wire:navigate class="hover:underline">{{ $isOwner ? 'My Profile' : $employee->display_name }}</a>
        <span class="mx-1">/</span><a href="{{ route('employees.show', ['employee' => $employee->id, 'tab' => 'hrdocs']) }}" wire:navigate class="hover:underline">HR Documents</a>
        <span class="mx-1">/</span><span class="font-semibold text-slate-900" aria-current="page">{{ $canSign ? 'Review & '.$verb : 'View' }}</span>
    </nav>
    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-2xl font-bold text-slate-900">{{ $doc->title }} (v{{ $doc->version }})</h1>
            <span class="pill {{ $headerPill[1] }}">{{ $headerPill[0] }}</span>
        </div>
        <div class="flex gap-2">
            <a href="{{ $back[1] }}" wire:navigate class="btn">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                {{ $back[0] }}
            </a>
            <a href="{{ route('employee-documents.download', $doc) }}" class="btn">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v11m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                Download PDF
            </a>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        {{-- Viewer --}}
        <section class="card overflow-hidden p-0">
            <h2 class="border-b border-slate-200 px-5 py-4 text-lg font-semibold">Document Viewer &amp; Review</h2>
            <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-5 py-2.5 text-sm text-slate-600">
                <span class="min-w-0 flex-1 truncate">{{ $doc->title }} (v{{ $doc->version }}) • Page 1 of 1</span>
                <div class="inline-flex items-center rounded-md border border-slate-300">
                    <button type="button" x-on:click="zoom = Math.max(50, zoom - 10)" class="px-2 py-1 hover:bg-slate-50" aria-label="Zoom out">−</button>
                    <span class="w-12 text-center" x-text="zoom + '%'"></span>
                    <button type="button" x-on:click="zoom = Math.min(200, zoom + 10)" class="px-2 py-1 hover:bg-slate-50" aria-label="Zoom in">+</button>
                </div>
                <button type="button" x-on:click="printElement($refs.page, @js($doc->title))" class="btn px-2 py-1" aria-label="Print" title="Print" @disabled($doc->source !== 'text')>
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2M6 14h12v7H6z"/></svg>
                </button>
                <button type="button" x-on:click="full()" class="inline-flex items-center gap-1 px-1 hover:text-slate-900">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5"/></svg>
                    Full Screen
                </button>
            </div>
            <div x-ref="viewer" class="max-h-[52rem] overflow-auto bg-slate-100 p-6">
                @if ($doc->source === 'text')
                    <div :style="`zoom: ${zoom / 100}`">
                        <div class="doc-page min-h-0" x-ref="page">
                            <x-doc.head :company="$doc->employee->company" :title="$doc->title" />

                            <div class="doc-body">{{ $body }}</div>

                            <div class="mt-10 text-sm">
                                <p class="font-bold">ACCEPTED AND AGREED:</p>
                                <p>Employee {{ $doc->requires_signature ? 'Signature' : 'Acknowledgment' }}:</p>
                                <div class="my-1 flex h-16 w-64 items-end border-b border-dashed border-slate-400">
                                    @if ($state === 'completed')
                                        @if ($doc->signature_path)
                                            <img src="{{ route('employee-documents.signature', $doc) }}" alt="Signature" class="max-h-14">
                                        @else
                                            <span class="sig-script text-3xl text-blue-900">{{ $doc->signature_name }}</span>
                                        @endif
                                    @elseif ($canSign && $doc->requires_signature)
                                        <span x-show="method === 'typed'" class="sig-script text-3xl text-blue-900" x-text="name"></span>
                                        @if ($imagePreview)<img x-show="method === 'upload'" src="{{ $imagePreview }}" alt="Signature preview" class="max-h-14">@endif
                                    @endif
                                </div>
                                <p>{{ $employee->display_name }}</p>
                                <p>Date: {{ $state === 'completed' ? $doc->accepted_at->format('j M Y') : ($canSign ? now()->format('j M Y') : '________________') }}</p>
                            </div>
                            @if ($doc->footer)<x-doc.foot :footer="$doc->footer" />@endif
                        </div>
                    </div>
                @elseif (str_ends_with(strtolower((string) $doc->file_name), '.pdf'))
                    <iframe src="{{ route('employee-documents.download', $doc) }}?inline=1" class="h-[44rem] w-full rounded-md border border-slate-300 bg-white" title="{{ $doc->title }}"></iframe>
                @else
                    <p class="rounded-md border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-600">{{ $doc->file_name }} can't be shown here. Use <strong>Download PDF</strong> to open it, then come back to {{ strtolower($verb) }}.</p>
                @endif
            </div>
        </section>

        {{-- Details and signing --}}
        <section class="card h-fit p-0">
            <h2 class="border-b border-slate-200 px-5 py-4 text-lg font-semibold">Review, Comment &amp; {{ $doc->requires_signature ? 'Digital Signature' : 'Acknowledgment' }}</h2>
            <div class="space-y-6 px-5 py-5">
                <div>
                    <h3 class="mb-3 font-semibold">Document Details</h3>
                    <dl class="grid gap-4 text-sm sm:grid-cols-2">
                        <div><dt class="text-slate-500">Assigned By</dt><dd class="font-medium">{{ $doc->assigner?->name ?? 'HR' }}</dd></div>
                        <div><dt class="text-slate-500">Assigned On</dt><dd class="font-medium">{{ $doc->assigned_at->format('j M Y') }}</dd></div>
                        <div><dt class="text-slate-500">Status</dt><dd><span class="pill {{ $doc->stateClasses() }}">{{ $isOwner ? $doc->employeeLabel() : $doc->stateLabel() }}</span></dd></div>
                        <div><dt class="text-slate-500">{{ $doc->requires_signature ? 'Signer' : 'Recipient' }}</dt><dd class="flex flex-wrap items-center gap-2 font-medium">{{ $employee->display_name }} <span class="pill bg-blue-50 text-blue-700 ring-blue-200">Primary {{ $doc->requires_signature ? 'Signer' : 'Recipient' }}</span></dd></div>
                        @if ($doc->due_at)<div><dt class="text-slate-500">Due Date</dt><dd @class(['font-medium', 'text-red-600' => $state === 'overdue'])>{{ $doc->due_at->format('j M Y') }}</dd></div>@endif
                        <div><dt class="text-slate-500">Category</dt><dd class="font-medium">{{ $doc->category() }}</dd></div>
                    </dl>
                </div>

                @if ($doc->messages->isNotEmpty())
                    @include('livewire.partials.document-thread', ['messages' => $doc->messages, 'viewerIsHr' => ! $isOwner])
                @endif

                @if ($state === 'completed')
                    <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800">
                        <p class="font-semibold">{{ $doc->requires_signature ? 'Signed electronically' : 'Accepted' }}</p>
                        <p>{{ $doc->signature_name }} · {{ $doc->accepted_at->format('j M Y, h:i A') }}{{ $doc->signature_method === 'upload' ? ' · uploaded signature' : ($doc->signature_method === 'typed' ? ' · typed name' : '') }}</p>
                        @if ($doc->employee_comment)<p class="mt-2 text-green-900">Comment: {{ $doc->employee_comment }}</p>@endif
                    </div>
                @elseif (! $canSign)
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                        @if ($state === 'declined')
                            <p class="font-semibold text-purple-700">{{ $doc->responseLabel() }} since {{ $doc->declined_at->format('j M Y') }}</p>
                            <p class="mt-1">The employee is waiting for HR.</p>
                            @can('documents.manage')
                                <a href="{{ route('documents.respond', ['employeeDocument' => $doc, 'from' => 'tracking']) }}" wire:navigate class="btn-primary mt-3">Respond to employee</a>
                            @endcan
                        @elseif ($state === 'scheduled')
                            <p>Not sent yet. {{ $doc->waitingFor() === 'login' ? 'It goes out when HR invites '.$employee->display_name.' to the portal.' : 'It goes out automatically once HR has checked '.$employee->display_name.'’s submitted profile.' }}</p>
                        @elseif (in_array($state, ['revoked', 'draft'], true))
                            <p>This document is not open for signing.</p>
                        @else
                            <p>Waiting for {{ $employee->display_name }} to {{ strtolower($verb) }}.@if ($doc->reminded_at) Last reminded {{ $doc->reminded_at->format('j M Y') }}.@endif</p>
                        @endif
                    </div>
                @else
                    @if ($state === 'declined')
                        <div class="rounded-lg border border-purple-200 bg-purple-50 p-4 text-sm text-purple-800">
                            {{ $doc->response_type === 'decline' ? 'You declined this document' : 'You asked HR a question' }} on {{ $doc->declined_at->format('j M Y') }}. HR will reply, revise or withdraw it, and you'll be notified. You can still {{ strtolower($verb) }} it now if you've changed your mind.
                        </div>
                    @endif

                    @if ($doc->requires_signature)
                        <div>
                            <h3 class="mb-2 font-semibold">Digital Signature Method</h3>
                            <div class="grid grid-cols-2 rounded-lg border border-slate-200 p-1 text-sm" role="tablist">
                                <button type="button" role="tab" x-on:click="method = 'typed'" :class="method === 'typed' ? 'bg-brand text-white' : 'text-slate-600 hover:bg-slate-50'" class="inline-flex items-center justify-center gap-2 rounded-md py-2 font-medium">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M5 6h14M12 6v13"/></svg> Type Name
                                </button>
                                <button type="button" role="tab" x-on:click="method = 'upload'" :class="method === 'upload' ? 'bg-brand text-white' : 'text-slate-600 hover:bg-slate-50'" class="inline-flex items-center justify-center gap-2 rounded-md py-2 font-medium">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7 9m5-5l5 5M4 16v3a2 2 0 002 2h12a2 2 0 002-2v-3"/></svg> Upload Signature
                                </button>
                            </div>
                        </div>

                        <div x-show="method === 'typed'">
                            <label class="label" for="sig-name">Type Full Name for Signature</label>
                            <input id="sig-name" x-model="name" class="input" autocomplete="name">
                            @error('signatureName')<p class="error">{{ $message }}</p>@enderror
                            <div class="mt-3 rounded-lg border border-dashed border-slate-300 px-4 py-4 text-center">
                                <span class="sig-script text-4xl text-blue-900" x-text="name || ' '"></span>
                            </div>
                            <div class="mt-1 flex justify-between text-xs text-slate-500">
                                <span>Font Style: Classic Script</span>
                                <span x-text="name.trim() ? 'Status: Ready to apply' : 'Status: Type your name'"></span>
                            </div>
                        </div>

                        <div x-show="method === 'upload'" x-cloak>
                            <label class="label">Signature image (PNG or JPG, max 2 MB)</label>
                            <x-file-upload wire-model="signatureImage" :selected="$signatureImage" accept="image/png,image/jpeg" hint="A photo or scan of your handwritten signature on a plain background" />
                            @if ($imagePreview)
                                <div class="mt-3 flex justify-center rounded-lg border border-dashed border-slate-300 p-3"><img src="{{ $imagePreview }}" alt="Signature preview" class="max-h-20"></div>
                            @endif
                        </div>
                    @endif

                    <div>
                        <label class="label" for="sig-comment">Employee Comments / Remarks <span class="font-normal text-slate-500">(optional when signing; required to ask a question or decline)</span></label>
                        <textarea id="sig-comment" wire:model="comment" rows="3" class="input" placeholder="Anything you'd like HR to know"></textarea>
                        @error('comment')<p class="error">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <h3 class="mb-2 font-semibold">Acceptance &amp; Timestamp Confirmation</h3>
                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="confirm" class="mt-0.5"> I have read, understood, and electronically accept the terms of this document.</label>
                        @error('confirm')<p class="error">{{ $message }}</p>@enderror
                        <p class="mt-2 flex items-center gap-2 rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-600">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                            Acceptance Date &amp; Time: {{ now()->format('j M Y, h:i A') }} (Auto-recorded upon submission)
                        </p>
                    </div>

                    <div class="space-y-2">
                        <button type="button" wire:click="accept" wire:loading.attr="disabled" class="btn-primary w-full py-2.5">{{ $doc->requires_signature ? 'Accept & Sign Document' : 'Accept Document' }}</button>
                        @unless ($state === 'declined')
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" wire:click="decline('clarification')" wire:loading.attr="disabled" class="btn w-full py-2.5" title="Ask HR a question before you sign">Ask HR a Question</button>
                                <button type="button" wire:click="decline('decline')" wire:loading.attr="disabled" wire:confirm="Decline this document? HR will be told and can reply, revise or withdraw it." class="btn w-full py-2.5 text-red-700">Decline to {{ $verb }}</button>
                            </div>
                        @endunless
                    </div>
                @endif
            </div>
        </section>
    </div>
</div>
