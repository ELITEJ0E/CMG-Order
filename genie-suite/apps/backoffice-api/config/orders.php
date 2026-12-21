<?php

/*
|--------------------------------------------------------------------------
| Mini program orders
|--------------------------------------------------------------------------
| dummy_payment: there is no payment gateway yet, so no order is ever paid
| online. With this on (staging and demos only), an order the customer "paid"
| online on the dummy payment page counts as paid, and is reported to the CDP
| as completed, so its Member earns. Off (the default, and production), only
| an order with nothing to pay is reported: points are earned on paid orders
| only (the CDP contract, §3.2). The API refuses to start with it on when
| APP_ENV is production.
|
| min_online_payment: the least, in sen, a payment online takes (the
| gateway's minimum). Points as money off never leave less than this to pay
| online, only nothing.
|
| points_hold_minutes: how long the CDP holds the points an order takes while
| it waits to be paid (the CDP's own default is 2 hours, its most 72). An
| abandoned payment's points come back to the Member then.
*/

return [
    'dummy_payment' => (bool) env('ORDERS_DUMMY_PAYMENT', false),
    'min_online_payment' => (int) env('ORDERS_MIN_ONLINE_PAYMENT', 100),
    'points_hold_minutes' => (int) env('ORDERS_POINTS_HOLD_MINUTES', 30),
];
