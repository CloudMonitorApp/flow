<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Commands\Concerns;

use CloudMonitorApp\Flow\Engine\FileChange;
use CloudMonitorApp\Flow\Engine\ProjectProfile;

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
            ['Resolved PHP version', $profile->flowPhpVersion],
            ['PHP resolver source', $profile->flowPhpVersionSource],
            ['Main branch present', $profile->hasMainBranch ? 'yes' : 'no'],
            ['Preview branch present', $profile->hasPreviewBranch ? 'yes' : 'no'],
            ['Target branches', implode(', ', $profile->targetBranches)],
            ['Existing workflows', $profile->existingWorkflowFiles === [] ? 'none' : implode(', ', $profile->existingWorkflowFiles)],
            ['Composer path repositories', $profile->pathRepositories === [] ? 'none' : implode(', ', $profile->pathRepositories)],
        ];

        $this->table(['Signal', 'Detected'], $rows);

        if ($profile->flowPhpVersionWarning !== null) {
            $this->components->warn($profile->flowPhpVersionWarning);
        }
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
