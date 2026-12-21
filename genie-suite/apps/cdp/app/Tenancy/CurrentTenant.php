<?php

namespace App\Tenancy;

use Closure;

/**
 * The Tenant whose data this request or job works on. It is a scoped singleton, so it starts empty for every
 * request and queued job (and under Octane). SetCurrentTenant fills it from the signed-in identity; a job sets it
 * from the Tenant ID it carries, with run().
 */
final class CurrentTenant
{
    private ?int $id = null;

    /**
     * Run the callback as the given Tenant, then restore whichever Tenant was current before.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(int $tenantId, Closure $callback): mixed
    {
        $current = app(self::class);
        $previous = $current->id;
        $current->id = $tenantId;

        try {
            return $callback();
        } finally {
            $current->id = $previous;
        }
    }

    public function set(?int $tenantId): void
    {
        $this->id = $tenantId;
    }

    public function has(): bool
    {
        return $this->id !== null;
    }

    /**
     * @throws TenantNotSet
     */
    public function id(): int
    {
        return $this->id ?? throw new TenantNotSet;
    }
}
