<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Engine;

use Composer\Semver\Semver;

class ComposerSemverAdapter implements SemverAdapter
{
    public function satisfies(string $version, string $constraint): bool
    {
        if (! class_exists(Semver::class)) {
            throw new SemverUnavailableException('composer/semver is missing. Run: composer require composer/semver');
        }

        return Semver::satisfies($version, $constraint);
    }
}
