<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Format;

/**
 * Reader::verify()'s checks. It collects every problem it finds (up to a cap) rather than stopping at the first.
 *
 * @internal
 */
final class Verification
{
    private const MAX_REASONS = 50;

    /** @var list<string> */
    private array $reasons = [];

    private int $unlisted = 0;

    private readonly Manifest $manifest;

    /** Format 0.1 itself requires the exact keys; a later 0.x may add keys, so only the known ones are required. */
    private readonly bool $exactKeys;

    /** @var array<string, \DateTimeZone> outlet_ref → its time zone */
    private array $outlets = [];

    /**
     * outlet_ref → weekday → [opens, closes] in minutes after the trading day's midnight, closes past opens (up to a
     * day later); null when the outlet's trading_hours could not be read (already reported).
     *
     * @var array<string, array<string, array{int, int}>|null>
     */
    private array $hours = [];

    /** @var array<string, true> */
    private array $items = [];

    /**
     * customer_ref → joined_on; null when customers.jsonl could not be read, so orders' customer_refs go unchecked.
     *
     * @var array<string, string>|null
     */
    private ?array $customers = null;

    public function __construct(private readonly Reader $reader)
    {
        $this->manifest = $reader->manifest();
        $this->exactKeys = $this->manifest->formatVersion() === FormatVersion::CURRENT;
    }

    public function run(): void
    {
        $present = $this->checkHashes();

        if ($present['outlets']) {
            $this->checkOutlets();
        }
        if ($present['menu_items']) {
            $this->checkMenuItems();
        }
        if ($present['customers']) {
            $this->checkCustomers();
        }
        $expected = new ExpectedTotals(array_keys($this->outlets), $this->manifest->dates(), $this->manifest->currency());
        if ($present['orders']) {
            $this->checkOrders($expected);
        }
        if ($present['expected'] && $present['orders']) {
            $this->checkExpected($expected);
        }

        if ($this->reasons !== []) {
            if ($this->unlisted > 0) {
                $this->reasons[] = "… and {$this->unlisted} more";
            }
            throw InvalidDemoTenant::withReasons($this->reader->directory(), $this->reasons);
        }
    }

    /** @return array<string, bool> which files exist */
    private function checkHashes(): array
    {
        $present = [];
        foreach (array_keys(Schema::FILES) as $file) {
            $path = $this->reader->pathOf($file);
            $present[$file] = is_file($path);
            if (! $present[$file]) {
                $this->fail("{$this->manifest->path($file)} is missing");

                continue;
            }
            $actual = hash_file('sha256', $path);
            if ($actual !== $this->manifest->sha256($file)) {
                $this->fail("{$this->manifest->path($file)}: sha256 {$actual} does not match the manifest's {$this->manifest->sha256($file)}");
            }
        }

        return $present;
    }

    private function checkOutlets(): void
    {
        $rows = 0;
        foreach ($this->decoded('outlets') as $where => $outlet) {
            $rows++;
            if (! $this->hasKeys($where, $outlet, Schema::OUTLET)
                || ! $this->hasKeys("{$where} address", $outlet['address'], Schema::ADDRESS)) {
                continue;
            }
            $ref = $outlet['outlet_ref'];
            if (! is_string($ref) || isset($this->outlets[$ref])) {
                $this->fail("{$where}: outlet_ref ".json_encode($ref).' is not a string or is used twice');

                continue;
            }
            $this->hours[$ref] = $this->tradingHours($where, $outlet['trading_hours']);
            try {
                $this->outlets[$ref] = new \DateTimeZone((string) $outlet['timezone']);
            } catch (\Exception) {
                $this->fail("{$where}: timezone ".json_encode($outlet['timezone']).' is not a time zone');
            }
            if ($outlet['currency'] !== $this->manifest->currency()) {
                $this->fail("{$where}: currency ".json_encode($outlet['currency'])." is not the Tenant's {$this->manifest->currency()}");
            }
        }
        $this->checkRows('outlets', $rows);
    }

