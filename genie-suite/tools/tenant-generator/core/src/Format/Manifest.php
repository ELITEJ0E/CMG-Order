<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Format;

/**
 * manifest.json: what produced a Demo Tenant, its period and Tenant, and each file's path, row count and hash.
 * fromArray() checks the shape and refuses another format or an unreadable major version; toArray() gives the
 * keys in the format's order.
 */
final class Manifest
{
    /**
     * @param  array{name: string, version: string}  $generator
     * @param  array{name: string, sha256: string}  $archetype
     * @param  array{from: string, to: string, days: int}  $period
     * @param  array{tenant_ref: string, brand_name: string, restaurant_type: string, currency: string, timezone: string}  $tenant
     * @param  array<string, array{path: string, rows?: int, sha256: string}>  $files  keyed outlets, menu_items, customers, orders, expected
     */
    private function __construct(
        private readonly string $format,
        private readonly string $formatVersion,
        private readonly array $generator,
        private readonly array $archetype,
        private readonly int $randomSeed,
        private readonly string $anchorDate,
        private readonly array $period,
        private readonly array $tenant,
        private readonly array $files,
    ) {}

    /** @param array<mixed> $data as decoded from manifest.json */
    public static function fromArray(array $data): self
    {
        $format = $data['format'] ?? null;
        if ($format !== FormatVersion::FORMAT) {
            throw InvalidDemoTenant::because('manifest.json: format must be "'.FormatVersion::FORMAT.'" (got '.json_encode($format).')');
        }
        $version = $data['format_version'] ?? null;
        if (! is_string($version) || ! FormatVersion::isReadable($version)) {
            throw InvalidDemoTenant::because('manifest.json: format_version '.json_encode($version).' cannot be read by a reader of format '.FormatVersion::CURRENT.' (only the same major version)');
        }

        $files = [];
        foreach (array_keys(Schema::FILES) as $name) {
            $file = self::object($data, "files.{$name}");
            $files[$name] = ['path' => self::fileName($file, "files.{$name}.path")];
            if ($name !== 'expected') {
                $files[$name]['rows'] = self::int($file, 'rows', "files.{$name}.rows", 0);
            }
            $files[$name]['sha256'] = self::string($file, 'sha256', "files.{$name}.sha256", '/^[0-9a-f]{64}$/');
        }

        $period = self::object($data, 'period');
        $tenant = self::object($data, 'tenant');
        $generator = self::object($data, 'generator');
        $archetype = self::object($data, 'archetype');

        return new self(
            format: $format,
            formatVersion: $version,
            generator: [
                'name' => self::string($generator, 'name', 'generator.name'),
                'version' => self::string($generator, 'version', 'generator.version'),
            ],
            archetype: [
                'name' => self::string($archetype, 'name', 'archetype.name'),
                'sha256' => self::string($archetype, 'sha256', 'archetype.sha256', '/^[0-9a-f]{64}$/'),
            ],
            randomSeed: self::int($data, 'random_seed', 'random_seed'),
            anchorDate: self::date($data, 'anchor_date', 'anchor_date'),
            period: [
                'from' => self::date($period, 'from', 'period.from'),
                'to' => self::date($period, 'to', 'period.to'),
                'days' => self::int($period, 'days', 'period.days', 1),
            ],
            tenant: self::tenant($tenant),
            files: $files,
        );
    }

    /** @return array<string, mixed> in the format's key order */
    public function toArray(): array
    {
        return [
            'format' => $this->format,
            'format_version' => $this->formatVersion,
            'generator' => $this->generator,
            'archetype' => $this->archetype,
            'random_seed' => $this->randomSeed,
            'anchor_date' => $this->anchorDate,
            'period' => $this->period,
            'tenant' => $this->tenant,
            'files' => $this->files,
        ];
    }

    public function toJson(): string
    {
        return Json::document($this->toArray());
    }

    public function formatVersion(): string
    {
        return $this->formatVersion;
    }

    public function generatorVersion(): string
    {
        return $this->generator['version'];
    }

    public function archetypeName(): string
    {
        return $this->archetype['name'];
    }

    public function archetypeSha256(): string
    {
        return $this->archetype['sha256'];
    }

    public function randomSeed(): int
    {
        return $this->randomSeed;
    }

    public function anchorDate(): string
    {
        return $this->anchorDate;
    }

