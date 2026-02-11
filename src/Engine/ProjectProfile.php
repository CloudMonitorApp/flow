<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Engine;

/**
 * Immutable repository capability profile used by workflow generation.
 */
class ProjectProfile
{
    /**
     * @param  array<string>  $existingWorkflowFiles
     * @param  array<string>  $targetBranches
     * @param  array<string>  $pathRepositories
     */
    public function __construct(
        public readonly string $rootPath,
        public readonly bool $usesPest,
        public readonly bool $usesPhpUnit,
        public readonly bool $hasPhpStan,
        public readonly bool $hasPint,
        public readonly bool $hasNode,
        public readonly bool $hasVite,
        public readonly string $flowPhpVersion,
        public readonly string $flowPhpVersionSource,
        public readonly ?string $flowPhpVersionWarning,
        public readonly bool $hasWorkflowsDir,
        public readonly bool $hasMainBranch,
        public readonly bool $hasPreviewBranch,
        public readonly array $existingWorkflowFiles = [],
        public readonly array $targetBranches = ['main', 'preview'],
        public readonly array $pathRepositories = [],
    ) {
    }

    /**
     * Determine whether any PHP test runner is available.
     */
    public function hasTests(): bool
    {
        return $this->usesPest || $this->usesPhpUnit;
    }

    /**
     * Convert profile details into scalar output values.
     *
     * @return array<string, bool|string|array<string>>
     */
    public function toArray(): array
    {
        return [
            'rootPath' => $this->rootPath,
            'usesPest' => $this->usesPest,
            'usesPhpUnit' => $this->usesPhpUnit,
            'hasPhpStan' => $this->hasPhpStan,
            'hasPint' => $this->hasPint,
            'hasNode' => $this->hasNode,
            'hasVite' => $this->hasVite,
            'flowPhpVersion' => $this->flowPhpVersion,
            'flowPhpVersionSource' => $this->flowPhpVersionSource,
            'flowPhpVersionWarning' => $this->flowPhpVersionWarning ?? '',
            'hasWorkflowsDir' => $this->hasWorkflowsDir,
            'hasMainBranch' => $this->hasMainBranch,
            'hasPreviewBranch' => $this->hasPreviewBranch,
            'targetBranches' => $this->targetBranches,
            'existingWorkflowFiles' => $this->existingWorkflowFiles,
            'pathRepositories' => $this->pathRepositories,
        ];
    }
}
