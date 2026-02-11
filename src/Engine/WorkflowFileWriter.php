<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Engine;

use CloudMonitorApp\Flow\Support\Flow;

/**
 * Handles safe workflow file writes with managed file protections.
 */
class WorkflowFileWriter
{
    /**
     * @param  array<string, string>  $workflows
     * @return array<FileChange>
     */
    public function write(array $workflows, WriteOptions $options): array
    {
        $changes = [];

        foreach ($workflows as $relativePath => $content) {
            $changes[] = $this->writeOne($relativePath, $content, $options);
        }

        return $changes;
    }

    private function writeOne(string $relativePath, string $content, WriteOptions $options): FileChange
    {
        $rootPath = rtrim($options->rootPath, DIRECTORY_SEPARATOR);
        $absolutePath = $rootPath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $normalizedContent = $this->normalizeNewlines($content);

        if (! is_file($absolutePath)) {
            if ($options->managedOnly && ! $options->force) {
                return new FileChange($relativePath, 'error', 'File is not Flow-managed (missing marker) and cannot be created during update.');
            }

            if ($options->dryRun) {
                return new FileChange($relativePath, 'plan:create', 'Would create new workflow file.');
            }

            $this->ensureDirectory(dirname($absolutePath));
            file_put_contents($absolutePath, $normalizedContent);

            return new FileChange($relativePath, 'created', 'Created workflow file.');
        }

        $existing = $this->normalizeNewlines((string) file_get_contents($absolutePath));

        if ($existing === $normalizedContent) {
            return new FileChange($relativePath, 'unchanged', 'Already up to date.');
        }

        $managed = $this->isManaged($existing);

        if ($options->managedOnly && ! $managed && ! $options->force) {
            return new FileChange($relativePath, 'error', 'File is not Flow-managed (missing marker). Use --force to overwrite.');
        }

        if (! $options->managedOnly && ! $managed && ! $options->force) {
            return new FileChange($relativePath, 'skipped', 'Existing unmanaged file left unchanged (use --force to overwrite).');
        }

        if ($options->dryRun) {
            return new FileChange($relativePath, 'plan:update', 'Would update existing workflow file and create backup.');
        }

        $this->backup($absolutePath, $existing);
        file_put_contents($absolutePath, $normalizedContent);

        return new FileChange($relativePath, 'updated', 'Updated workflow file and created backup.');
    }

    private function ensureDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
    }

    private function backup(string $absolutePath, string $existingContent): void
    {
        $backupPath = $absolutePath.'.bak';
        file_put_contents($backupPath, $existingContent);
    }

    private function isManaged(string $contents): bool
    {
        return str_contains($contents, Flow::MANAGED_MARKER);
    }

    private function normalizeNewlines(string $content): string
    {
        $content = str_replace(["\r\n", "\r"], "\n", $content);

        return rtrim($content, "\n")."\n";
    }
}
