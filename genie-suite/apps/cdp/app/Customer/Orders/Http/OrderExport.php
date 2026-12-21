<?php

namespace App\Customer\Orders\Http;

/**
 * A row of the All Transactions CSV (slice 12d, D9): every column, money in ringgit, dates and times in Malaysian time.
 */
final class OrderExport
{
    /** The row's keys and their headings, in the CSV's order. */
    public const array HEADINGS = [
        'order' => 'Order No',
        'date' => 'Business date',
        'time' => 'Time',
        'dayPart' => 'Day part',
        'outlet' => 'Outlet ID',
        'channel' => 'Channel',
        'orderType' => 'Order type',
        'status' => 'Status',
        'payments' => 'Payment',
        'memberCode' => 'Member ID',
        'tier' => 'Tier',
        'items' => 'Items',
        'gross' => 'Gross',
        'promotionDiscount' => 'Promotion discount',
        'voucherDiscount' => 'Voucher discount',
        'serviceCharge' => 'Service charge',
        'tax' => 'Tax',
        'total' => 'Grand total',
        'refunded' => 'Refunded',
        'net' => 'Net total',
        'currency' => 'Currency',
        'points' => 'Points earned',
        'pointsSpent' => 'Points spent',
        'pointsExpire' => 'Points expire',
        'capturedOffline' => 'Captured offline',
    ];

    private const array MONEY = ['gross', 'promotionDiscount', 'voucherDiscount', 'serviceCharge', 'tax', 'total', 'refunded', 'net'];

    /**
     * @param  array<string, mixed>  $row  OrderLedger::row()
     * @return list<string>
     */
    public static function line(array $row): array
    {
        $line = [];

        foreach (array_keys(self::HEADINGS) as $key) {
            $value = $row[$key];
            $line[] = match (true) {
                $value === null => '',
                is_array($value) => implode(', ', $value),
                in_array($key, self::MONEY, true) => number_format($value / 100, 2, '.', ''),
                is_bool($value) => $value ? 'yes' : 'no',
                default => self::cell((string) $value),
            };
        }

        return $line;
    }

    /**
     * A producer's ID is text: one starting like a formula is quoted, so a spreadsheet shows it rather than runs it.
     */
    private static function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