    public function periodFrom(): string
    {
        return $this->period['from'];
    }

    public function periodTo(): string
    {
        return $this->period['to'];
    }

    public function days(): int
    {
        return $this->period['days'];
    }

    /** @return list<string> every business date of the period, ascending */
    public function dates(): array
    {
        $dates = [];
        $date = new \DateTimeImmutable($this->period['from'].'T00:00:00Z');
        for ($i = 0; $i < $this->period['days']; $i++) {
            $dates[] = $date->format('Y-m-d');
            $date = $date->modify('+1 day');
        }

        return $dates;
    }

    public function tenantRef(): string
    {
        return $this->tenant['tenant_ref'];
    }

    public function brandName(): string
    {
        return $this->tenant['brand_name'];
    }

    /** kopitiam, cafe, bubble_tea, family_restaurant, mamak, or a type a later 0.x adds. */
    public function restaurantType(): string
    {
        return $this->tenant['restaurant_type'];
    }

    public function currency(): string
    {
        return $this->tenant['currency'];
    }

    public function timezone(): string
    {
        return $this->tenant['timezone'];
    }

    /** @param 'outlets'|'menu_items'|'customers'|'orders'|'expected' $file */
    public function path(string $file): string
    {
        return $this->files[$file]['path'] ?? throw new \InvalidArgumentException("No file '{$file}' in the format");
    }

    /** @param 'outlets'|'menu_items'|'customers'|'orders' $file */
    public function rows(string $file): int
    {
        return $this->files[$file]['rows'] ?? throw new \InvalidArgumentException("The format counts no rows for '{$file}'");
    }

    /** @param 'outlets'|'menu_items'|'customers'|'orders'|'expected' $file */
    public function sha256(string $file): string
    {
        return $this->files[$file]['sha256'] ?? throw new \InvalidArgumentException("No file '{$file}' in the format");
    }

    /** @return array<mixed> */
    private static function object(array $data, string $path): array
    {
        $value = $data;
        foreach (explode('.', $path) as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }
        if (! is_array($value)) {
            throw InvalidDemoTenant::because("manifest.json: {$path} must be an object");
        }

        return $value;
    }

    /**
     * The tenant object, keys in Schema::TENANT's order. restaurant_type is only checked for shape, not against
     * today's list of types, so a later 0.x can add types.
     *
     * @return array{tenant_ref: string, brand_name: string, restaurant_type: string, currency: string, timezone: string}
     */
    private static function tenant(array $tenant): array
    {
        $patterns = ['restaurant_type' => '/^[a-z][a-z_]*$/', 'currency' => '/^[A-Z]{3}$/'];
        $fields = [];
        foreach (Schema::TENANT as $key) {
            $fields[$key] = self::string($tenant, $key, "tenant.{$key}", $patterns[$key] ?? null);
        }

        return $fields;
    }

    private static function string(array $data, string $key, string $path, ?string $pattern = null): string
    {
        $value = $data[$key] ?? null;
        if (! is_string($value) || $value === '' || ($pattern !== null && preg_match($pattern, $value) !== 1)) {
            throw InvalidDemoTenant::because("manifest.json: {$path} is missing or malformed (got ".json_encode($value).')');
        }

        return $value;
    }

    private static function int(array $data, string $key, string $path, ?int $min = null): int
    {
        $value = $data[$key] ?? null;
        if (! is_int($value) || ($min !== null && $value < $min)) {
            throw InvalidDemoTenant::because("manifest.json: {$path} must be a whole number".($min === null ? '' : " ≥ {$min}").' (got '.json_encode($value).')');
        }

        return $value;
    }

    private static function date(array $data, string $key, string $path): string
    {
        $value = self::string($data, $key, $path, '/^\d{4}-\d{2}-\d{2}$/');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            throw InvalidDemoTenant::because("manifest.json: {$path} is not a date (got \"{$value}\")");
        }

        return $value;
    }

    /** A bare file name inside the directory: never a path that could leave it. */
    private static function fileName(array $file, string $path): string
    {
        $value = self::string($file, 'path', $path);
        if ($value !== basename($value) || $value === '.' || $value === '..' || str_contains($value, '\\')) {
            throw InvalidDemoTenant::because("manifest.json: {$path} must be a file name in the same directory (got \"{$value}\")");
        }

        return $value;
    }
}
