<div>
    <x-page-header title="Sent emails" subtitle="Every email the system has sent: invitations and document assignments." :crumbs="['Reporting & Admin', 'Sent emails']" />

    @if ($mailer === 'log' || $mailer === 'array')
        <div class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Mail is currently set to <strong>{{ $mailer }}</strong>, so emails are recorded here but not delivered to a real inbox.
            To deliver them, set <code>MAIL_MAILER=smtp</code> and your mail server details in the <code>.env</code> file.
        </div>
    @endif

    <section class="card overflow-x-auto p-0">
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50"><tr><th class="th">Sent</th><th class="th">To</th><th class="th">Subject</th><th class="th">Attachments</th><th class="th">Actions</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($emails as $mail)
                    <tr wire:key="mail-{{ $mail->id }}">
                        <td class="td whitespace-nowrap text-slate-600">{{ $mail->sent_at->format('d M Y, H:i') }}</td>
                        <td class="td">{{ $mail->to_address }}</td>
                        <td class="td font-medium">{{ $mail->subject }}</td>
                        <td class="td text-slate-600">{{ $mail->attachments ? implode(', ', $mail->attachments) : '—' }}</td>
                        <td class="td"><button wire:click="open({{ $mail->id }})" class="btn">{{ $openId === $mail->id ? 'Hide' : 'View' }}</button></td>
                    </tr>
                    @if ($openId === $mail->id)
                        <tr wire:key="mail-body-{{ $mail->id }}"><td colspan="5" class="bg-slate-50 p-4">
                            @if ($showsText)
                            {{-- Scripts stay blocked, but links (e.g. "Sign in") open in a new tab as they would from a mail app. --}}
                            <iframe srcdoc="{{ '<base target="_blank">'.$mail->html }}" sandbox="allow-popups allow-popups-to-escape-sandbox"class="h-96 w-full rounded-md border border-slate-300 bg-white" title="Email preview"></iframe>
                            @else<p class=\"text-sm text-slate-600\">Only a Super Administrator can read the text, because invitations hold a temporary password.</p>@endif
                        </td></tr>
                    @endif
                @empty
                    <tr><td colspan="5" class="td py-6 text-center text-slate-500">No emails sent yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</div>
