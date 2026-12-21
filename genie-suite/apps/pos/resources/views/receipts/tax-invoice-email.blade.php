<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $invoice['number'] }}</title>
</head>
<body style="margin:0;padding:24px 12px;background:#f5f5f5;">
    @include('receipts._tax-invoice', ['invoice' => $invoice])
    <p style="max-width:560px;margin:16px auto 0;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:12px;color:#8a8a8a;text-align:center;">
        You asked {{ $invoice['supplier']['name'] }} for this tax invoice. LHDN has validated it.
    </p>
</body>
</html>
