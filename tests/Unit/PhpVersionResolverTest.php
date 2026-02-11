<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Tests\Unit;

use CloudMonitorApp\Flow\Engine\PhpVersionResolver;
use CloudMonitorApp\Flow\Engine\SemverAdapter;
use CloudMonitorApp\Flow\Engine\SemverUnavailableException;
use CloudMonitorApp\Flow\Tests\TestCase;
use DomainException;

/**
 * @internal
 */
class PhpVersionResolverTest extends TestCase
{
    public function test_fails_with_clear_message_when_composer_semver_is_missing(): void
    {
        $resolver = new PhpVersionResolver(
            semverAdapter: new class implements SemverAdapter
            {
                public function satisfies(string $version, string $constraint): bool
                {
                    throw new SemverUnavailableException('composer/semver is missing. Run: composer require composer/semver');
                }
            },
        );

        $this->expectException(SemverUnavailableException::class);
        $this->expectExceptionMessage('composer/semver is missing. Run: composer require composer/semver');

        $resolver->resolve(__DIR__.'/../Fixtures/php84-minimum');
    }

    public function test_reports_true_invalid_php_constraint_accurately(): void
    {
        $resolver = new PhpVersionResolver();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Invalid PHP constraint "not-a-valid-constraint" while resolving Flow PHP version');

        $resolver->resolve(__DIR__.'/../Fixtures/php-invalid-constraint');
    }

    public function test_fails_with_clear_message_when_candidates_do_not_satisfy_constraints(): void
    {
        $resolver = new PhpVersionResolver();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Tested candidates: [8.2.0, 8.3.0, 8.4.0, 8.5.0]');
        $this->expectExceptionMessage('Run composer update under the intended PHP version or adjust constraints.');

        $resolver->resolve(__DIR__.'/../Fixtures/php-platform-lock-conflict');
    }
}
