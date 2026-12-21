<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Receipt {{ $receipt['order_number'] }} · {{ $receipt['merchant']['outlet_name'] }}</title>
</head>
<body style="margin:0;padding:24px 12px;background:#f5f5f5;">
    @include('receipts._receipt', ['receipt' => $receipt])
</body>
</html>
