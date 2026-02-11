<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Testing;

/**
 * Represents the result of executing an external process.
 */
class ProcessResult
{
    public function __construct(
        public readonly int $exitCode,
        public readonly string $stdout = '',
        public readonly string $stderr = '',
    ) {
    }

    /**
     * Determine whether the process completed successfully.
     */
    public function successful(): bool
    {
        return $this->exitCode === 0;
    }
}
