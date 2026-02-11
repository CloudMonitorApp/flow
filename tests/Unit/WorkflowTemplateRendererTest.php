<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Tests\Unit;

use CloudMonitorApp\Flow\Engine\ProjectInspector;
use CloudMonitorApp\Flow\Engine\WorkflowTemplateRenderer;
use CloudMonitorApp\Flow\Support\Flow;
use CloudMonitorApp\Flow\Tests\TestCase;

/**
 * @internal
 */
class WorkflowTemplateRendererTest extends TestCase
{
    public function test_renders_expected_steps_for_full_fixture(): void
    {
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/pest-phpstan-pint-node');
        $workflows = (new WorkflowTemplateRenderer())->render($profile);

        $quality = $workflows['.github/workflows/quality.yml'];
        $pipeline = $workflows['.github/workflows/pipeline.yml'];

        $this->assertStringContainsString(Flow::MANAGED_MARKER, $quality);
        $this->assertStringContainsString('Run Pest', $quality);
        $this->assertStringContainsString('Run PHPStan', $quality);
        $this->assertStringContainsString('Run Pint', $quality);
        $this->assertStringContainsString('branches:', $quality);
        $this->assertStringContainsString('      - main', $quality);
        $this->assertStringContainsString('      - preview', $quality);

        $this->assertStringContainsString('actions/checkout@v4', $pipeline);
        $this->assertStringContainsString('docker/setup-buildx-action@v3', $pipeline);
        $this->assertStringContainsString('docker/login-action@v3', $pipeline);
        $this->assertStringContainsString('if: ${{ env.ACT != \'true\' }}', $pipeline);
        $this->assertStringContainsString('docker/build-push-action@v6', $pipeline);
        $this->assertStringContainsString('push: ${{ env.ACT != \'true\' }}', $pipeline);
        $this->assertStringContainsString('Build frontend assets', $pipeline);
        $this->assertStringContainsString('COMPOSER_FILE="composer.json"', $quality);
        $this->assertStringContainsString('if [ "${ACT:-}" = "true" ] && [ -f ".act/composer.json" ]; then', $quality);
        $this->assertStringContainsString('COMPOSER_FILE=".act/composer.json"', $quality);
        $this->assertStringContainsString('COMPOSER="$COMPOSER_FILE" composer install --no-interaction --prefer-dist --no-progress', $quality);
        $this->assertStringContainsString('if [ "${ACT:-}" = "true" ] && [ -f ".act/composer.json" ]; then', $pipeline);
        $this->assertStringContainsString('COMPOSER="$COMPOSER_FILE" composer install --no-dev --no-interaction --prefer-dist --no-progress --optimize-autoloader', $pipeline);
    }

    public function test_renders_without_php_tool_steps_when_not_detected(): void
    {
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/phpunit-only-no-node');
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
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/pest-phpstan-pint-node');
        $workflows = (new WorkflowTemplateRenderer())->render($profile);
        $combined = strtolower(implode("\n", $workflows));

        foreach (['ssh', 'rsync', 'digitalocean', 'firewall', 'deploy'] as $term) {
            $this->assertStringNotContainsString($term, $combined);
        }
    }

    public function test_uses_resolved_php_version_from_composer_constraint_in_setup_php_steps(): void
    {
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/php84-minimum');
        $workflows = (new WorkflowTemplateRenderer())->render($profile);

        $quality = $workflows['.github/workflows/quality.yml'];
        $pipeline = $workflows['.github/workflows/pipeline.yml'];

        $this->assertStringContainsString("php-version: '8.4'", $quality);
        $this->assertStringContainsString("php-version: '8.4'", $pipeline);
    }

    public function test_workflow_php_version_comes_from_lock_when_lock_requires_higher_minor(): void
    {
        $profile = (new ProjectInspector())->detect(__DIR__.'/../Fixtures/php-lock-requires-84');
        $workflows = (new WorkflowTemplateRenderer())->render($profile);

        $quality = $workflows['.github/workflows/quality.yml'];
        $pipeline = $workflows['.github/workflows/pipeline.yml'];

        $this->assertStringContainsString("php-version: '8.4'", $quality);
        $this->assertStringContainsString("php-version: '8.4'", $pipeline);
    }
}
