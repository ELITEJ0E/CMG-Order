<?php

namespace Tests\Sso;

use Tests\TestCase;

/**
 * Boots the app with GENIE_AUTH_MODE=sso. The mode decides which routes exist,
 * so it has to be set before the application boots, not per test.
 */
abstract class SsoTestCase extends TestCase
{
    public function createApplication()
    {
        $_ENV['GENIE_AUTH_MODE'] = $_SERVER['GENIE_AUTH_MODE'] = 'sso';

        try {
            return parent::createApplication();
        } finally {
            unset($_ENV['GENIE_AUTH_MODE'], $_SERVER['GENIE_AUTH_MODE']);
        }
    }
}
