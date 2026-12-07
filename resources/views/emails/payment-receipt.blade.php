@component('mail::message')
# Payment received

Thanks — your payment has been confirmed.

@component('mail::panel')
**Amount:** ₦{{ $amountNaira }}<br>
**For:** {{ $payment->club?->name }}<br>
**Reference:** {{ $payment->paystack_reference ?? $payment->id }}<br>
**Date:** {{ $payment->confirmed_at?->format('d M Y') ?? $payment->created_at->format('d M Y') }}
@endcomponent

Keep this email as your receipt.

Thanks,<br>
{{ config('app.name') }}
@endcomponent
