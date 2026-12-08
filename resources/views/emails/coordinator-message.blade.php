@component('mail::message')
Hi {{ $coordinator->name }},

{{ $body }}

Thanks,<br>
{{ config('app.name') }}
@endcomponent
