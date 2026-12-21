<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $receipt['order_number'] }}</title>
</head>
<body style="margin:0;padding:24px 12px;background:#f5f5f5;">
    @include('receipts._receipt', ['receipt' => $receipt])
    <p style="max-width:380px;margin:16px auto 0;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:12px;color:#8a8a8a;text-align:center;">
        You asked for this receipt at {{ $receipt['merchant']['outlet_name'] }}. Your email address was used only to send it.
    </p>
</body>
</html>
