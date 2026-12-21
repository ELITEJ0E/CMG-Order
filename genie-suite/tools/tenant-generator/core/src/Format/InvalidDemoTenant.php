<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Format;

/** A Demo Tenant directory that cannot be read, or that fails verification. reasons() lists every problem found. */
final class InvalidDemoTenant extends \RuntimeException
{
    /** @param list<string> $reasons */
    private function __construct(string $message, private readonly array $reasons)
    {
        parent::__construct($message);
    }

    public static function because(string $reason): self
    {
        return new self($reason, [$reason]);
    }

    /** @param non-empty-list<string> $reasons */
    public static function withReasons(string $directory, array $reasons): self
    {
        $count = count($reasons);

        return new self(
            "{$directory} is not a valid Demo Tenant ({$count} ".($count === 1 ? 'problem' : 'problems')."):\n- ".implode("\n- ", $reasons),
            $reasons,
        );
    }

    /** @return list<string> */
    public function reasons(): array
    {
        return $this->reasons;
    }

    /**
     * Why $directory is not a valid Demo Tenant in one line: its first $shown problems, and how to list them all.
     */
    public function summary(string $directory, int $shown = 3): string
    {
        $more = count($this->reasons) - $shown;

        return "{$directory} is not a valid Demo Tenant: ".implode('; ', array_slice($this->reasons, 0, $shown))
            .($more > 0 ? " (and {$more} more: php tools/tenant-generator/tenant-generator verify {$directory})" : '');
    }
}
