<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Testing;

/**
 * Generates an act-specific Composer manifest when path repositories are present.
 */
class ActComposerFileGenerator
{
    /**
     * @param  array<string>  $pathRepositories
     */
    public function generate(string $rootPath, array $pathRepositories, string $replacementVersion = 'dev-main'): bool
    {
        if ($pathRepositories === []) {
            return false;
        }

        $composerPath = rtrim($rootPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'composer.json';
        if (! is_file($composerPath)) {
            return false;
        }

        $composer = json_decode((string) file_get_contents($composerPath), true);
        if (! is_array($composer)) {
            return false;
        }

        $packageNames = $this->resolvePathRepositoryPackageNames($rootPath, $pathRepositories);
        if ($packageNames === []) {
            $packageNames = $this->pathRepositoryPackageNamesFromLock($rootPath);
        }

        $composer['repositories'] = $this->filterNonPathRepositories($composer['repositories'] ?? []);
        if ($composer['repositories'] === []) {
            unset($composer['repositories']);
        }

        $this->rewritePackageVersions($composer, 'require', $packageNames, $replacementVersion);
        $this->rewritePackageVersions($composer, 'require-dev', $packageNames, $replacementVersion);

        $actComposerPath = rtrim($rootPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'.github/act/composer.json';
        $actComposerDirectory = dirname($actComposerPath);
        if (! is_dir($actComposerDirectory)) {
            mkdir($actComposerDirectory, 0777, true);
        }

        $encoded = json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (! is_string($encoded)) {
            return false;
        }

        file_put_contents($actComposerPath, $encoded."\n");

        return true;
    }

    /**
     * @param  array<mixed>  $repositories
     * @return array<mixed>
     */
    private function filterNonPathRepositories(array $repositories): array
    {
        $filtered = [];

        foreach ($repositories as $repository) {
            if (! is_array($repository)) {
                $filtered[] = $repository;

                continue;
            }

            if (($repository['type'] ?? null) === 'path') {
                continue;
            }

            $filtered[] = $repository;
        }

        return array_values($filtered);
    }

    /**
     * @param  array<string, mixed>  $composer
     * @param  array<string>  $packageNames
     */
    private function rewritePackageVersions(array &$composer, string $section, array $packageNames, string $replacementVersion): void
    {
        if (! isset($composer[$section]) || ! is_array($composer[$section])) {
            return;
        }

        foreach ($packageNames as $packageName) {
            if (array_key_exists($packageName, $composer[$section])) {
                $composer[$section][$packageName] = $replacementVersion;
            }
        }
    }

    /**
     * @param  array<string>  $pathRepositories
     * @return array<string>
     */
    private function resolvePathRepositoryPackageNames(string $rootPath, array $pathRepositories): array
    {
        $packageNames = [];

        foreach ($pathRepositories as $repositoryPath) {
            $composerPath = $this->resolveComposerPath($rootPath, $repositoryPath);
            if ($composerPath === null) {
                continue;
            }

            $decoded = json_decode((string) file_get_contents($composerPath), true);
            $name = is_array($decoded) ? ($decoded['name'] ?? null) : null;

            if (! is_string($name) || trim($name) === '') {
                continue;
            }

            $packageNames[] = trim($name);
        }

        return array_values(array_unique($packageNames));
    }

    private function resolveComposerPath(string $rootPath, string $repositoryPath): ?string
    {
        $repositoryPath = trim($repositoryPath);
        if ($repositoryPath === '') {
            return null;
        }

        $fullPath = $repositoryPath;
        if (! str_starts_with($fullPath, DIRECTORY_SEPARATOR)) {
            $fullPath = rtrim($rootPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$repositoryPath;
        }

        $composerPath = rtrim($fullPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'composer.json';

        if (strpbrk($fullPath, '*?[]{}') !== false) {
            $matches = glob(rtrim($fullPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'composer.json') ?: [];

            return isset($matches[0]) && is_string($matches[0]) && is_file($matches[0]) ? $matches[0] : null;
        }

        return is_file($composerPath) ? $composerPath : null;
    }

    /**
     * @return array<string>
     */
    private function pathRepositoryPackageNamesFromLock(string $rootPath): array
    {
        $lockPath = rtrim($rootPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'composer.lock';
        if (! is_file($lockPath)) {
            return [];
        }

        $lock = json_decode((string) file_get_contents($lockPath), true);
        if (! is_array($lock)) {
            return [];
        }

        $packageNames = [];
        foreach (['packages', 'packages-dev'] as $section) {
            $packages = $lock[$section] ?? [];
            if (! is_array($packages)) {
                continue;
            }

            foreach ($packages as $package) {
                if (! is_array($package)) {
                    continue;
                }

                $dist = $package['dist'] ?? null;
                if (! is_array($dist) || ($dist['type'] ?? null) !== 'path') {
                    continue;
                }

                $name = $package['name'] ?? null;
                if (! is_string($name) || trim($name) === '') {
                    continue;
                }

                $packageNames[] = trim($name);
            }
        }

        return array_values(array_unique($packageNames));
    }
}
