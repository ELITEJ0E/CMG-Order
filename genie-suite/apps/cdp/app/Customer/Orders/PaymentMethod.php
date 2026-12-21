<?php

namespace App\Customer\Orders;

/**
 * How an Order Payment was made (POS contract §4.2, v0.8). The OrderCompleted schema lists the same values, so an
 * order with any other is rejected; a producer sends `other`, with its provider, for a method not listed yet.
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Ewallet = 'ewallet';
    // A credit or debit card.
    case Card = 'card';
    // A CDP cash voucher (ADR-041), paying after tax: the payment names the reservation that held it. There is no
    // paper or gift voucher method yet; POS sends one as `other`, with its provider.
    case CashVoucher = 'cash_voucher';
    case DuitNow = 'duitnow';
    // Paid with loyalty points. Recorded as sent: it spends no points (the reservations the order lists do).
    case Loyalty = 'loyalty';
    case Other = 'other';

    /**
     * As staff read it, the words of `paymentLabel` in `resources/js/transactions.ts` (an export's cells).
     */
    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Ewallet => 'E-wallet',
            self::Card => 'Card',
            self::CashVoucher => 'Cash voucher',
            self::DuitNow => 'DuitNow',
            self::Loyalty => 'Loyalty points',
            self::Other => 'Other',
        };
    }
}
