@component('mail::message')
# You're in

{{ $clubName }} has approved your membership request.

@component('mail::panel')
**Player:** {{ $playerName }}<br>
**Club:** {{ $clubName }}<br>
**Membership:** {{ ucfirst($type) }}
@endcomponent

Sign in to see your club, your dues and the tournaments you can enter.

Thanks,<br>
{{ config('app.name') }}
@endcomponent
