{{-- The buyer's copy of a tax invoice or refund note (App\Einvoice\TaxInvoicePage) for the page and the email: styles inline, so a mail client keeps them. --}}
@php($fmt = \App\Receipts\ReceiptFormat::class)
@php($title = $invoice['kind'] === 'refund_note' ? 'Refund note' : ($invoice['kind'] === 'credit_note' ? 'Credit note' : 'Tax invoice'))
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e5e5e5;border-radius:8px;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:14px;line-height:1.45;color:#1f1f1f;">
    <tr><td style="padding:20px 20px 8px;">
        <div style="font-size:18px;font-weight:700;">{{ $title }} {{ $invoice['number'] }}</div>
        @if ($invoice['invoice_number'])
            <div style="color:#4a4a4a;font-size:12px;">For tax invoice {{ $invoice['invoice_number'] }}</div>
        @endif
        @if ($invoice['issued_at'])
            <div style="color:#4a4a4a;font-size:12px;">{{ \Illuminate\Support\Carbon::parse($invoice['issued_at'])->setTimezone('Asia/Kuala_Lumpur')->format('d M Y, g:i A') }}</div>
        @endif
        <div style="margin-top:8px;font-size:12px;font-weight:600;color:{{ $invoice['status'] === 'valid' ? '#1d7a3e' : ($invoice['status'] === 'cancelled' ? '#a12a2a' : '#8a5a00') }};">
            @switch($invoice['status'])
                @case('valid') Validated by LHDN @break
                @case('cancelled') Cancelled @break
                @case('invalid') Being corrected: not yet validated by LHDN @break
                @default Awaiting validation by LHDN
            @endswitch
        </div>
    </td></tr>
    <tr><td style="padding:8px 20px;border-top:1px dashed #cfcfcf;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:12px;color:#4a4a4a;">
            <tr>
                <td style="vertical-align:top;width:50%;padding-right:8px;">
                    <div style="font-weight:600;color:#1f1f1f;">Supplier</div>
                    <div>{{ $invoice['supplier']['name'] }}</div>
                    <div>TIN {{ $invoice['supplier']['tin'] }}</div>
                    @if ($invoice['supplier']['sst_no'])<div>SST Reg. No. {{ $invoice['supplier']['sst_no'] }}</div>@endif
                    @foreach ($invoice['supplier']['address'] as $line)<div>{{ $line }}</div>@endforeach
                    <div>{{ $invoice['supplier']['phone'] }} &middot; {{ $invoice['supplier']['email'] }}</div>
                </td>
                <td style="vertical-align:top;width:50%;padding-left:8px;">
                    @if ($invoice['buyer'])
                        <div style="font-weight:600;color:#1f1f1f;">Buyer</div>
                        <div>{{ $invoice['buyer']['name'] }}</div>
                        <div>TIN {{ $invoice['buyer']['tin'] }}</div>
                        @if ($invoice['buyer']['sst_no'])<div>SST Reg. No. {{ $invoice['buyer']['sst_no'] }}</div>@endif
                        @foreach ($invoice['buyer']['address'] as $line)<div>{{ $line }}</div>@endforeach
                    @endif
                </td>
            </tr>
        </table>
    </td></tr>
    @if ($invoice['lines'] !== [])
        <tr><td style="padding:8px 20px;border-top:1px dashed #cfcfcf;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
                @foreach ($invoice['lines'] as $line)
                    <tr>
                        <td style="padding:4px 0 0;vertical-align:top;">{{ $line['quantity'] }} &times; {{ $line['description'] }}
                            <div style="color:#6b6b6b;font-size:12px;">{{ $fmt::money($line['unit_price']) }} each @if ($line['discount'] > 0) &middot; discount -{{ $fmt::money($line['discount']) }}@endif</div>
                        </td>
                        <td style="padding:4px 0 0;text-align:right;vertical-align:top;white-space:nowrap;">{{ $fmt::money($line['amount']) }}</td>
                    </tr>
                @endforeach
            </table>
        </td></tr>
    @endif
    @if ($invoice['totals'])
        <tr><td style="padding:8px 20px;border-top:1px dashed #cfcfcf;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
                <tr><td>Subtotal</td><td style="text-align:right;">{{ $fmt::money($invoice['totals']['subtotal']) }}</td></tr>
                @foreach ($invoice['adjustments'] as $adjustment)
                    <tr><td>{{ $adjustment['reason'] }}</td><td style="text-align:right;">{{ $adjustment['amount'] < 0 ? '-' : '' }}{{ $fmt::money(abs($adjustment['amount'])) }}</td></tr>
                @endforeach
                <tr><td>Total excluding tax</td><td style="text-align:right;">{{ $fmt::money($invoice['totals']['tax_exclusive']) }}</td></tr>
                <tr><td>Tax</td><td style="text-align:right;">{{ $fmt::money($invoice['totals']['tax']) }}</td></tr>
                <tr><td>Total including tax</td><td style="text-align:right;">{{ $fmt::money($invoice['totals']['tax_inclusive']) }}</td></tr>
                @if ($invoice['totals']['rounding'] !== 0)
                    <tr><td style="color:#6b6b6b;">Rounding</td><td style="text-align:right;color:#6b6b6b;">{{ $invoice['totals']['rounding'] < 0 ? '-' : '' }}{{ $fmt::money(abs($invoice['totals']['rounding'])) }}</td></tr>
                @endif
                <tr><td style="padding-top:4px;font-weight:700;font-size:16px;">{{ $invoice['kind'] === 'invoice' ? 'Amount payable' : 'Amount refunded' }}</td><td style="padding-top:4px;text-align:right;font-weight:700;font-size:16px;">{{ $fmt::money($invoice['totals']['payable']) }}</td></tr>
            </table>
        </td></tr>
    @endif
    @if ($invoice['validation_url'])
        <tr><td style="padding:12px 20px 20px;border-top:1px dashed #cfcfcf;text-align:center;font-size:12px;">
            <a href="{{ $invoice['validation_url'] }}" style="color:#1f5fbf;">Check it on LHDN's MyInvois portal</a>
        </td></tr>
    @endif
</table>
