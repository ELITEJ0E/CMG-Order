{{-- A receipt document (App\Domain\Receipt\ReceiptDocument) laid out for the email and the e-receipt page: styles inline, so a mail client keeps them. --}}
@php($fmt = \App\Receipts\ReceiptFormat::class)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:380px;margin:0 auto;background:#ffffff;border:1px solid #e5e5e5;border-radius:8px;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:14px;line-height:1.45;color:#1f1f1f;">
    <tr><td style="padding:20px 20px 8px;text-align:center;">
        @if ($receipt['merchant']['company_name'])
            <div style="font-size:16px;font-weight:700;">{{ $receipt['merchant']['company_name'] }}</div>
        @endif
        @if ($receipt['merchant']['sst_registration_no'])
            <div style="color:#6b6b6b;font-size:12px;">SST Reg. No. {{ $receipt['merchant']['sst_registration_no'] }}</div>
        @endif
        <div style="font-weight:600;margin-top:4px;">{{ $receipt['merchant']['outlet_name'] }}</div>
        @if ($receipt['header'])
            <div style="color:#6b6b6b;font-size:12px;white-space:pre-line;margin-top:4px;">{{ $receipt['header'] }}</div>
        @endif
    </td></tr>
    <tr><td style="padding:8px 20px;border-top:1px dashed #cfcfcf;font-size:12px;color:#4a4a4a;">
        <div><strong>{{ $receipt['order_number'] }}</strong> &middot; {{ $receipt['type'] === 'dine_in' ? 'Dine-in' : ($receipt['type'] === 'takeaway' ? 'Takeaway' : 'Delivery') }}</div>
        <div>{{ \Illuminate\Support\Carbon::parse($receipt['issued_at'])->format('d M Y, g:i A') }}</div>
        @if ($receipt['counter'] || $receipt['cashier'])
            <div>{{ collect([$receipt['counter'], $receipt['cashier'] ? 'Cashier: '.$receipt['cashier'] : null])->filter()->join(' · ') }}</div>
        @endif
        @if ($receipt['part'])
            <div style="margin-top:4px;font-weight:600;color:#1f1f1f;">{{ $fmt::part($receipt['part']) }} &middot; {{ $fmt::money($receipt['part']['amount']) }}</div>
        @endif
    </td></tr>
    <tr><td style="padding:8px 20px;border-top:1px dashed #cfcfcf;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
            @foreach ($receipt['lines'] as $line)
                <tr>
                    <td style="padding:4px 0 0;vertical-align:top;">@if ($line['share']){{ $fmt::share($line['share'], $line['quantity']) }}@else{{ $line['quantity'] }} &times;@endif {{ $line['name'] }}@if ($line['takeaway'] && $receipt['type'] === 'dine_in') <span style="color:#6b6b6b;font-size:12px;">(takeaway)</span>@endif</td>
                    <td style="padding:4px 0 0;text-align:right;vertical-align:top;white-space:nowrap;">{{ $fmt::money($line['amount']) }}</td>
                </tr>
                @foreach ($line['options'] as $option)
                    <tr><td colspan="2" style="padding:0 0 0 16px;color:#6b6b6b;font-size:12px;">{{ $option['quantity'] > 1 ? $option['quantity'].' × ' : '' }}{{ $option['name'] }}@if ($option['price'] > 0) ({{ $fmt::money($option['price']) }})@endif</td></tr>
                @endforeach
                @if ($line['note'])
                    <tr><td colspan="2" style="padding:0 0 0 16px;color:#6b6b6b;font-size:12px;font-style:italic;">{{ $line['note'] }}</td></tr>
                @endif
            @endforeach
        </table>
    </td></tr>
    <tr><td style="padding:8px 20px;border-top:1px dashed #cfcfcf;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
            <tr><td>Subtotal</td><td style="text-align:right;">{{ $fmt::money($receipt['subtotal']) }}</td></tr>
            @foreach ($receipt['discounts'] as $discount)
                <tr><td>{{ $discount['name'] }}</td><td style="text-align:right;">-{{ $fmt::money($discount['amount']) }}</td></tr>
            @endforeach
            @if ($receipt['service_charge']['amount'] > 0)
                <tr><td>Service charge {{ $fmt::rate($receipt['service_charge']['rate_bp']) }}</td><td style="text-align:right;">{{ $fmt::money($receipt['service_charge']['amount']) }}</td></tr>
            @endif
            @if ($receipt['tax']['amount'] > 0)
                <tr><td>SST {{ $fmt::rate($receipt['tax']['rate_bp']) }}</td><td style="text-align:right;">{{ $fmt::money($receipt['tax']['amount']) }}</td></tr>
            @endif
            <tr><td style="padding-top:4px;font-weight:700;font-size:16px;">Total</td><td style="padding-top:4px;text-align:right;font-weight:700;font-size:16px;">{{ $fmt::money($receipt['total']) }}</td></tr>
            @if ($receipt['rounding'] !== 0)
                <tr><td style="color:#6b6b6b;">Rounding</td><td style="text-align:right;color:#6b6b6b;">{{ $fmt::money($receipt['rounding']) }}</td></tr>
            @endif
        </table>
    </td></tr>
    <tr><td style="padding:8px 20px;border-top:1px dashed #cfcfcf;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
            @foreach ($receipt['payments'] as $payment)
                <tr><td>{{ $fmt::tender($payment['tender'], $payment['provider']) }}@if ($payment['offline']) <span style="color:#6b6b6b;font-size:12px;">(offline)</span>@endif</td><td style="text-align:right;">{{ $fmt::money($payment['received'] ?? $payment['amount']) }}</td></tr>
            @endforeach
            @if ($receipt['change'] > 0)
                <tr><td>Change</td><td style="text-align:right;">{{ $fmt::money($receipt['change']) }}</td></tr>
            @endif
        </table>
    </td></tr>
    @foreach ($receipt['refunds'] as $refund)
        <tr><td style="padding:8px 20px;border-top:1px dashed #cfcfcf;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
                <tr><td colspan="2" style="font-weight:600;">Refund &middot; <span style="font-weight:400;color:#6b6b6b;font-size:12px;">{{ \Illuminate\Support\Carbon::parse($refund['refunded_at'])->format('d M Y, g:i A') }}</span></td></tr>
                @foreach ($refund['lines'] as $line)
                    <tr><td>{{ $line['quantity'] }} &times; {{ $line['name'] }}</td><td style="text-align:right;">-{{ $fmt::money($line['amount']) }}</td></tr>
                @endforeach
                @foreach ($refund['payments'] as $part)
                    <tr><td>{{ $fmt::tender($part['tender'], null) }}</td><td style="text-align:right;">-{{ $fmt::money($part['amount']) }}</td></tr>
                @endforeach
                <tr><td colspan="2" style="color:#6b6b6b;font-size:12px;">{{ $refund['reason'] }}</td></tr>
            </table>
        </td></tr>
    @endforeach
    @if ($receipt['refunds'] !== [])
        <tr><td style="padding:8px 20px;border-top:1px dashed #cfcfcf;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
                <tr><td style="font-weight:700;">Refunded</td><td style="text-align:right;font-weight:700;">-{{ $fmt::money($receipt['refunded']) }}</td></tr>
            </table>
        </td></tr>
    @endif
    @if ($receipt['footer'])
        <tr><td style="padding:12px 20px 20px;border-top:1px dashed #cfcfcf;text-align:center;color:#4a4a4a;font-size:12px;white-space:pre-line;">{{ $receipt['footer'] }}</td></tr>
    @endif
</table>