    private function checkMenuItems(): void
    {
        $rows = 0;
        foreach ($this->decoded('menu_items') as $where => $item) {
            $rows++;
            if (! $this->hasKeys($where, $item, Schema::MENU_ITEM)
                || ! $this->hasKeys("{$where} category", $item['category'], Schema::CATEGORY)
                || ! $this->hasKeys("{$where} price", $item['price'], Schema::PRICE)) {
                continue;
            }
            $ref = $item['item_ref'];
            if (! is_string($ref) || isset($this->items[$ref])) {
                $this->fail("{$where}: item_ref ".json_encode($ref).' is not a string or is used twice');

                continue;
            }
            $this->items[$ref] = true;
            if (! is_int($item['price']['amount']) || $item['price']['amount'] < 0) {
                $this->fail("{$where}: price.amount must be a whole number of minor units");
            }
            if ($item['price']['currency'] !== $this->manifest->currency()) {
                $this->fail("{$where}: price.currency is not the Tenant's {$this->manifest->currency()}");
            }
            $availableAt = $item['available_at'];
            if ($availableAt !== 'all' && ! (is_array($availableAt) && array_is_list($availableAt)
                && array_diff($availableAt, array_keys($this->outlets)) === [])) {
                $this->fail("{$where}: available_at must be \"all\" or a list of known outlet_refs");
            }
        }
        $this->checkRows('menu_items', $rows);
    }

