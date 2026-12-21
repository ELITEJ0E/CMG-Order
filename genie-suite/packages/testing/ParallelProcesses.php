<?php

namespace Genie\Testing;

use Pest\Contracts\Plugins\HandlesArguments;

/**
 * Runs every app's `--parallel` tests on 4 workers, unless the run names its own count.
 *
 * Without `--processes`, ParaTest starts one worker per CPU core (12 on a developer's Mac). Every worker copies the
 * app's test databases (three in the CDP) and holds connections to them, so a 12-worker run took most of Postgres's
 * 100 connections, and failed while another checkout's tests or servers held the rest
 * ("Parallel runs" in docs/plans/multi-agent-development/plan.md).
 *
 * A Pest plugin, so it sees every entry point: `php artisan test --parallel` (Collision starts `pest --parallel`),
 * `vendor/bin/pest --parallel` and `composer test`. Pest runs plugins from outside its own namespace before its
 * Parallel plugin hands the arguments to ParaTest. Each app lists it in its composer.json (`extra.pest.plugins`), and
 * `composer dump-autoload` writes it into vendor/pest-plugins.json.
 */
final class ParallelProcesses implements HandlesArguments
{
    public const WORKERS = 4;

    /**
     * Pest runs these serially even with `--parallel` (Pest\Plugins\Parallel::UNSUPPORTED_ARGUMENTS, private), and
     * passes the rest on to PHPUnit, which refuses `--processes`. ParallelProcessesTest checks the list against Pest's.
     */
    public const SERIAL_UNDER_PEST = ['--todo', '--todos', '--retry', '--notes', '--issue', '--pr', '--pull-request', '--flaky'];

    /**
     * @param  array<int, string>  $arguments
     * @return array<int, string>
     */
    public function handleArguments(array $arguments): array
    {
        // Pest's bin/pest takes `--todos`, `--flaky` and `--notes` out of the arguments plugins see, but its Parallel
        // plugin reads the command line itself: so does this.
        $commandLine = [...$arguments, ...($_SERVER['argv'] ?? [])];

        if (! self::isParallel($arguments) || self::namesProcesses($arguments) || self::runsSerially($commandLine)) {
            return $arguments;
        }

        $arguments[] = '--processes='.self::WORKERS;

        return $arguments;
    }

    /**
     * Pest's own test for a parallel run: `--parallel`, or its short form `-p`.
     *
     * @param  array<int, string>  $arguments
     */
    private static function isParallel(array $arguments): bool
    {
        return in_array('--parallel', $arguments, true) || in_array('-p', $arguments, true);
    }

    /**
     * An argument Pest answers with a serial run: `--flaky`, or `--issue=12` (its value after `=` or as the next word).
     *
     * @param  array<int, string>  $arguments
     */
    private static function runsSerially(array $arguments): bool
    {
        foreach ($arguments as $argument) {
            if (in_array(explode('=', $argument, 2)[0], self::SERIAL_UNDER_PEST, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * `--processes=8`, `--processes 8` or ParaTest's `--max-processes`: the run chose its own count.
     *
     * @param  array<int, string>  $arguments
     */
    private static function namesProcesses(array $arguments): bool
    {
        foreach ($arguments as $argument) {
            if (str_starts_with($argument, '--processes') || str_starts_with($argument, '--max-processes')) {
                return true;
            }
        }

        return false;
    }
}
