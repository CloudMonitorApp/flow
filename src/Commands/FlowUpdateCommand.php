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
 * Updates existing Flow-managed workflows.
 */
class FlowUpdateCommand extends Command
{
    use InteractsWithFlow;

    /**
     * @var string
     */
    protected $signature = 'flow:update
        {--path= : Path to the repository root}
        {--dry-run : Show planned changes without writing files}
        {--force : Overwrite unmanaged workflow files}';

    /**
     * @var string
     */
    protected $description = 'Update Flow-managed workflows and keep unmanaged files untouched unless forced.';

    /**
     * Execute update command.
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
        $preflightChanges = $writer->write($workflows, new WriteOptions(
            rootPath: $path,
            dryRun: true,
            force: $force,
            managedOnly: true,
        ));

        foreach ($preflightChanges as $change) {
            if ($change->action === 'error') {
                $this->printChanges($preflightChanges);
                $this->components->error('Update aborted due to unmanaged workflow file(s). Use --force to overwrite.');

                return self::FAILURE;
            }
        }

        $changes = $dryRun
            ? $preflightChanges
            : $writer->write($workflows, new WriteOptions(
                rootPath: $path,
                dryRun: false,
                force: $force,
                managedOnly: true,
            ));

        $this->printChanges($changes);

        if ($dryRun) {
            $this->components->info('Dry run complete. No files were written.');
        }

        return self::SUCCESS;
    }
}
