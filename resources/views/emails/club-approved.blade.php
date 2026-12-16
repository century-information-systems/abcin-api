@component('mail::message')
# {{ $name }} is now active

Your club's registration has been approved. You can sign in and start adding members, paying dues and entering tournaments.

@component('mail::panel')
**Club:** {{ $name }}<br>
**Club ID:** {{ $clubCode ?? 'Being issued' }}
@endcomponent

Quote your club ID in anything you send to the secretariat.

Thanks,<br>
{{ config('app.name') }}
@endcomponent
