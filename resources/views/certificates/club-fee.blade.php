<!doctype html>
<html>
<head>
<meta charset="utf-8" />
<style>
    @page { margin: 0; }
    body { font-family: 'Helvetica', sans-serif; margin: 0; padding: 0; color: #111827; }
    .frame {
        margin: 24px;
        padding: 48px;
        border: 6px solid #16A34A;
        text-align: center;
    }
    .frame::before { content: ''; }
    .crest { width: 80px; height: 80px; margin-bottom: 16px; }
    .eyebrow { color: #16A34A; font-size: 12px; font-weight: bold; letter-spacing: 3px; text-transform: uppercase; margin: 0; }
    h1 { font-size: 30px; margin: 10px 0 30px; letter-spacing: 1px; }
    .intro { font-size: 13px; color: #4b5563; margin: 0 0 6px; }
    .club-name { font-size: 24px; font-weight: bold; margin: 6px 0 24px; }
    table.details { width: 100%; margin: 0 auto; max-width: 420px; border-collapse: collapse; font-size: 12px; }
    table.details td { padding: 6px 10px; text-align: left; }
    table.details td.label { color: #6b7280; text-align: right; width: 45%; }
    table.details td.value { font-weight: bold; }
    .footer { margin-top: 36px; font-size: 10px; color: #9ca3af; }
</style>
</head>
<body>
    <div class="frame">
        @if (file_exists($crestPath))
            <img class="crest" src="{{ $crestPath }}" />
        @endif
        <p class="eyebrow">Association of Badminton Clubs in Nigeria</p>
        <h1>Certificate of {{ $feeLabel }}</h1>
        <p class="intro">This certifies that</p>
        <p class="club-name">{{ $club->name }} ({{ $club->club_code }})</p>

        <table class="details">
            <tr>
                <td class="label">Fee type</td>
                <td class="value">{{ $feeLabel }}</td>
            </tr>
            <tr>
                <td class="label">Amount paid</td>
                <td class="value">&#8358;{{ $amountNaira }}</td>
            </tr>
            <tr>
                <td class="label">Period</td>
                <td class="value">{{ $period }}</td>
            </tr>
            <tr>
                <td class="label">Payment reference</td>
                <td class="value">{{ $payment->paystack_reference ?? $payment->id }}</td>
            </tr>
            <tr>
                <td class="label">Date</td>
                <td class="value">{{ $payment->completed_at?->format('d F Y') }}</td>
            </tr>
        </table>

        <p class="footer">Issued by ABCIN — this certificate is generated automatically on payment and is valid without signature.</p>
    </div>
</body>
</html>
