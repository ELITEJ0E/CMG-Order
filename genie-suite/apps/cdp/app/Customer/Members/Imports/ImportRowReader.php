<?php

namespace App\Customer\Members\Imports;

use App\Customer\BusinessDay;
use App\Customer\Members\MalaysianPhone;
use Carbon\CarbonImmutable;
use DateTimeImmutable;

/**
 * Reads one row of an imported file into the values its kind needs (HITL 60), or holds it back with the reason. Only
 * what the file says is read: an empty cell is nothing known, never a default. Dates are read day first, as Malaysia
 * writes them (31/12/2026), or as ISO (2026-12-31), or with the month's name (31 Dec 2026).
 */
final class ImportRowReader
{
    /** The date formats read, `!` so a date has no time. */
    private const array DATE_FORMATS = ['!Y-m-d', '!d/m/Y', '!d-m-Y', '!d.m.Y', '!j M Y', '!j F Y', '!d-M-Y', '!j-M-Y', '!Y/m/d'];

    private const array YES = ['yes', 'y', 'true', '1'];

    private const array NO = ['no', 'n', 'false', '0'];

    /**
     * @param  list<string>  $cells
     * @param  array<string, int>  $mapping  each field's column index
     * @return array{phone: string, values: array<string, mixed>}
     *
     * @throws RowHeldBack
     */
    public function read(ImportKind $kind, array $cells, array $mapping): array
    {
        $cell = fn (string $field): string => isset($mapping[$field]) ? ($cells[$mapping[$field]] ?? '') : '';
        $mobile = $cell('mobile');

        if ($mobile === '') {
            throw new RowHeldBack(__('The mobile is empty.'));
        }

        $phone = MalaysianPhone::mobile($mobile) ?? throw new RowHeldBack(__('The mobile is not a Malaysian mobile number.'));

        return ['phone' => $phone, 'values' => match ($kind) {
            ImportKind::Profiles => $this->profile($cell),
            ImportKind::Balances => $this->balance($cell),
        }];
    }

    /**
     * @param  callable(string): string  $cell
     * @return array<string, mixed>
     */
    private function profile(callable $cell): array
    {
        $email = $cell('email');

        if ($email !== '' && (mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            throw new RowHeldBack(__('The email is not an email address.'));
        }

        $birthday = $this->date($cell('birthday'), 'birthday');

        if ($birthday !== null && ($birthday->isAfter(BusinessDay::today()) || $birthday->year < 1900)) {
            throw new RowHeldBack(__('The birthday is not a date of birth.'));
        }

        $consentDate = $this->date($cell('consent_date'), 'consent_date');

        if ($consentDate?->isAfter(BusinessDay::today())) {
            throw new RowHeldBack(__('The consent_date is after today.'));
        }

        $consent = [];

        foreach (ImportKind::CONSENT_FIELDS as $field => $channel) {
            $answer = mb_strtolower($cell($field));

            $consent[$channel] = match (true) {
                $answer === '' => null,
                in_array($answer, self::YES, true) => true,
                in_array($answer, self::NO, true) => false,
                default => throw new RowHeldBack(__('The :field is not Yes or No.', ['field' => $field])),
            };
        }

        return [
            'first_name' => $this->text($cell('name'), 'name', 100),
            'email' => $email === '' ? null : $email,
            'birthday' => $birthday?->toDateString(),
            'consent' => array_filter($consent, fn (?bool $granted): bool => $granted !== null),
            'consent_date' => $consentDate?->toDateString(),
            'consent_source' => $this->text($cell('consent_source'), 'consent_source', 200),
            'legacy_member_id' => $this->text($cell('legacy_member_id'), 'legacy_member_id', 100),
            // Where the old system says they joined, matched to an outlet when the row is applied (HITL 60).
            'join_outlet' => $this->text($cell('join_outlet'), 'join_outlet', 100),
        ];
    }

    /**
     * @param  callable(string): string  $cell
     * @return array{points: int, expires_on: string|null}
     */
    private function balance(callable $cell): array
    {
        $points = str_replace([',', ' '], '', $cell('points_balance'));

        if ($points === '') {
            throw new RowHeldBack(__('The points_balance is empty.'));
        }

        if (preg_match('/^\d{1,12}$/', $points) !== 1) {
            throw new RowHeldBack(__('The points_balance is not a whole number of points, 0 or more.'));
        }

        $expiresOn = $this->date($cell('points_expiry_date'), 'points_expiry_date');

        if ($expiresOn !== null && ! $expiresOn->isAfter(BusinessDay::today())) {
            throw new RowHeldBack(__('The points_expiry_date has passed.'));
        }

        return ['points' => (int) $points, 'expires_on' => $expiresOn?->toDateString()];
    }

    /**
     * The points a balances row says, when it can be read: what the file's total adds up (HITL 60).
     *
     * @param  list<string>  $cells
     * @param  array<string, int>  $mapping
     */
    public static function points(array $cells, array $mapping): ?int
    {
        $points = str_replace([',', ' '], '', $cells[$mapping['points_balance']] ?? '');

        return preg_match('/^\d{1,12}$/', $points) === 1 ? (int) $points : null;
    }

    private function date(string $value, string $field): ?CarbonImmutable
    {
        if ($value === '') {
            return null;
        }

        foreach (self::DATE_FORMATS as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);

            // A format that reads it only by rolling over (31/02) is not the date written.
            if ($date !== false && DateTimeImmutable::getLastErrors() === false) {
                return CarbonImmutable::instance($date);
            }
        }

        throw new RowHeldBack(__('The :field is not a date.', ['field' => $field]));
    }

    private function text(string $value, string $field, int $max): ?string
    {
        if (mb_strlen($value) > $max) {
            throw new RowHeldBack(__('The :field is longer than :max characters.', ['field' => $field, 'max' => $max]));
        }

        return $value === '' ? null : $value;
    }
}
