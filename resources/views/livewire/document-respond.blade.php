<div>
    <x-page-header :title="'Respond to '.$employee->display_name" subtitle="Answer the employee's question, revise the document, or withdraw it."
                   :crumbs="['HR Document Library', 'Assignments & Tracking', 'Respond']">
        <x-back-button :back="$back" />
    </x-page-header>

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_26rem]">
        {{-- The document: read-only, or editable when revising --}}
        <section class="card">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-semibold">{{ $doc->title }} (v{{ $doc->version }})</h2>
                    <p class="text-sm text-slate-500">{{ $employee->employee_code }} · {{ collect([$employee->position?->name, $employee->department?->name])->filter()->implode(' • ') }} · assigned {{ $doc->assigned_at->format('j M Y') }}</p>
                </div>
                <span class="pill {{ $doc->stateClasses() }}">{{ $doc->stateLabel() }}</span>
            </div>

            @if ($doc->source === 'text')
                <div x-show="$wire.action === 'revised'" x-cloak wire:ignore
                     x-data="templateEditor({ html: $wire.$entangle('wording'), labels: {}, title: '', company: '' })">
                    <p class="mb-2 text-sm text-slate-600">Edit the wording below. The employee gets version <strong>{{ \App\Services\DocumentService::nextVersion((string) $doc->version) }}</strong> to review and sign again.</p>
                    <div class="overflow-hidden rounded-lg border border-slate-300">
                        <x-editor-toolbar />
                        <div x-ref="editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Revised document wording"
                             @input="sync()" @blur="sync()"
                             class="doc-body editor-area max-h-[40rem] min-h-60 overflow-y-auto bg-white px-5 py-4 text-sm leading-relaxed outline-none"></div>
                    </div>
                </div>
                @error('wording')<p class="error">{{ $message }}</p>@enderror
                <div x-show="$wire.action !== 'revised'" class="doc-body max-h-[40rem] overflow-y-auto rounded-lg border border-slate-200 bg-white px-5 py-4 text-sm">
                    {{ app(\App\Services\DocumentService::class)->bodyHtml((string) $doc->content, (bool) $doc->is_html) }}
                </div>
            @else
                <p class="rounded-md border border-dashed border-slate-300 p-8 text-center text-sm text-slate-600">
                    This document is an uploaded file ({{ $doc->file_name }}).
                    <a href="{{ route('employee-documents.download', $doc) }}" class="text-[var(--brand)] hover:underline">Download it</a>.
                    To change it, withdraw it and assign a corrected template.
                </p>
            @endif
        </section>

        {{-- Conversation and response --}}
        <section class="card h-fit space-y-5">
            @include('livewire.partials.document-thread', ['messages' => $doc->messages, 'viewerIsHr' => true])

            <form wire:submit="submit" class="space-y-4">
                <fieldset>
                    <legend class="mb-2 font-semibold">Your response</legend>
                    <div class="space-y-2 text-sm">
                        @foreach ([
                            'reply' => ['Reply and reopen for signing', 'Answer the question. The document stays as it is and the employee can sign it.'],
                            'revised' => ['Revise the document', 'Change the wording and send the new version for signing.'],
                            'withdrawn' => ['Withdraw the document', 'The employee no longer has to sign it. You can assign a corrected one later.'],
                        ] as $key => [$label, $hint])
                            @continue($key === 'revised' && $doc->source !== 'text')
                            <label @class(['flex cursor-pointer gap-3 rounded-lg border p-3', 'border-[var(--brand)] bg-blue-50' => $action === $key, 'border-slate-200 hover:bg-slate-50' => $action !== $key])>
                                <input type="radio" wire:model.live="action" value="{{ $key }}" class="mt-1">
                                <span><span class="block font-medium text-slate-900">{{ $label }}</span><span class="text-slate-500">{{ $hint }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div>
                    <label class="label" for="respond-message">
                        {{ $action === 'withdrawn' ? 'Reason for withdrawing' : ($action === 'revised' ? 'Note to the employee (optional)' : 'Reply to the employee') }}
                        @unless ($action === 'revised')<span class="text-red-600">*</span>@endunless
                    </label>
                    <textarea id="respond-message" wire:model="note" rows="4" class="input" placeholder="{{ $action === 'revised' ? 'e.g. We updated clause 3 as you asked.' : 'Write your answer…' }}"></textarea>
                    @error('note')<p class="error">{{ $message }}</p>@enderror
                </div>

                <button type="submit" wire:loading.attr="disabled" @class(['w-full py-2.5', 'btn-primary' => $action !== 'withdrawn', 'btn bg-red-600 text-white hover:bg-red-700' => $action === 'withdrawn'])
                        @if ($action === 'withdrawn') wire:confirm="Withdraw “{{ $doc->title }}”? {{ $employee->display_name }} will no longer see it as waiting." @endif>
                    {{ match ($action) { 'revised' => 'Send Revised Document', 'withdrawn' => 'Withdraw Document', default => 'Send Reply & Reopen' } }}
                </button>
            </form>
        </section>
    </div>
</div>
