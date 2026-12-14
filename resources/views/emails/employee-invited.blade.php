<x-mail::message>
# Welcome to {{ $company }}, {{ $employee->display_name }}!

Your HR account has been created. Use these details to sign in:

<x-mail::table>
| | |
|:--|:--|
| Email | **{{ $employee->work_email }}** |
| Temporary password | **{{ $temporaryPassword }}** |
</x-mail::table>

<x-mail::button :url="$loginUrl">
Sign in
</x-mail::button>

Please change your password after signing in (Account and security), then complete your profile. Your profile is due within {{ $employee->profile_deadline_days }} days.
</x-mail::message>
