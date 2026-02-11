<?php

declare(strict_types=1);

namespace Flow\LaravelFlow\Commands\Concerns;

use Flow\LaravelFlow\Engine\FileChange;
use Flow\LaravelFlow\Engine\ProjectProfile;

/**
 * Shared command output helpers.
 */
trait InteractsWithFlow
{
    private function printProfile(ProjectProfile $profile): void
    {
        $rows = [
            ['Root Path', $profile->rootPath],
            ['Pest', $profile->usesPest ? 'yes' : 'no'],
            ['PHPUnit', $profile->usesPhpUnit ? 'yes' : 'no'],
            ['PHPStan/Larastan', $profile->hasPhpStan ? 'yes' : 'no'],
            ['Pint', $profile->hasPint ? 'yes' : 'no'],
            ['Node.js', $profile->hasNode ? 'yes' : 'no'],
            ['Vite config', $profile->hasVite ? 'yes' : 'no'],
            ['Existing workflows', $profile->existingWorkflowFiles === [] ? 'none' : implode(', ', $profile->existingWorkflowFiles)],
        ];

        $this->table(['Signal', 'Detected'], $rows);
    }

    /**
     * @param  array<FileChange>  $changes
     */
    private function printChanges(array $changes): void
    {
        $rows = array_map(
            static fn (FileChange $change): array => [$change->path, $change->action, $change->message],
            $changes,
        );

        $this->table(['File', 'Action', 'Details'], $rows);
    }
}
