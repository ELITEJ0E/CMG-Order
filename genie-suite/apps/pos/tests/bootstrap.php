<?php

use Genie\Testing\WorktreeDatabases;

require __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/../../../packages/testing/WorktreeDatabases.php';

// A linked worktree gets its own test database, so its runs never wipe another worktree's. Under --parallel,
// Genie\Testing\ParallelDatabases names each worker's copy from it.
WorktreeDatabases::apply(dirname(__DIR__), ['DB_DATABASE']);
