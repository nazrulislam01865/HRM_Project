<x-mail::message>
# Hello {{ $employee->display_name }},

{{ $company }} has assigned you a document to review and {{ $assignment->requires_signature ? 'sign' : 'accept' }}: **{{ $assignment->title }}** (version {{ $assignment->version }}).

A copy is attached to this email.@if ($assignment->due_at) Please complete it by **{{ $assignment->due_at->format('j M Y') }}**.@endif The button below opens it directly (sign in first if asked).

<x-mail::button :url="$loginUrl">
Review &amp; {{ $assignment->requires_signature ? 'Sign' : 'Accept' }}
</x-mail::button>

If you were not expecting this, contact your HR team.
</x-mail::message>
