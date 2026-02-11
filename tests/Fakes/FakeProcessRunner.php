<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Tests\Fakes;

use CloudMonitorApp\Flow\Testing\ProcessResult;
use CloudMonitorApp\Flow\Testing\ProcessRunner;

/**
 * Configurable fake process runner for command tests.
 */
class FakeProcessRunner implements ProcessRunner
{
    /**
     * @var array<string, ProcessResult>
     */
    private array $results = [];

    /**
     * @var array<int, array{command: array<string>, cwd: string, env: array<string, string>}>
     */
    public array $calls = [];

    public function when(array $command, ProcessResult $result): self
    {
        $this->results[$this->key($command)] = $result;

        return $this;
    }

    /**
     * @param  array<string>  $command
     * @param  array<string, string>  $env
     */
    public function run(array $command, string $cwd, array $env = []): ProcessResult
    {
        $this->calls[] = [
            'command' => $command,
            'cwd' => $cwd,
            'env' => $env,
        ];

        return $this->results[$this->key($command)] ?? new ProcessResult(1, '', 'Unexpected command: '.$this->key($command));
    }

    /**
     * @param  array<string>  $command
     */
    private function key(array $command): string
    {
        return implode("\0", $command);
    }
}
