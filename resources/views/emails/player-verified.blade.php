@component('mail::message')
# Your identity has been verified

{{ $name }}, ABCIN has verified your identity. Your account is active and your player ID has been issued.

@component('mail::panel')
<div style="font-size: 22px; letter-spacing: 2px; text-align: center; font-weight: bold;">
{{ $playerCode }}
</div>
@endcomponent

This is your permanent ABCIN player ID — you'll need it to enter tournaments and to transfer between clubs.

Thanks,<br>
{{ config('app.name') }}
@endcomponent
