<x-mail::message>
# Hello {{ $employee->display_name }},

@if ($kind === 'withdrawn')
{{ $company }} HR has withdrawn **{{ $assignment->title }}**. You don't need to sign it.
@elseif ($kind === 'revised')
{{ $company }} HR has revised **{{ $assignment->title }}** (now version {{ $assignment->version }}) after your comments. Please review the updated document.
@else
{{ $company }} HR has replied to your question about **{{ $assignment->title }}**. The document is open for you to {{ $assignment->requires_signature ? 'sign' : 'accept' }} again.
@endif

@if (trim($text) !== '')
<x-mail::panel>
{{ $text }}
</x-mail::panel>
@endif

@unless ($kind === 'withdrawn')
<x-mail::button :url="$url">
Open the document
</x-mail::button>
@endunless
</x-mail::message>
