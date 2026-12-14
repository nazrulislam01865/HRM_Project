<x-mail::message>
# Hello {{ $employee->display_name }},

{{ $company }} has assigned you a document to review and sign: **{{ $assignment->title }}** (version {{ $assignment->version }}).

A copy is attached to this email. To accept it, sign in and open **My profile → HR Documents**.

<x-mail::button :url="$loginUrl">
Sign in to review
</x-mail::button>

If you were not expecting this, contact your HR team.
</x-mail::message>
