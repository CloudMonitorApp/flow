<?php

declare(strict_types=1);

namespace Flow\LaravelFlow\Tests\Unit;

use Flow\LaravelFlow\Engine\ProjectProfiler;
use Flow\LaravelFlow\Tests\TestCase;

/**
 * @internal
 */
class ProjectProfilerTest extends TestCase
{
    public function test_detects_pest_phpstan_pint_and_node_fixture(): void
    {
        $profile = (new ProjectProfiler())->detect(__DIR__.'/../Fixtures/pest-phpstan-pint-node');

        $this->assertTrue($profile->usesPest);
        $this->assertFalse($profile->usesPhpUnit);
        $this->assertTrue($profile->hasPhpStan);
        $this->assertTrue($profile->hasPint);
        $this->assertTrue($profile->hasNode);
        $this->assertTrue($profile->hasVite);
    }

    public function test_detects_phpunit_only_fixture(): void
    {
        $profile = (new ProjectProfiler())->detect(__DIR__.'/../Fixtures/phpunit-only-no-node');

        $this->assertFalse($profile->usesPest);
        $this->assertTrue($profile->usesPhpUnit);
        $this->assertFalse($profile->hasPhpStan);
        $this->assertFalse($profile->hasPint);
        $this->assertFalse($profile->hasNode);
    }

    public function test_detects_node_only_fixture_with_no_tests(): void
    {
        $profile = (new ProjectProfiler())->detect(__DIR__.'/../Fixtures/node-only-no-tests');

        $this->assertFalse($profile->usesPest);
        $this->assertFalse($profile->usesPhpUnit);
        $this->assertFalse($profile->hasPhpStan);
        $this->assertFalse($profile->hasPint);
        $this->assertTrue($profile->hasNode);
        $this->assertTrue($profile->hasVite);
    }

    public function test_detects_existing_workflow_files(): void
    {
        $profile = (new ProjectProfiler())->detect(__DIR__.'/../Fixtures/existing-workflows');

        $this->assertTrue($profile->hasWorkflowsDir);
        $this->assertContains('.github/workflows/custom.yml', $profile->existingWorkflowFiles);
        $this->assertContains('.github/workflows/quality.yml', $profile->existingWorkflowFiles);
    }
}
