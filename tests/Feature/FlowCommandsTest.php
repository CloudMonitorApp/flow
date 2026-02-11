<?php

declare(strict_types=1);

namespace Flow\LaravelFlow\Tests\Feature;

use Flow\LaravelFlow\Tests\Concerns\InteractsWithFixtures;
use Flow\LaravelFlow\Tests\TestCase;

/**
 * @internal
 */
class FlowCommandsTest extends TestCase
{
    use InteractsWithFixtures;

    protected function tearDown(): void
    {
        $this->tearDownFixtureDirectories();
        parent::tearDown();
    }

    public function test_install_generates_workflows_for_fixture(): void
    {
        $path = $this->copyFixtureToTemp('pest-phpstan-pint-node');

        $this->artisan('flow:install', ['--path' => $path])
            ->expectsOutputToContain('Laravel Flow detection report')
            ->assertSuccessful();

        $quality = file_get_contents($path.'/.github/workflows/quality.yml');
        $pipeline = file_get_contents($path.'/.github/workflows/pipeline.yml');

        $this->assertNotFalse($quality);
        $this->assertNotFalse($pipeline);
        $this->assertStringContainsString('Run Pest', (string) $quality);
        $this->assertStringContainsString('Build and push image', (string) $pipeline);
    }

    public function test_install_is_idempotent_and_does_not_create_redundant_backups(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');

        $this->artisan('flow:install', ['--path' => $path])->assertSuccessful();

        $qualityPath = $path.'/.github/workflows/quality.yml';
        $pipelinePath = $path.'/.github/workflows/pipeline.yml';
        $firstQualityHash = hash_file('sha256', $qualityPath);
        $firstPipelineHash = hash_file('sha256', $pipelinePath);

        $this->artisan('flow:install', ['--path' => $path])->assertSuccessful();

        $this->assertSame($firstQualityHash, hash_file('sha256', $qualityPath));
        $this->assertSame($firstPipelineHash, hash_file('sha256', $pipelinePath));
        $this->assertFileDoesNotExist($qualityPath.'.bak');
        $this->assertFileDoesNotExist($pipelinePath.'.bak');
    }

    public function test_update_only_overwrites_managed_files_and_preserves_unmanaged_files(): void
    {
        $path = $this->copyFixtureToTemp('existing-workflows');

        $this->artisan('flow:update', ['--path' => $path])
            ->expectsOutputToContain('Existing file is not Flow-managed')
            ->assertFailed();

        $this->artisan('flow:update', ['--path' => $path, '--force' => true])->assertSuccessful();

        $this->assertFileExists($path.'/.github/workflows/quality.yml.bak');
        $customWorkflow = file_get_contents($path.'/.github/workflows/custom.yml');
        $this->assertStringContainsString('unmanaged workflow file', (string) $customWorkflow);
    }

    public function test_dry_run_prints_plan_without_writing_files(): void
    {
        $path = $this->copyFixtureToTemp('node-only-no-tests');

        $this->artisan('flow:install', ['--path' => $path, '--dry-run' => true])
            ->expectsOutputToContain('Dry run complete. No files were written.')
            ->assertSuccessful();

        $this->assertFileDoesNotExist($path.'/.github/workflows/quality.yml');
        $this->assertFileDoesNotExist($path.'/.github/workflows/pipeline.yml');
    }

    public function test_update_creates_backup_for_managed_files_when_content_changes(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');

        $this->artisan('flow:install', ['--path' => $path])->assertSuccessful();

        file_put_contents(
            $path.'/.github/workflows/quality.yml',
            (string) file_get_contents($path.'/.github/workflows/quality.yml')."\n# local edit\n",
        );

        $this->artisan('flow:update', ['--path' => $path])->assertSuccessful();

        $backup = file_get_contents($path.'/.github/workflows/quality.yml.bak');
        $updated = file_get_contents($path.'/.github/workflows/quality.yml');

        $this->assertNotFalse($backup);
        $this->assertNotFalse($updated);
        $this->assertStringContainsString('# local edit', (string) $backup);
        $this->assertStringNotContainsString('# local edit', (string) $updated);
    }

    public function test_doctor_is_read_only_and_reports_plan(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');

        $this->artisan('flow:doctor', ['--path' => $path])
            ->expectsOutputToContain('Doctor mode is read-only. No files were written.')
            ->assertSuccessful();

        $this->assertFileDoesNotExist($path.'/.github/workflows/quality.yml');
        $this->assertFileDoesNotExist($path.'/.github/workflows/pipeline.yml');
    }
}
