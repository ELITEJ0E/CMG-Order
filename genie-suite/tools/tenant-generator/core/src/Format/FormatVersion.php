<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Format;

/** The Demo Tenant format's name and version. A reader accepts any minor version of its own major. */
final class FormatVersion
{
    public const FORMAT = 'genie.demo-tenant';

    public const CURRENT = '0.1';

    public static function isReadable(string $version): bool
    {
        return preg_match('/^(\d+)\.\d+$/', $version, $match) === 1
            && $match[1] === explode('.', self::CURRENT)[0];
    }
}
