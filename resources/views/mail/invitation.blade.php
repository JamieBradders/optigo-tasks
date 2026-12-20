<x-mail::message>
# You have been invited to {{ $projectName }}

You have been invited to join **{{ $projectName }}** on {{ config('app.name') }}.

<x-mail::button :url="$url">
Accept invitation
</x-mail::button>

This invitation expires on {{ $expiresAt->toFormattedDayDateString() }}. If you were not expecting it, you can ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
