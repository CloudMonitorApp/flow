<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Tests\Unit;

use CloudMonitorApp\Flow\Testing\ActWorkflowInspector;
use CloudMonitorApp\Flow\Tests\Concerns\InteractsWithFixtures;
use CloudMonitorApp\Flow\Tests\TestCase;

/**
 * @internal
 */
class ActWorkflowInspectorTest extends TestCase
{
    use InteractsWithFixtures;

    protected function tearDown(): void
    {
        $this->tearDownFixtureDirectories();
        parent::tearDown();
    }

    public function test_lists_jobs_from_generated_workflows(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');

        mkdir($path.'/.github/workflows', 0777, true);

        file_put_contents($path.'/.github/workflows/quality.yml', implode("\n", [
            'name: Quality',
            'jobs:',
            '  quality:',
            '    runs-on: ubuntu-latest',
            '  lint:',
            '    runs-on: ubuntu-latest',
            '',
        ]));

        $jobs = (new ActWorkflowInspector())->listJobs($path);

        $this->assertSame(['quality', 'lint'], $jobs['quality.yml']);
    }
}
