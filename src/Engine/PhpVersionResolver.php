<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Engine;

use DomainException;
use Throwable;

/**
 * Resolves the workflow PHP version from composer metadata using semver rules.
 */
class PhpVersionResolver
{
    /**
     * @param  array<string>  $candidates
     */
    public function __construct(
        private readonly array $candidates = ['8.2.0', '8.3.0', '8.4.0', '8.5.0'],
        private readonly SemverAdapter $semverAdapter = new ComposerSemverAdapter(),
    ) {
    }

    public function resolve(string $rootPath): PhpVersionResolution
    {
        $rootPath = rtrim($rootPath, DIRECTORY_SEPARATOR);
        $composer = $this->readJsonFile($rootPath.'/composer.json');
        $hasLockFile = is_file($rootPath.'/composer.lock');
        $lock = $hasLockFile ? $this->readJsonFile($rootPath.'/composer.lock') : [];

        $composerJsonConstraints = $this->composerJsonConstraints($composer);
        $lockConstraints = $this->lockConstraints($lock);
        $allConstraints = array_values(array_merge($composerJsonConstraints, $lockConstraints));

        $source = $hasLockFile ? 'composer.lock-derived' : 'composer.json-derived';
        $version = $this->pickCandidate($allConstraints);
        $composerJsonVersion = $this->pickCandidateOrNull($composerJsonConstraints);

        return new PhpVersionResolution(
            version: $version,
            source: $source,
            composerJsonConstraints: $composerJsonConstraints,
            lockConstraints: $lockConstraints,
            composerJsonVersion: $composerJsonVersion,
        );
    }

    /**
     * @param  array<string, mixed>  $composer
     * @return array<string>
     */
    private function composerJsonConstraints(array $composer): array
    {
        $constraints = [];

        $require = $composer['require'] ?? [];
        $requirePhp = is_array($require) ? ($require['php'] ?? null) : null;
        if (is_string($requirePhp) && trim($requirePhp) !== '') {
            $constraints[] = trim($requirePhp);
        }

        $platform = $composer['config']['platform'] ?? null;
        $platformPhp = is_array($platform) ? ($platform['php'] ?? null) : null;
        if (is_string($platformPhp) && trim($platformPhp) !== '') {
            $constraints[] = trim($platformPhp);
        }

        return $constraints;
    }

    /**
     * @param  array<string, mixed>  $lock
     * @return array<string>
     */
    private function lockConstraints(array $lock): array
    {
        $packages = array_merge(
            is_array($lock['packages'] ?? null) ? $lock['packages'] : [],
            is_array($lock['packages-dev'] ?? null) ? $lock['packages-dev'] : [],
        );

        $constraints = [];
        foreach ($packages as $package) {
            if (! is_array($package)) {
                continue;
            }

            $require = $package['require'] ?? null;
            if (! is_array($require)) {
                continue;
            }

            $phpConstraint = $require['php'] ?? null;
            if (! is_string($phpConstraint) || trim($phpConstraint) === '') {
                continue;
            }

            $constraints[] = trim($phpConstraint);
        }

        return $constraints;
    }

    /**
     * @param  array<string>  $constraints
     */
    private function pickCandidate(array $constraints): string
    {
        foreach ($this->candidates as $candidate) {
            if ($this->candidateSatisfiesAll($candidate, $constraints)) {
                return $candidate;
            }
        }

        $this->throwNoCandidateMatches($constraints);
    }

    /**
     * @param  array<string>  $constraints
     */
    private function pickCandidateOrNull(array $constraints): ?string
    {
        foreach ($this->candidates as $candidate) {
            if ($this->candidateSatisfiesAll($candidate, $constraints)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  array<string>  $constraints
     */
    private function candidateSatisfiesAll(string $candidate, array $constraints): bool
    {
        foreach ($constraints as $constraint) {
            try {
                if (! $this->semverAdapter->satisfies($candidate, $constraint)) {
                    return false;
                }
            } catch (SemverUnavailableException $e) {
                throw $e;
            } catch (Throwable $e) {
                throw new DomainException(
                    sprintf('Invalid PHP constraint "%s" while resolving Flow PHP version: %s', $constraint, $e->getMessage()),
                    previous: $e,
                );
            }
        }

        return true;
    }

    /**
     * @param  array<string>  $constraints
     */
    private function throwNoCandidateMatches(array $constraints): never
    {
        $blocking = [];
        foreach ($constraints as $constraint) {
            $satisfiesAny = false;
            foreach ($this->candidates as $candidate) {
                try {
                    if ($this->semverAdapter->satisfies($candidate, $constraint)) {
                        $satisfiesAny = true;

                        break;
                    }
                } catch (SemverUnavailableException $e) {
                    throw $e;
                } catch (Throwable $e) {
                    throw new DomainException(
                        sprintf('Invalid PHP constraint "%s" while resolving Flow PHP version: %s', $constraint, $e->getMessage()),
                        previous: $e,
                    );
                }
            }

            if (! $satisfiesAny) {
                $blocking[] = $constraint;
            }
        }

        if ($blocking === []) {
            $blocking = $constraints;
        }

        $examples = array_slice(array_values(array_unique($blocking)), 0, 3);
        $examplesText = $examples === [] ? '(none)' : implode(', ', $examples);

        throw new DomainException(sprintf(
            'Unable to resolve a PHP version for Flow. Tested candidates: [%s]. Blocking constraints examples: %s. Run composer update under the intended PHP version or adjust constraints.',
            implode(', ', $this->candidates),
            $examplesText,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function readJsonFile(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $contents = file_get_contents($path);
        if (! is_string($contents)) {
            throw new DomainException('Unable to read file: '.$path);
        }

        $decoded = json_decode($contents, true);

        if (! is_array($decoded)) {
            throw new DomainException('Invalid JSON object in file: '.$path);
        }

        return $decoded;
    }
}
