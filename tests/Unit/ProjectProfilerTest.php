<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Tests\Unit;

use CloudMonitorApp\Flow\Engine\ProjectInspector;
use CloudMonitorApp\Flow\Tests\TestCase;

/**
 * @internal
 */
class ProjectProfilerTest extends TestCase
{
    public function test_detects_pest_phpstan_pint_and_node_fixture(): void
    {
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/pest-phpstan-pint-node');

        $this->assertTrue($profile->usesPest);
        $this->assertFalse($profile->usesPhpUnit);
        $this->assertTrue($profile->hasPhpStan);
        $this->assertTrue($profile->hasPint);
        $this->assertTrue($profile->hasNode);
        $this->assertTrue($profile->hasVite);
        $this->assertSame(['main', 'preview'], $profile->targetBranches);
    }

    public function test_detects_phpunit_only_fixture(): void
    {
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/phpunit-only-no-node');

        $this->assertFalse($profile->usesPest);
        $this->assertTrue($profile->usesPhpUnit);
        $this->assertFalse($profile->hasPhpStan);
        $this->assertFalse($profile->hasPint);
        $this->assertFalse($profile->hasNode);
    }

    public function test_detects_node_only_fixture_with_no_tests(): void
    {
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/node-only-no-tests');

        $this->assertFalse($profile->usesPest);
        $this->assertFalse($profile->usesPhpUnit);
        $this->assertFalse($profile->hasPhpStan);
        $this->assertFalse($profile->hasPint);
        $this->assertTrue($profile->hasNode);
        $this->assertTrue($profile->hasVite);
    }

    public function test_detects_existing_workflow_files(): void
    {
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/existing-workflows');

        $this->assertTrue($profile->hasWorkflowsDir);
        $this->assertContains('.github/workflows/custom.yml', $profile->existingWorkflowFiles);
        $this->assertContains('.github/workflows/quality.yml', $profile->existingWorkflowFiles);
    }

    public function test_detects_php_version_for_workflow_templates(): void
    {
        $php84 = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/php84-minimum');
        $php82 = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/phpunit-only-no-node');
        $php83 = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/php82-with-pest4');

        $this->assertSame('8.4', $php84->flowPhpVersion);
        $this->assertSame('8.2', $php82->flowPhpVersion);
        $this->assertSame('8.2', $php83->flowPhpVersion);
    }

    public function test_prefers_lock_constraints_for_php_resolution(): void
    {
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/php-lock-requires-84');

        $this->assertSame('8.4', $profile->flowPhpVersion);
        $this->assertSame('composer.lock-derived', $profile->flowPhpVersionSource);
        $this->assertNotNull($profile->flowPhpVersionWarning);
    }

    public function test_uses_composer_json_when_lock_is_missing(): void
    {
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/php-json-only-82');

        $this->assertSame('8.2', $profile->flowPhpVersion);
        $this->assertSame('composer.json-derived', $profile->flowPhpVersionSource);
        $this->assertNull($profile->flowPhpVersionWarning);
    }

    public function test_detects_composer_path_repositories(): void
    {
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/composer-path-repositories');

        $this->assertSame(['packages/local-flow'], $profile->pathRepositories);
    }
}
