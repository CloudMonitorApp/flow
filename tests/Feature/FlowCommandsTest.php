<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Tests\Feature;

use CloudMonitorApp\Flow\Testing\ProcessResult;
use CloudMonitorApp\Flow\Testing\ProcessRunner;
use CloudMonitorApp\Flow\Support\HomeDirectoryResolver;
use CloudMonitorApp\Flow\Tests\Concerns\InteractsWithFixtures;
use CloudMonitorApp\Flow\Tests\Fakes\FakeProcessRunner;
use CloudMonitorApp\Flow\Tests\TestCase;
use Symfony\Component\Process\ExecutableFinder;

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
        $this->assertStringContainsString('if: ${{ env.ACT != \'true\' }}', (string) $pipeline);
        $this->assertStringContainsString('push: ${{ env.ACT != \'true\' }}', (string) $pipeline);
        $this->assertStringContainsString('if [ "${ACT:-}" = "true" ] && [ -f ".act/composer.json" ]; then', (string) $quality);
        $this->assertStringContainsString('if [ "${ACT:-}" = "true" ] && [ -f ".act/composer.json" ]; then', (string) $pipeline);
        $this->assertStringContainsString('COMPOSER="$COMPOSER_FILE" composer install --no-interaction --prefer-dist --no-progress', (string) $quality);
        $this->assertStringContainsString('COMPOSER="$COMPOSER_FILE" composer install --no-dev --no-interaction --prefer-dist --no-progress --optimize-autoloader', (string) $pipeline);
    }

    public function test_install_generates_act_composer_file_without_path_repositories(): void
    {
        $path = $this->copyFixtureToTemp('composer-path-repositories');

        $this->artisan('flow:install', ['--path' => $path])
            ->expectsOutputToContain('Generated .act/composer.json for ACT=true runs with Composer path repositories.')
            ->assertSuccessful();

        $actComposerPath = $path.'/.act/composer.json';
        $this->assertFileExists($actComposerPath);

        $actComposer = json_decode((string) file_get_contents($actComposerPath), true);
        $this->assertIsArray($actComposer);
        $this->assertArrayHasKey('repositories', $actComposer);
        $this->assertSame('vcs', $actComposer['repositories'][0]['type'] ?? null);
        $this->assertSame('dev-main', $actComposer['require']['cloudmonitorapp/flow'] ?? null);

        $encoded = (string) file_get_contents($actComposerPath);
        $this->assertStringNotContainsString('"type": "path"', $encoded);
        $this->assertStringNotContainsString('packages/local-flow', $encoded);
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
            ->expectsOutputToContain('not Flow-managed')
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

    public function test_update_regenerates_outdated_managed_workflow_php_version_from_resolved_lock_version(): void
    {
        $path = $this->copyFixtureToTemp('managed-stale-php83-lock84');

        $this->artisan('flow:update', ['--path' => $path])->assertSuccessful();

        $quality = file_get_contents($path.'/.github/workflows/quality.yml');
        $pipeline = file_get_contents($path.'/.github/workflows/pipeline.yml');

        $this->assertNotFalse($quality);
        $this->assertNotFalse($pipeline);
        $this->assertStringContainsString("php-version: '8.4'", (string) $quality);
        $this->assertStringContainsString("php-version: '8.4'", (string) $pipeline);
        $this->assertStringContainsString('if [ "${ACT:-}" = "true" ] && [ -f ".act/composer.json" ]; then', (string) $quality);
        $this->assertStringContainsString('if [ "${ACT:-}" = "true" ] && [ -f ".act/composer.json" ]; then', (string) $pipeline);
        $this->assertFileExists($path.'/.github/workflows/quality.yml.bak');
        $this->assertFileExists($path.'/.github/workflows/pipeline.yml.bak');
    }

    public function test_install_renders_quality_workflow_with_resolved_php84_from_lock_fixture(): void
    {
        $path = $this->copyFixtureToTemp('php-lock-requires-84');

        $this->artisan('flow:install', ['--path' => $path])->assertSuccessful();

        $quality = file_get_contents($path.'/.github/workflows/quality.yml');

        $this->assertNotFalse($quality);
        $this->assertStringContainsString("php-version: '8.4'", (string) $quality);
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

    public function test_doctor_reports_php_source_and_warns_on_lock_mismatch(): void
    {
        $path = $this->copyFixtureToTemp('php-lock-requires-84');

        $this->artisan('flow:doctor', ['--path' => $path])
            ->expectsOutputToContain('Resolved PHP version')
            ->expectsOutputToContain('8.4')
            ->expectsOutputToContain('composer.lock-derived')
            ->expectsOutputToContain('composer.json allows PHP 8.2, but composer.lock requires PHP 8.4')
            ->assertSuccessful();
    }

    public function test_flow_test_dry_run_prints_command_and_act_env(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');
        $expectedCommand = implode(' ', $this->expectedActCommand(
            'act',
            'pipeline',
            'build-and-publish',
        ));

        $this->artisan('flow:test', ['--path' => $path, '--pipeline' => true, '--job' => 'build-and-publish', '--dry-run' => true])
            ->expectsOutputToContain('ACT=true')
            ->expectsOutputToContain('FLOW_PHP_VERSION=8.2')
            ->expectsOutputToContain('Using PHP version: 8.2 (composer.json-derived)')
            ->expectsOutputToContain($expectedCommand)
            ->assertSuccessful();
    }

    public function test_flow_test_detects_path_repositories_and_generates_act_composer(): void
    {
        $path = $this->copyFixtureToTemp('composer-path-repositories');

        $this->artisan('flow:test', ['--path' => $path, '--dry-run' => true])
            ->expectsOutputToContain('Detected Composer path repositories (packages/local-flow). act cannot see these by default.')
            ->expectsOutputToContain('Generated .act/composer.json and will use it when ACT=true.')
            ->expectsOutputToContain('ACT=true')
            ->assertSuccessful();

        $this->assertFileExists($path.'/.act/composer.json');
    }

    public function test_flow_test_no_act_composer_flag_skips_generation(): void
    {
        $path = $this->copyFixtureToTemp('composer-path-repositories');

        $this->artisan('flow:test', ['--path' => $path, '--dry-run' => true, '--no-act-composer' => true])
            ->expectsOutputToContain('Detected Composer path repositories (packages/local-flow). act cannot see these by default.')
            ->assertSuccessful();

        $this->assertFileDoesNotExist($path.'/.act/composer.json');
    }

    public function test_flow_test_dry_run_prints_overridden_php_env(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');

        $this->artisan('flow:test', ['--path' => $path, '--php' => '8.4', '--dry-run' => true])
            ->expectsOutputToContain('ACT=true')
            ->expectsOutputToContain('FLOW_PHP_VERSION=8.4')
            ->expectsOutputToContain('Using PHP version: 8.4 (--php override)')
            ->assertSuccessful();
    }

    public function test_flow_test_list_enumerates_workflows_and_jobs(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');
        $this->artisan('flow:install', ['--path' => $path])->assertSuccessful();

        $this->artisan('flow:test', ['--path' => $path, '--list' => true])
            ->expectsOutputToContain('Workflow: pipeline.yml')
            ->expectsOutputToContain('build-and-publish')
            ->expectsOutputToContain('Workflow: quality.yml')
            ->expectsOutputToContain('quality')
            ->assertSuccessful();
    }

    public function test_flow_test_missing_act_prints_search_paths_and_fails(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');
        $this->ensureGitRepository($path);
        $fake = (new FakeProcessRunner())
            ->when(['docker', '--version'], new ProcessResult(0, 'Docker version 25', ''))
            ->when(['docker', 'info'], new ProcessResult(0, 'running', ''));

        $finder = $this->createMock(ExecutableFinder::class);
        $finder->expects($this->exactly(2))
            ->method('find')
            ->willReturnOnConsecutiveCalls(null, null);

        $this->app->instance(ProcessRunner::class, $fake);
        $this->app->instance(ExecutableFinder::class, $finder);

        $this->artisan('flow:test', ['--path' => $path])
            ->expectsOutputToContain('Could not locate the `act` binary.')
            ->expectsOutputToContain('Checked:')
            ->expectsOutputToContain('/opt/homebrew/bin')
            ->expectsOutputToContain('FLOW_ACT=/path/to/act')
            ->assertFailed();

        $this->assertCount(2, $fake->calls);
    }

    public function test_flow_test_fails_when_path_is_not_a_git_repository(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');

        $finder = $this->createMock(ExecutableFinder::class);
        $finder->expects($this->never())->method('find');

        $fake = (new FakeProcessRunner())
            ->when(['docker', '--version'], new ProcessResult(0, 'Docker version 25', ''))
            ->when(['docker', 'info'], new ProcessResult(0, 'running', ''));

        $this->app->instance(ProcessRunner::class, $fake);
        $this->app->instance(ExecutableFinder::class, $finder);

        $this->artisan('flow:test', ['--path' => $path])
            ->expectsOutputToContain('The selected path is not a Git repository.')
            ->expectsOutputToContain('Initialize one with: git init')
            ->assertFailed();

        $this->assertCount(0, $fake->calls);
    }

    public function test_flow_test_fails_when_git_head_reference_is_missing(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');
        mkdir($path.'/.git', 0777, true);

        $finder = $this->createMock(ExecutableFinder::class);
        $finder->expects($this->never())->method('find');

        $fake = new FakeProcessRunner();

        $this->app->instance(ProcessRunner::class, $fake);
        $this->app->instance(ExecutableFinder::class, $finder);

        $this->artisan('flow:test', ['--path' => $path])
            ->expectsOutputToContain('Git repository has no valid HEAD commit.')
            ->expectsOutputToContain('Create an initial commit before running `flow:test`.')
            ->assertFailed();

        $this->assertCount(0, $fake->calls);
    }

    public function test_flow_test_dry_run_fails_when_resolver_cannot_pick_a_candidate(): void
    {
        $path = $this->copyFixtureToTemp('php-platform-lock-conflict');

        $this->artisan('flow:test', ['--path' => $path, '--dry-run' => true])
            ->expectsOutputToContain('Unable to resolve a PHP version for Flow.')
            ->expectsOutputToContain('Tested candidates: [8.2.0, 8.3.0, 8.4.0, 8.5.0]')
            ->assertFailed();
    }

    public function test_flow_test_php_override_bypasses_resolver_conflicts(): void
    {
        $path = $this->copyFixtureToTemp('php-platform-lock-conflict');

        $this->artisan('flow:test', ['--path' => $path, '--php' => '8.4', '--dry-run' => true])
            ->expectsOutputToContain('Using PHP version: 8.4 (--php override)')
            ->expectsOutputToContain('FLOW_PHP_VERSION=8.4')
            ->assertSuccessful();
    }

    public function test_flow_test_fails_when_quality_workflow_php_version_is_outdated(): void
    {
        $path = $this->copyFixtureToTemp('managed-stale-php83-lock84');

        $this->artisan('flow:test', ['--path' => $path, '--dry-run' => true])
            ->expectsOutputToContain('Workflow PHP version mismatch: resolved PHP is 8.4 but .github/workflows/quality.yml uses 8.3.')
            ->expectsOutputToContain('Run `php artisan flow:update`')
            ->assertFailed();
    }

    public function test_flow_test_executes_act_with_full_binary_path_and_act_true_using_mocked_runner(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');
        $this->ensureGitRepository($path);
        $expectedCommand = $this->expectedActCommand('/opt/homebrew/bin/act');

        $finder = $this->createMock(ExecutableFinder::class);
        $finder->expects($this->once())
            ->method('find')
            ->with('act')
            ->willReturn('/opt/homebrew/bin/act');

        $fake = (new FakeProcessRunner())
            ->when(['docker', '--version'], new ProcessResult(0, 'Docker version 25', ''))
            ->when(['docker', 'info'], new ProcessResult(0, 'running', ''))
            ->when($expectedCommand, new ProcessResult(0, 'ok', ''));

        $this->app->instance(ProcessRunner::class, $fake);
        $this->app->instance(ExecutableFinder::class, $finder);

        $this->artisan('flow:test', ['--path' => $path])->assertSuccessful();

        $lastCall = $fake->calls[count($fake->calls) - 1];
        $this->assertSame($expectedCommand, $lastCall['command']);
        $this->assertSame('true', $lastCall['env']['ACT'] ?? null);
    }

    public function test_flow_test_php_option_passes_flow_php_version_env_to_act(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');
        $this->ensureGitRepository($path);
        $expectedCommand = $this->expectedActCommand('/opt/homebrew/bin/act', 'quality', null, null, '8.4');

        $finder = $this->createMock(ExecutableFinder::class);
        $finder->expects($this->once())
            ->method('find')
            ->with('act')
            ->willReturn('/opt/homebrew/bin/act');

        $fake = (new FakeProcessRunner())
            ->when(['docker', '--version'], new ProcessResult(0, 'Docker version 25', ''))
            ->when(['docker', 'info'], new ProcessResult(0, 'running', ''))
            ->when($expectedCommand, new ProcessResult(0, 'ok', ''));

        $this->app->instance(ProcessRunner::class, $fake);
        $this->app->instance(ExecutableFinder::class, $finder);

        $this->artisan('flow:test', ['--path' => $path, '--php' => '8.4'])->assertSuccessful();

        $lastCall = $fake->calls[count($fake->calls) - 1];
        $this->assertSame('8.4', $lastCall['env']['FLOW_PHP_VERSION'] ?? null);
    }

    public function test_flow_test_arch_option_passes_container_architecture_flag_to_act(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');
        $this->ensureGitRepository($path);
        $expectedCommand = $this->expectedActCommand('/opt/homebrew/bin/act', 'quality', null, 'linux/amd64');

        $finder = $this->createMock(ExecutableFinder::class);
        $finder->expects($this->once())
            ->method('find')
            ->with('act')
            ->willReturn('/opt/homebrew/bin/act');

        $fake = (new FakeProcessRunner())
            ->when(['docker', '--version'], new ProcessResult(0, 'Docker version 25', ''))
            ->when(['docker', 'info'], new ProcessResult(0, 'running', ''))
            ->when($expectedCommand, new ProcessResult(0, 'ok', ''));

        $this->app->instance(ProcessRunner::class, $fake);
        $this->app->instance(ExecutableFinder::class, $finder);

        $this->artisan('flow:test', ['--path' => $path, '--arch' => 'linux/amd64'])->assertSuccessful();

        $lastCall = $fake->calls[count($fake->calls) - 1];
        $this->assertSame($expectedCommand, $lastCall['command']);
    }

    public function test_flow_test_flow_act_override_takes_precedence_over_finder(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');
        $this->ensureGitRepository($path);
        $originalFlowAct = getenv('FLOW_ACT');
        putenv('FLOW_ACT=/custom/path/act');
        $expectedCommand = $this->expectedActCommand('/custom/path/act');

        try {
            $finder = $this->createMock(ExecutableFinder::class);
            $finder->expects($this->never())->method('find');

            $fake = (new FakeProcessRunner())
                ->when(['docker', '--version'], new ProcessResult(0, 'Docker version 25', ''))
                ->when(['docker', 'info'], new ProcessResult(0, 'running', ''))
                ->when($expectedCommand, new ProcessResult(0, 'ok', ''));

            $this->app->instance(ProcessRunner::class, $fake);
            $this->app->instance(ExecutableFinder::class, $finder);

            $this->artisan('flow:test', ['--path' => $path])->assertSuccessful();

            $lastCall = $fake->calls[count($fake->calls) - 1];
            $this->assertSame('/custom/path/act', $lastCall['command'][0]);
        } finally {
            if ($originalFlowAct === false) {
                putenv('FLOW_ACT');
            } else {
                putenv('FLOW_ACT='.$originalFlowAct);
            }
        }
    }

    public function test_flow_test_passes_inherited_env_with_act_home_and_path(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');
        $this->ensureGitRepository($path);
        $originalHome = getenv('HOME');
        $originalPath = getenv('PATH');
        putenv('HOME=/tmp/flow-home');
        putenv('PATH=/tmp/flow-path:/usr/bin');
        $expectedCommand = $this->expectedActCommand('/opt/homebrew/bin/act');

        try {
            $finder = $this->createMock(ExecutableFinder::class);
            $finder->expects($this->once())
                ->method('find')
                ->with('act')
                ->willReturn('/opt/homebrew/bin/act');

            $resolver = $this->createMock(HomeDirectoryResolver::class);
            $resolver->expects($this->never())->method('resolve');

            $fake = (new FakeProcessRunner())
                ->when(['docker', '--version'], new ProcessResult(0, 'Docker version 25', ''))
                ->when(['docker', 'info'], new ProcessResult(0, 'running', ''))
                ->when($expectedCommand, new ProcessResult(0, 'ok', ''));

            $this->app->instance(ProcessRunner::class, $fake);
            $this->app->instance(ExecutableFinder::class, $finder);
            $this->app->instance(HomeDirectoryResolver::class, $resolver);

            $this->artisan('flow:test', ['--path' => $path])->assertSuccessful();

            $lastCall = $fake->calls[count($fake->calls) - 1];
            $this->assertSame('true', $lastCall['env']['ACT'] ?? null);
            $this->assertSame('/tmp/flow-home', $lastCall['env']['HOME'] ?? null);
            $this->assertSame('/tmp/flow-path:/usr/bin', $lastCall['env']['PATH'] ?? null);
        } finally {
            $this->restoreEnvVar('HOME', $originalHome);
            $this->restoreEnvVar('PATH', $originalPath);
        }
    }

    public function test_flow_test_derives_home_from_resolver_when_home_missing(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');
        $this->ensureGitRepository($path);
        $originalHome = getenv('HOME');
        $originalPath = getenv('PATH');
        $hadServerHome = array_key_exists('HOME', $_SERVER);
        $hadEnvHome = array_key_exists('HOME', $_ENV);
        $originalServerHome = $_SERVER['HOME'] ?? null;
        $originalEnvHome = $_ENV['HOME'] ?? null;

        putenv('HOME');
        putenv('PATH=/tmp/flow-path-derived:/usr/bin');
        unset($_SERVER['HOME'], $_ENV['HOME']);
        $expectedCommand = $this->expectedActCommand('/opt/homebrew/bin/act');

        try {
            $finder = $this->createMock(ExecutableFinder::class);
            $finder->expects($this->once())
                ->method('find')
                ->with('act')
                ->willReturn('/opt/homebrew/bin/act');

            $resolver = $this->createMock(HomeDirectoryResolver::class);
            $resolver->expects($this->once())
                ->method('resolve')
                ->willReturn('/tmp/derived-home');

            $fake = (new FakeProcessRunner())
                ->when(['docker', '--version'], new ProcessResult(0, 'Docker version 25', ''))
                ->when(['docker', 'info'], new ProcessResult(0, 'running', ''))
                ->when($expectedCommand, new ProcessResult(0, 'ok', ''));

            $this->app->instance(ProcessRunner::class, $fake);
            $this->app->instance(ExecutableFinder::class, $finder);
            $this->app->instance(HomeDirectoryResolver::class, $resolver);

            $this->artisan('flow:test', ['--path' => $path])->assertSuccessful();

            $lastCall = $fake->calls[count($fake->calls) - 1];
            $this->assertSame('true', $lastCall['env']['ACT'] ?? null);
            $this->assertSame('/tmp/derived-home', $lastCall['env']['HOME'] ?? null);
            $this->assertSame('/tmp/flow-path-derived:/usr/bin', $lastCall['env']['PATH'] ?? null);
        } finally {
            $this->restoreEnvVar('HOME', $originalHome);
            $this->restoreEnvVar('PATH', $originalPath);
            if ($hadServerHome) {
                $_SERVER['HOME'] = $originalServerHome;
            } else {
                unset($_SERVER['HOME']);
            }
            if ($hadEnvHome) {
                $_ENV['HOME'] = $originalEnvHome;
            } else {
                unset($_ENV['HOME']);
            }
        }
    }

    public function test_flow_test_fails_when_home_cannot_be_determined(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');
        $this->ensureGitRepository($path);
        $originalHome = getenv('HOME');
        $hadServerHome = array_key_exists('HOME', $_SERVER);
        $hadEnvHome = array_key_exists('HOME', $_ENV);
        $originalServerHome = $_SERVER['HOME'] ?? null;
        $originalEnvHome = $_ENV['HOME'] ?? null;

        putenv('HOME');
        unset($_SERVER['HOME'], $_ENV['HOME']);

        try {
            $finder = $this->createMock(ExecutableFinder::class);
            $finder->expects($this->once())
                ->method('find')
                ->with('act')
                ->willReturn('/opt/homebrew/bin/act');

            $resolver = $this->createMock(HomeDirectoryResolver::class);
            $resolver->expects($this->once())
                ->method('resolve')
                ->willReturn(null);

            $fake = (new FakeProcessRunner())
                ->when(['docker', '--version'], new ProcessResult(0, 'Docker version 25', ''))
                ->when(['docker', 'info'], new ProcessResult(0, 'running', ''));

            $this->app->instance(ProcessRunner::class, $fake);
            $this->app->instance(ExecutableFinder::class, $finder);
            $this->app->instance(HomeDirectoryResolver::class, $resolver);

            $this->artisan('flow:test', ['--path' => $path])
                ->expectsOutputToContain('Could not determine a HOME directory for running `act`.')
                ->assertFailed();

            $this->assertCount(2, $fake->calls);
        } finally {
            $this->restoreEnvVar('HOME', $originalHome);
            if ($hadServerHome) {
                $_SERVER['HOME'] = $originalServerHome;
            } else {
                unset($_SERVER['HOME']);
            }
            if ($hadEnvHome) {
                $_ENV['HOME'] = $originalEnvHome;
            } else {
                unset($_ENV['HOME']);
            }
        }
    }

    public function test_flow_test_prepare_creates_optional_files_without_creating_env_act(): void
    {
        $path = $this->copyFixtureToTemp('phpunit-only-no-node');

        $this->artisan('flow:test', ['--path' => $path, '--prepare' => true, '--dry-run' => true])
            ->assertSuccessful();

        $this->assertFileExists($path.'/.actrc');
        $this->assertFileExists($path.'/.env.act.example');
        $this->assertFileDoesNotExist($path.'/.env.act');
    }

    private function restoreEnvVar(string $key, string|false $value): void
    {
        if ($value === false) {
            putenv($key);

            return;
        }

        putenv($key.'='.$value);
    }

    private function ensureGitRepository(string $path): void
    {
        mkdir($path.'/.git/refs/heads', 0777, true);
        file_put_contents($path.'/.git/HEAD', "ref: refs/heads/main\n");
        file_put_contents($path.'/.git/refs/heads/main', str_repeat('1', 40)."\n");
    }

    /**
     * @return array<string>
     */
    private function expectedActCommand(
        string $actBinary,
        string $workflow = 'quality',
        ?string $job = null,
        ?string $archOverride = null,
        ?string $phpOverride = null,
    ): array {
        $event = $workflow === 'pipeline' ? 'push' : 'pull_request';
        $command = [$actBinary, $event, '-W', '.github/workflows/'.$workflow.'.yml'];

        if ($job !== null && $job !== '') {
            $command[] = '--job';
            $command[] = $job;
        }

        $arch = $archOverride ?? $this->autoSelectedContainerArchitecture();
        if ($arch !== '') {
            $command[] = '--container-architecture';
            $command[] = $arch;
        }

        $phpVersion = $phpOverride ?? '8.2';
        if ($phpVersion !== '') {
            $command[] = '--env';
            $command[] = 'FLOW_PHP_VERSION='.$phpVersion;
        }

        return $command;
    }

    private function autoSelectedContainerArchitecture(): string
    {
        if (PHP_OS_FAMILY !== 'Darwin') {
            return '';
        }

        $machine = strtolower(php_uname('m'));

        return in_array($machine, ['arm64', 'aarch64'], true) ? 'linux/amd64' : '';
    }
}
