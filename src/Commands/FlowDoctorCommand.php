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
    public function handle(ProjectProfiler $profiler, WorkflowTemplateRenderer $renderer, WorkflowFileWriter $writer): int
    {
        $path = (string) ($this->option('path') ?: getcwd());
        $force = (bool) $this->option('force');

        $profile = $profiler->detect($path);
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
        $this->components->info('Doctor mode is read-only. No files were written.');

        return self::SUCCESS;
    }
}
