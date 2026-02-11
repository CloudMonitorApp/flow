<?php

declare(strict_types=1);

namespace Flow\LaravelFlow\Commands;

use Flow\LaravelFlow\Commands\Concerns\InteractsWithFlow;
use Flow\LaravelFlow\Engine\ProjectProfiler;
use Flow\LaravelFlow\Engine\WorkflowFileWriter;
use Flow\LaravelFlow\Engine\WorkflowTemplateRenderer;
use Flow\LaravelFlow\Engine\WriteOptions;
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
    public function handle(ProjectProfiler $profiler, WorkflowTemplateRenderer $renderer, WorkflowFileWriter $writer): int
    {
        $path = (string) ($this->option('path') ?: getcwd());
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $profile = $profiler->detect($path);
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

        if ($dryRun) {
            $this->components->info('Dry run complete. No files were written.');
        }

        return self::SUCCESS;
    }
}
