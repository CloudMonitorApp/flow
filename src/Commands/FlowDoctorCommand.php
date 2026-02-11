<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Commands;

use CloudMonitorApp\Flow\Commands\Concerns\InteractsWithFlow;
use CloudMonitorApp\Flow\Engine\ProjectInspector;
use CloudMonitorApp\Flow\Engine\WorkflowFileWriter;
use CloudMonitorApp\Flow\Engine\WorkflowTemplateRenderer;
use CloudMonitorApp\Flow\Engine\WriteOptions;
use Illuminate\Console\Command;

/**
 * Reports detected capabilities and planned workflow operations.
 */
class FlowDoctorCommand extends Command
{
    use InteractsWithFlow;

    /**
     * @var string
     */
    protected $signature = 'flow:doctor
        {--path= : Path to the repository root}
        {--force : Simulate force overwrite behavior}';

    /**
     * @var string
     */
    protected $description = 'Inspect what Laravel Flow detects and what it would generate or update.';

    /**
     * Execute doctor command.
     */
    public function handle(ProjectInspector $inspector, WorkflowTemplateRenderer $renderer, WorkflowFileWriter $writer): int
    {
        $path = (string) ($this->option('path') ?: getcwd());
        $force = (bool) $this->option('force');

        $profile = $inspector->detect($path);
        $this->components->info('Laravel Flow diagnosis');
        $this->printProfile($profile);

        $workflows = $renderer->render($profile);
        $changes = $writer->write($workflows, new WriteOptions(
            rootPath: $path,
            dryRun: true,
            force: $force,
            managedOnly: false,
        ));

        $this->printChanges($changes);

        if ($profile->pathRepositories !== []) {
            $this->components->warn('Detected Composer path repositories. `flow:test` with act cannot access host-only paths unless mounted into the act container.');
            $this->line('Path repositories: '.implode(', ', $profile->pathRepositories));
            $this->line('Use a VCS repository reference, or generate .github/act/composer.json for ACT=true runs.');
        }

        $this->components->info('Doctor mode is read-only. No files were written.');

        return self::SUCCESS;
    }
}
