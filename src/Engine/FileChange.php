<?php

declare(strict_types=1);

namespace Flow\LaravelFlow\Engine;

/**
 * Represents one workflow file write decision.
 */
class FileChange
{
    /**
     * Create a file change record.
     */
    public function __construct(
        public readonly string $path,
        public readonly string $action,
        public readonly string $message,
    ) {
    }
}
