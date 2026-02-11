<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Testing;

/**
 * Native process runner implementation using proc_open.
 */
class SystemProcessRunner implements ProcessRunner
{
    /**
     * @param  array<string>  $command
     * @param  array<string, string>  $env
     */
    public function run(array $command, string $cwd, array $env = []): ProcessResult
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open(
            $command,
            $descriptors,
            $pipes,
            $cwd,
            array_merge($_ENV, $env),
            ['bypass_shell' => true],
        );

        if (! is_resource($process)) {
            return new ProcessResult(1, '', 'Unable to start process.');
        }

        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        return new ProcessResult($exitCode, trim($stdout), trim($stderr));
    }
}
