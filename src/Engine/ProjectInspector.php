<?php

declare(strict_types=1);

namespace Flow\LaravelFlow\Engine;

/**
 * Detects repository tools and features for workflow generation.
 */
class ProjectInspector
{
    /**
     * Build a profile from a repository path.
     */
    public function detect(string $rootPath): ProjectProfile
    {
        $rootPath = rtrim($rootPath, DIRECTORY_SEPARATOR);
        $composerPackages = $this->composerPackages($rootPath);

        $usesPest = $this->hasComposerPackage($composerPackages, 'pestphp/pest')
            || is_file($rootPath.'/tests/Pest.php');

        $usesPhpUnit = $this->hasComposerPackage($composerPackages, 'phpunit/phpunit')
            || is_file($rootPath.'/phpunit.xml')
            || is_file($rootPath.'/phpunit.xml.dist');

        $hasPhpStan = $this->hasComposerPackage($composerPackages, 'phpstan/phpstan')
            || $this->hasComposerPackage($composerPackages, 'nunomaduro/larastan')
            || is_file($rootPath.'/phpstan.neon')
            || is_file($rootPath.'/phpstan.neon.dist');

        $hasPint = $this->hasComposerPackage($composerPackages, 'laravel/pint');
        $hasNode = is_file($rootPath.'/package.json');
        $hasVite = is_file($rootPath.'/vite.config.js')
            || is_file($rootPath.'/vite.config.ts')
            || is_file($rootPath.'/vite.config.mjs')
            || is_file($rootPath.'/vite.config.cjs');

        $workflowsDir = $rootPath.'/.github/workflows';
        $existingWorkflowFiles = $this->existingWorkflowFiles($rootPath, $workflowsDir);

        return new ProjectProfile(
            rootPath: $rootPath,
            usesPest: $usesPest,
            usesPhpUnit: $usesPhpUnit,
            hasPhpStan: $hasPhpStan,
            hasPint: $hasPint,
            hasNode: $hasNode,
            hasVite: $hasVite,
            hasWorkflowsDir: is_dir($workflowsDir),
            hasMainBranch: $this->branchExists($rootPath, 'main'),
            hasPreviewBranch: $this->branchExists($rootPath, 'preview'),
            existingWorkflowFiles: $existingWorkflowFiles,
            targetBranches: ['main', 'preview'],
        );
    }

    /**
     * @return array<string>
     */
    private function existingWorkflowFiles(string $rootPath, string $workflowsDir): array
    {
        if (! is_dir($workflowsDir)) {
            return [];
        }

        $matches = glob($workflowsDir.'/*.{yml,yaml}', GLOB_BRACE) ?: [];

        $files = array_values(array_map(
            static fn (string $file): string => str_replace($rootPath.DIRECTORY_SEPARATOR, '', $file),
            $matches,
        ));

        sort($files);

        return $files;
    }

    /**
     * @return array<string, mixed>
     */
    private function composerPackages(string $rootPath): array
    {
        $composerPath = $rootPath.'/composer.json';

        if (! is_file($composerPath)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($composerPath), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $composer
     */
    private function hasComposerPackage(array $composer, string $package): bool
    {
        $require = $composer['require'] ?? [];
        $requireDev = $composer['require-dev'] ?? [];

        return (is_array($require) && array_key_exists($package, $require))
            || (is_array($requireDev) && array_key_exists($package, $requireDev));
    }

    /**
     * Detect branch existence without shelling out to git.
     */
    private function branchExists(string $rootPath, string $branch): bool
    {
        $gitPath = $rootPath.'/.git';

        if (! is_dir($gitPath) && ! is_file($gitPath)) {
            return false;
        }

        $headRef = $gitPath.'/refs/heads/'.$branch;
        if (is_file($headRef)) {
            return true;
        }

        $packedRefs = $gitPath.'/packed-refs';
        if (! is_file($packedRefs)) {
            return false;
        }

        $content = (string) file_get_contents($packedRefs);

        return str_contains($content, 'refs/heads/'.$branch);
    }
}
