<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Commands;

use CloudMonitorApp\Flow\Commands\Concerns\InteractsWithFlow;
use CloudMonitorApp\Flow\Engine\ProjectInspector;
use CloudMonitorApp\Flow\Engine\WorkflowFileWriter;
use CloudMonitorApp\Flow\Engine\WorkflowTemplateRenderer;
use CloudMonitorApp\Flow\Engine\WriteOptions;
use CloudMonitorApp\Flow\Testing\ActComposerFileGenerator;
use Illuminate\Console\Command;

/**
 * Installs Flow workflows into a target repository.
 */
class FlowInstallCommand extends Command
{
    use InteractsWithFlow;

    /**
     * @var string
     */
    protected $signature = 'flow:install
        {--path= : Path to the repository root}
        {--dry-run : Show planned changes without writing files}
        {--force : Overwrite unmanaged workflow files}';

    /**
     * @var string
     */
    protected $description = 'Install GitHub Actions workflows managed by Laravel Flow.';

    /**
     * Execute installation command.
     */
    public function handle(ProjectInspector $inspector, WorkflowTemplateRenderer $renderer, WorkflowFileWriter $writer, ActComposerFileGenerator $actComposerGenerator): int
    {
        $path = (string) ($this->option('path') ?: getcwd());
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $profile = $inspector->detect($path);
        $this->components->info('Laravel Flow detection report');
        $this->printProfile($profile);

        $workflows = $renderer->render($profile);
        $changes = $writer->write($workflows, new WriteOptions(
            rootPath: $path,
            dryRun: $dryRun,
            force: $force,
            managedOnly: false,
        ));

        $this->printChanges($changes);

        if (! $dryRun && $profile->pathRepositories !== []) {
            $actComposerGenerator->generate($path, $profile->pathRepositories);
            $this->line('Generated .github/act/composer.json for ACT=true runs with Composer path repositories.');
        }

        if ($dryRun) {
            $this->components->info('Dry run complete. No files were written.');
        }

        return self::SUCCESS;
    }
}