    private function checkCustomers(): void
    {
        $customers = [];
        $phones = [];
        $emails = [];
        $rows = 0;
        foreach ($this->decoded('customers') as $where => $customer) {
            $rows++;
            if (! $this->hasKeys($where, $customer, Schema::CUSTOMER)) {
                continue;
            }
            $ref = $customer['customer_ref'];
            if (! is_string($ref) || $ref === '' || isset($customers[$ref])) {
                $this->fail("{$where}: customer_ref ".json_encode($ref).' is not a string or is used twice');

                continue;
            }
            if (! is_string($customer['name']) || trim($customer['name']) === '') {
                $this->fail("{$where}: name must be a non-empty string");
            }
            $phone = $customer['phone'];
            if (! is_string($phone) || preg_match(Schema::PHONE, $phone) !== 1) {
                $this->fail("{$where}: phone ".json_encode($phone).' must be E.164, "+" and the digits');
            } elseif (isset($phones[$phone])) {
                $this->fail("{$where}: phone {$phone} is also {$phones[$phone]}'s");
            } else {
                $phones[$phone] = $ref;
            }
            $email = $customer['email'];
            if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $this->fail("{$where}: email ".json_encode($email).' is not an email address');
            } elseif (isset($emails[$email])) {
                $this->fail("{$where}: email {$email} is also {$emails[$email]}'s");
            } else {
                $emails[$email] = $ref;
            }
            $joinedOn = $customer['joined_on'];
            if (! self::isDate($joinedOn)) {
                $this->fail("{$where}: joined_on ".json_encode($joinedOn).' is not a date YYYY-MM-DD');
                $joinedOn = '';   // still a customer, so its orders are not reported as naming an unknown one
            }
            $dateOfBirth = $customer['date_of_birth'];
            if (! self::isDate($dateOfBirth)) {
                $this->fail("{$where}: date_of_birth ".json_encode($dateOfBirth).' is not a date YYYY-MM-DD');
            } elseif ($joinedOn !== '' && $dateOfBirth >= $joinedOn) {
                $this->fail("{$where}: date_of_birth {$dateOfBirth} is not before joined_on {$joinedOn}");
            }
            $customers[$ref] = $joinedOn;
        }
        $this->checkRows('customers', $rows);
        $this->customers = $customers;
    }

    /**
     * An order's customer_ref: null (a Walk-in), or a customer who had joined by its business_date. A voided order
     * has none.
     */
    private function checkCustomerRef(string $where, array $order): void
    {
        $ref = $order['customer_ref'];
        if ($ref === null) {
            return;
        }
        if (! is_string($ref)) {
            $this->fail("{$where}: customer_ref must be null or a string");

            return;
        }
        if ($order['status'] === Schema::STATUS_VOIDED) {
            $this->fail("{$where}: a voided order has no customer_ref (got {$ref})");
        }
        if ($this->customers === null) {
            return;
        }
        if (! isset($this->customers[$ref])) {
            $this->fail("{$where}: customer_ref {$ref} is not in customers.jsonl");
        } elseif (is_string($order['business_date']) && $order['business_date'] < $this->customers[$ref]) {
            $this->fail("{$where}: business_date {$order['business_date']} is before {$ref} joined on {$this->customers[$ref]}");
        }
    }

    private function checkOrders(ExpectedTotals $expected): void
    {
        $rows = 0;
        $previous = null;   // [outlet_ref, placed_at timestamp]
        $day = null;        // "outlet_ref|business_date" of the previous order
        $sequence = 0;
        foreach ($this->decoded('orders') as $where => $order) {
            $rows++;
            if (! $this->hasKeys($where, $order, Schema::ORDER)) {
                continue;
            }
            $where = "{$where} ({$this->text($order['order_ref'])})";
            $outletRef = $order['outlet_ref'];
            $timezone = is_string($outletRef) ? ($this->outlets[$outletRef] ?? null) : null;
            if ($timezone === null) {
                $this->fail("{$where}: outlet_ref ".json_encode($outletRef).' is not in outlets.jsonl');

                continue;
            }

            $placed = $this->localTime($where, 'placed_at', $order['placed_at'], $timezone);
            $completed = $this->localTime($where, 'completed_at', $order['completed_at'], $timezone);
            if ($placed === null || $completed === null) {
                continue;
            }
            if ($completed < $placed) {
                $this->fail("{$where}: completed_at is before placed_at");
            }
            $this->checkTradingWindow($where, $outletRef, $order['business_date'], $order['placed_at'], $placed, $timezone);

            if ($previous !== null && (strcmp($outletRef, $previous[0]) < 0
                || ($outletRef === $previous[0] && $placed->getTimestamp() < $previous[1]))) {
                $this->fail("{$where}: out of (outlet_ref, placed_at) order");
            }
            $previous = [$outletRef, $placed->getTimestamp()];

            $dayKey = "{$outletRef}|{$order['business_date']}";
            $sequence = $dayKey === $day ? $sequence + 1 : 1;
            $day = $dayKey;
            $orderRef = sprintf('ord-%s-%s-%04d', $outletRef, str_replace('-', '', (string) $order['business_date']), $sequence);
            if ($order['order_ref'] !== $orderRef) {
                $this->fail("{$where}: order_ref should be {$orderRef}, numbered per outlet and day in placed_at order");
            }

            if (! in_array($order['status'], [Schema::STATUS_COMPLETED, Schema::STATUS_VOIDED], true)) {
                $this->fail("{$where}: status must be completed or voided");

                continue;
            }
            foreach (['channel', 'order_type'] as $key) {
                if (! is_string($order[$key]) || $order[$key] === '') {
                    $this->fail("{$where}: {$key} must be a non-empty string");
                }
            }
            $this->checkCustomerRef($where, $order);

            if ($this->checkMoney($where, $order) && ! $expected->add($order)) {
                $this->fail("{$where}: business_date {$order['business_date']} is outside the period {$this->manifest->periodFrom()} – {$this->manifest->periodTo()}");
            }
        }
        $this->checkRows('orders', $rows);
    }

    /**
     * An outlet's trading_hours, by weekday. Each weekday is listed at most once; a closes earlier than or equal to
     * opens is on the next day (equal: open 24 hours).
     *
     * @return array<string, array{int, int}>|null null when they cannot be read (reported)
     */
    private function tradingHours(string $where, mixed $entries): ?array
    {
        if (! is_array($entries) || ! array_is_list($entries)) {
            $this->fail("{$where}: trading_hours must be a list");

            return null;
        }
        $hours = [];
        foreach ($entries as $i => $entry) {
            $at = "{$where} trading_hours[{$i}]";
            if (! $this->hasKeys($at, $entry, Schema::TRADING_HOURS)) {
                return null;
            }
            if (! is_string($entry['opens']) || preg_match(Schema::CLOCK_TIME, $entry['opens']) !== 1
                || ! is_string($entry['closes']) || preg_match(Schema::CLOCK_TIME, $entry['closes']) !== 1) {
                $this->fail("{$at}: opens and closes must be clock times \"HH:MM\"");

                return null;
            }
            $opens = self::minutes($entry['opens']);
            $closes = self::minutes($entry['closes']);
            if ($closes <= $opens) {
                $closes += 24 * 60;
            }
            if (! is_array($entry['days']) || ! array_is_list($entry['days']) || $entry['days'] === []) {
                $this->fail("{$at}: days must be a non-empty list of ".implode(', ', Schema::WEEKDAYS));

                return null;
            }
            foreach ($entry['days'] as $day) {
                if (! in_array($day, Schema::WEEKDAYS, true) || isset($hours[$day])) {
                    $this->fail("{$at}: day ".json_encode($day).' is not a weekday ('.implode(', ', Schema::WEEKDAYS).') or is listed twice');

                    return null;
                }
                $hours[$day] = [$opens, $closes];
            }
        }

        return $hours;
    }

    /**
     * business_date is the trading day: placed_at lies in the outlet's trading window that starts on it, from opens
     * to closes (the next day when closes ≤ opens), both counted from business_date's local midnight.
     */
    private function checkTradingWindow(string $where, string $outletRef, mixed $businessDate, string $placedAt, \DateTimeImmutable $placed, \DateTimeZone $timezone): void
    {
        $date = is_string($businessDate) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $businessDate, $timezone) : false;
        if ($date === false || $date->format('Y-m-d') !== $businessDate) {
            $this->fail("{$where}: business_date ".json_encode($businessDate).' is not a date YYYY-MM-DD');

            return;
        }
        $hours = $this->hours[$outletRef] ?? null;
        if ($hours === null) {
            return;
        }
        $weekday = Schema::WEEKDAYS[(int) $date->format('N') - 1];
        if (! isset($hours[$weekday])) {
            $this->fail("{$where}: {$outletRef} does not trade on a {$weekday}, the weekday of business_date {$businessDate}");

            return;
        }
        [$opens, $closes] = $hours[$weekday];
        $midnight = $date->getTimestamp();
        if ($placed->getTimestamp() < $midnight + $opens * 60 || $placed->getTimestamp() >= $midnight + $closes * 60) {
            $window = $date->setTimestamp($midnight + $opens * 60)->format(Schema::DATETIME).' – '
                .$date->setTimestamp($midnight + $closes * 60)->format(Schema::DATETIME);
            $this->fail("{$where}: placed_at {$placedAt} is outside {$outletRef}'s trading window for business_date {$businessDate} ({$window})");
        }
    }

    /** A string that is a real date YYYY-MM-DD. */
    private static function isDate(mixed $value): bool
    {
        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /** "HH:MM" → minutes after midnight. */
    private static function minutes(string $clock): int
    {
        return (int) substr($clock, 0, 2) * 60 + (int) substr($clock, 3, 2);
    }

    /** The order's lines, totals and payments, and their invariants. True when its totals can be summed. */
    private function checkMoney(string $where, array $order): bool
    {
        if (! is_array($order['lines']) || $order['lines'] === [] || ! array_is_list($order['lines'])) {
            $this->fail("{$where}: lines must be a non-empty list");

            return false;
        }
        $gross = $discount = $net = 0;
        foreach ($order['lines'] as $i => $line) {
            if (! $this->hasKeys("{$where} lines[{$i}]", $line, Schema::LINE)
                || ! $this->integers("{$where} lines[{$i}]", $line, ['quantity', 'unit_price', 'discount', 'net'])) {
                return false;
            }
            if ($line['line_ref'] !== (string) ($i + 1)) {
                $this->fail("{$where}: lines[{$i}].line_ref should be \"".($i + 1).'"');
            }
            if (! is_string($line['item_ref']) || ! isset($this->items[$line['item_ref']])) {
                $this->fail("{$where}: lines[{$i}].item_ref ".json_encode($line['item_ref']).' is not in menu_items.jsonl');
            }
            if ($line['quantity'] < 1 || $line['unit_price'] < 0 || $line['discount'] < 0) {
                $this->fail("{$where}: lines[{$i}] needs quantity ≥ 1 and no negative price or discount");
            }
            if ($line['net'] !== $line['quantity'] * $line['unit_price'] - $line['discount']) {
                $this->fail("{$where}: lines[{$i}].net is not quantity × unit_price − discount");
            }
            $gross += $line['quantity'] * $line['unit_price'];
            $discount += $line['discount'];
            $net += $line['net'];
        }

        $totals = $order['totals'];
        if (! $this->hasKeys("{$where} totals", $totals, Schema::TOTALS)
            || ! $this->integers("{$where} totals", $totals, ['gross', 'discount', 'net', 'service_charge', 'tax', 'rounding', 'collected'])) {
            return false;
        }
        if ($totals['currency'] !== $this->manifest->currency()) {
            $this->fail("{$where}: totals.currency is not the Tenant's {$this->manifest->currency()}");
        }
        if ($totals['gross'] !== $gross || $totals['discount'] !== $discount) {
            $this->fail("{$where}: totals.gross and totals.discount must be the lines' sums");
        }
        if ($totals['net'] !== $net || $totals['net'] !== $totals['gross'] - $totals['discount']) {
            $this->fail("{$where}: totals.net must equal Σ line.net and gross − discount");
        }
        if ($totals['collected'] !== $totals['net'] + $totals['service_charge'] + $totals['tax'] + $totals['rounding']) {
            $this->fail("{$where}: net + service_charge + tax + rounding must equal collected");
        }

        $payments = $order['payments'];
        if (! is_array($payments) || ! array_is_list($payments)) {
            $this->fail("{$where}: payments must be a list");

            return false;
        }
        $paid = 0;
        $cash = false;
        foreach ($payments as $i => $payment) {
            if (! $this->hasKeys("{$where} payments[{$i}]", $payment, Schema::PAYMENT)
                || ! $this->integers("{$where} payments[{$i}]", $payment, ['amount'])) {
                return false;
            }
            $paid += $payment['amount'];
            $cash = $cash || $payment['method'] === 'cash';
        }

        if ($order['status'] === Schema::STATUS_VOIDED) {
            if ($payments !== []) {
                $this->fail("{$where}: a voided order has no payments");
            }
        } elseif ($payments === [] || $paid !== $totals['collected']) {
            $this->fail("{$where}: a completed order's payments must add up to collected");
        }
        if (! $cash && $totals['rounding'] !== 0) {
            $this->fail("{$where}: rounding is only for cash payments");
        }
        if ($cash && (abs($totals['rounding']) > 2 || $totals['collected'] % 5 !== 0)) {
            $this->fail("{$where}: a cash payment rounds collected to 5 sen, by at most 2 sen");
        }

        return true;
    }

    private function checkExpected(ExpectedTotals $recomputed): void
    {
        try {
            $expected = $this->reader->expected();
        } catch (InvalidDemoTenant $e) {
            $this->fail($e->getMessage());

            return;
        }
        $file = $this->manifest->path('expected');
        if (! $this->hasKeys($file, $expected, Schema::EXPECTED) || ! is_array($expected['days'])) {
            return;
        }
        if ($expected['format_version'] !== $this->manifest->formatVersion()) {
            $this->fail("{$file}: format_version is not the manifest's {$this->manifest->formatVersion()}");
        }

        $want = $recomputed->document()['days'];
        $got = $expected['days'];
        if (count($got) !== count($want)) {
            $this->fail("{$file}: ".count($got).' days, but the period and outlets make '.count($want));
        }
        foreach ($want as $i => $row) {
            if (! isset($got[$i])) {
                break;
            }
            if (! $this->hasKeys("{$file} days[{$i}]", $got[$i], Schema::EXPECTED_DAY)) {
                continue;
            }
            if ($got[$i] !== $row) {
                $this->fail("{$file} days[{$i}] ({$row['outlet_ref']}, {$row['business_date']}) does not match orders.jsonl: expected "
                    .json_encode($row).', got '.json_encode($got[$i]));
            }
        }
    }

    /** @return \Generator<string, array> "file line N" → decoded object; undecodable lines are reported and skipped */
    private function decoded(string $file): \Generator
    {
        $name = $this->manifest->path($file);
        foreach ($this->reader->lines($file) as $number => $line) {
            try {
                yield "{$name} line {$number}" => Json::decodeObject($line);
            } catch (\JsonException $e) {
                $this->fail("{$name} line {$number}: not a JSON object ({$e->getMessage()})");
            }
        }
    }

    private function checkRows(string $file, int $rows): void
    {
        if ($rows !== $this->manifest->rows($file)) {
            $this->fail("{$this->manifest->path($file)}: {$rows} rows, but the manifest says {$this->manifest->rows($file)}");
        }
    }

    /** @param list<string> $keys */
    private function hasKeys(string $where, mixed $object, array $keys): bool
    {
        if (! is_array($object) || (array_is_list($object) && $object !== [])) {
            $this->fail("{$where}: must be an object");

            return false;
        }
        $actual = array_keys($object);
        $ok = $this->exactKeys
            ? $actual === $keys
            : array_values(array_intersect($actual, $keys)) === $keys;
        if (! $ok) {
            $this->fail("{$where}: keys must be ".implode(', ', $keys).' in that order (got '.implode(', ', $actual).')');
        }

        return $ok;
    }

    /** @param list<string> $keys */
    private function integers(string $where, array $object, array $keys): bool
    {
        foreach ($keys as $key) {
            if (! is_int($object[$key])) {
                $this->fail("{$where}: {$key} must be a whole number of minor units (got ".json_encode($object[$key]).')');

                return false;
            }
        }

        return true;
    }

    private function localTime(string $where, string $key, mixed $value, \DateTimeZone $timezone): ?\DateTimeImmutable
    {
        $time = is_string($value) ? \DateTimeImmutable::createFromFormat('!'.Schema::DATETIME, $value) : false;
        if ($time === false || $time->setTimezone($timezone)->format(Schema::DATETIME) !== $value) {
            $this->fail("{$where}: {$key} ".json_encode($value)." must be Y-m-d\\TH:i:sP in the outlet's time zone");

            return null;
        }

        return $time->setTimezone($timezone);
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : json_encode($value);
    }

    private function fail(string $reason): void
    {
        if (count($this->reasons) < self::MAX_REASONS) {
            $this->reasons[] = $reason;
        } else {
            $this->unlisted++;
        }
    }
}
