<?php

declare(strict_types=1);

namespace Flow\LaravelFlow\Tests\Unit;

use Flow\LaravelFlow\Engine\ProjectProfiler;
use Flow\LaravelFlow\Engine\WorkflowTemplateRenderer;
use Flow\LaravelFlow\Support\Flow;
use Flow\LaravelFlow\Tests\TestCase;

/**
 * @internal
 */
class WorkflowTemplateRendererTest extends TestCase
{
    public function test_renders_expected_steps_for_full_fixture(): void
    {
        $profile = (new ProjectProfiler())->detect(__DIR__.'/../Fixtures/pest-phpstan-pint-node');
        $workflows = (new WorkflowTemplateRenderer())->render($profile);

        $quality = $workflows['.github/workflows/quality.yml'];
        $pipeline = $workflows['.github/workflows/pipeline.yml'];

        $this->assertStringContainsString(Flow::MANAGED_MARKER, $quality);
        $this->assertStringContainsString('Run Pest', $quality);
        $this->assertStringContainsString('Run PHPStan', $quality);
        $this->assertStringContainsString('Run Pint', $quality);

        $this->assertStringContainsString('actions/checkout@v4', $pipeline);
        $this->assertStringContainsString('docker/setup-buildx-action@v3', $pipeline);
        $this->assertStringContainsString('docker/login-action@v3', $pipeline);
        $this->assertStringContainsString('docker/build-push-action@v6', $pipeline);
        $this->assertStringContainsString('Build frontend assets', $pipeline);
    }

    public function test_renders_without_php_tool_steps_when_not_detected(): void
    {
        $profile = (new ProjectProfiler())->detect(__DIR__.'/../Fixtures/phpunit-only-no-node');
        $workflows = (new WorkflowTemplateRenderer())->render($profile);

        $quality = $workflows['.github/workflows/quality.yml'];
        $pipeline = $workflows['.github/workflows/pipeline.yml'];

        $this->assertStringContainsString('Run PHPUnit', $quality);
        $this->assertStringNotContainsString('Run PHPStan', $quality);
        $this->assertStringNotContainsString('Run Pint', $quality);
        $this->assertStringNotContainsString('Setup Node.js', $pipeline);
    }

    public function test_generated_workflows_do_not_include_deploy_steps(): void
    {
        $profile = (new ProjectProfiler())->detect(__DIR__.'/../Fixtures/pest-phpstan-pint-node');
        $workflows = (new WorkflowTemplateRenderer())->render($profile);
        $combined = implode("\n", $workflows);

        foreach (['ssh', 'rsync', 'digitalocean', 'firewall'] as $term) {
            $this->assertStringNotContainsString($term, strtolower($combined));
        }
    }
}
