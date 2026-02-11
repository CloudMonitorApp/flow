<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Engine;

/**
 * Workflow writer execution options.
 */
class WriteOptions
{
    /**
     * Create a workflow write options payload.
     */
    public function __construct(
        public readonly string $rootPath,
        public readonly bool $dryRun = false,
        public readonly bool $force = false,
        public readonly bool $managedOnly = false,
    ) {
    }
}
