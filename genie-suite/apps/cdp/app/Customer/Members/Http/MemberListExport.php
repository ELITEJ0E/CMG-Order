<?php

namespace App\Customer\Members\Http;

use App\Analytics\Rhythm;
use App\Analytics\Stage;
use App\Customer\Members\MalaysianState;
use App\Customer\Members\MemberColumn;
use App\Customer\Orders\PaymentMethod;
use App\Segments\DayPart;

/**
 * A row of the All Members CSV (slice 15, D2): the columns shown, money in ringgit, dates as days.
 */
final class MemberListExport
{
    private const array HEADINGS = [
        'id' => 'Member ID',
        'phone' => 'Phone',
        'name' => 'Name',
        'email' => 'Email',
        'stage' => 'Lifecycle Stage',
        'lastVisit' => 'Last Visit',
        'visits' => 'Visits',
        'spent' => 'Total Spent',
        'tier' => 'Tier',
        'joinedThrough' => 'Joined Through',
        'joinedOutlet' => 'Joined Outlet ID',
        'joined' => 'Joined',
        'consent' => 'Consent',
        'segments' => 'Segments',
        'birthday' => 'Birthday',
        'gender' => 'Gender',
        'city' => 'City',
        'state' => 'State',
        'averageSpend' => 'Average Spend',
        'points' => 'Points',
        'usualGap' => 'Usual Gap (days)',
        'rhythm' => 'Rhythm',
        'favouriteOutlet' => 'Favourite Outlet ID',
        'mainChannel' => 'Main Channel',
        'mainOrderType' => 'Main Order Type',
        'mainDayPart' => 'Preferred Day Part',
        'mainPayment' => 'Preferred Payment',
        'addresses' => 'Addresses',
        'referrals' => 'Referrals',
        'referredBy' => 'Referred By',
        'firstVisit' => 'First Visit',
        'profileComplete' => 'Profile Complete',
        'app' => 'App',
    ];

    private const array MONEY = ['spent', 'averageSpend'];

    /**
     * The columns to export, as the page shows them (`id,name,…`), in the list's order; the defaults when none read.
     * App and the referrals' columns are the mobile app's, so a Tenant without it never gets them.
     *
     * @return list<MemberColumn>
     */
    public static function columns(mixed $value, bool $push): array
    {
        $keys = is_string($value) ? array_map('trim', explode(',', $value)) : [];
        $ours = fn (MemberColumn $column): bool => $push || ($column !== MemberColumn::App && ! in_array($column, MemberColumn::REFERRALS, true));
        $columns = array_values(array_filter(
            MemberColumn::cases(),
            fn (MemberColumn $column): bool => in_array($column->value, $keys, true) && $ours($column),
        ));

        return $columns === [] ? array_values(array_filter(MemberColumn::DEFAULTS, $ours)) : $columns;
    }

    /**
     * @param  list<MemberColumn>  $columns
     * @return list<string>
     */
    public static function headings(array $columns): array
    {
        return array_map(fn (MemberColumn $column): string => self::HEADINGS[$column->value], $columns);
    }

    /**
     * @param  array<string, mixed>  $row  MemberList's row
     * @param  list<MemberColumn>  $columns
     * @param  array<string, string>  $tiers  tier names by code
     * @return list<string>
     */
    public static function line(array $row, array $columns, array $tiers): array
    {
        return array_map(function (MemberColumn $column) use ($row, $tiers): string {
            $key = $column->value;
            // The Member ID staff see, `CUS-000001`; the UUID is not shown (HITL 7).
            $value = $column === MemberColumn::Id ? $row['code'] : $row[$key];

            return match (true) {
                $value === null => '',
                // Ours, in E.164: its + is not a formula.
                $key === 'phone' || ($key === 'referredBy' && str_starts_with((string) $value, '+')) => (string) $value,
                $key === 'mainDayPart' => DayPart::tryFrom((string) $value)?->label() ?? (string) $value,
                $key === 'mainPayment' => PaymentMethod::tryFrom((string) $value)?->label() ?? (string) $value,
                $key === 'tier' => self::cell($tiers[$value] ?? (string) $value),
                $key === 'stage' => $value === MemberColumn::ANONYMISED ? 'Anonymised' : Stage::from($value)->label(),
                $key === 'rhythm' => Rhythm::from($value)->label(),
                $key === 'state' => MalaysianState::from($value)->label(),
                $key === 'consent' => implode(' ', $value),
                $key === 'segments' => self::cell(implode('; ', array_column($value, 'name'))),
                in_array($key, self::MONEY, true) => number_format($value / 100, 2, '.', ''),
                is_bool($value) => $value ? 'yes' : 'no',
                default => self::cell((string) $value),
            };
        }, $columns);
    }

    /**
     * Text a Member or staff typed: one starting like a formula is quoted, so a spreadsheet shows it rather than runs it.
     */
    private static function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
