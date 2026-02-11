<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Engine;

/**
 * Immutable result of PHP version resolution for Flow workflows and tests.
 */
class PhpVersionResolution
{
    /**
     * @param  array<string>  $composerJsonConstraints
     * @param  array<string>  $lockConstraints
     */
    public function __construct(
        public readonly string $version,
        public readonly string $source,
        public readonly array $composerJsonConstraints,
        public readonly array $lockConstraints,
        public readonly ?string $composerJsonVersion,
    ) {
    }

    public function hasLockMismatch(): bool
    {
        if ($this->source !== 'composer.lock-derived') {
            return false;
        }

        if ($this->composerJsonVersion === null) {
            return false;
        }

        return $this->composerJsonVersion !== $this->version;
    }

    public function lockMismatchWarning(): ?string
    {
        if (! $this->hasLockMismatch()) {
            return null;
        }

        return sprintf(
            'composer.json allows PHP %s, but composer.lock requires PHP %s. Regenerate composer.lock with your intended PHP target.',
            $this->toMinor($this->composerJsonVersion),
            $this->toMinor($this->version),
        );
    }

    public function versionMinor(): string
    {
        return $this->toMinor($this->version);
    }

    private function toMinor(string $version): string
    {
        if (preg_match('/^(\d+)\.(\d+)/', $version, $matches) !== 1) {
            return $version;
        }

        return $matches[1].'.'.$matches[2];
    }
}
