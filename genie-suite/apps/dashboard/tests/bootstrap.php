<?php

use Genie\Testing\WorktreeDatabases;

require __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../../../packages/testing/WorktreeDatabases.php';

// A linked worktree gets its own test database, so its runs never wipe another worktree's. The test warehouse pool_1
// is the test database itself (tests/TestCase.php): both name genie_testing, and both get the same suffix.
// EIOS_DB_DATABASE stays shared: it is the read-only `postgres` database, not a test database.
WorktreeDatabases::apply(dirname(__DIR__), ['DB_DATABASE', 'WAREHOUSE_POOL_1_DATABASE']);
