@component('mail::message')
# Verify your ABCIN account

Enter this code to verify your account:

@component('mail::panel')
<div style="font-size: 28px; letter-spacing: 8px; text-align: center; font-weight: bold;">
{{ $code }}
</div>
@endcomponent

This code expires in {{ config('abcin.otp_expires_minutes') }} minutes. If you didn't request this, you can ignore this email.

Thanks,<br>
{{ config('app.name') }}
@endcomponent
