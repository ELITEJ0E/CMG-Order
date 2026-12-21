<?php

use Genie\Auth\Tests\ApiModeTestCase;
use Genie\Auth\Tests\LocalModeTestCase;
use Genie\Auth\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

pest()->extend(TestCase::class)->in('Unit');
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature/Sso');
pest()->extend(LocalModeTestCase::class)->in('Feature/Local');
pest()->extend(ApiModeTestCase::class)->in('Feature/Api');
pest()->extend(TestCase::class)->in('Feature/Tenants');
