<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Testing;

/**
 * Abstraction for running system commands.
 */
interface ProcessRunner
{
    /**
     * Execute a command in a working directory.
     *
     * @param  array<string>  $command
     * @param  array<string, string>  $env
     */
    public function run(array $command, string $cwd, array $env = []): ProcessResult;
}
