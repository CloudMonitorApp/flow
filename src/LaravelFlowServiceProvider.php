<?php

declare(strict_types=1);

namespace Flow\LaravelFlow;

use Flow\LaravelFlow\Commands\FlowDoctorCommand;
use Flow\LaravelFlow\Commands\FlowInstallCommand;
use Flow\LaravelFlow\Commands\FlowUpdateCommand;
use Flow\LaravelFlow\Engine\ProjectProfiler;
use Flow\LaravelFlow\Engine\WorkflowFileWriter;
use Flow\LaravelFlow\Engine\WorkflowTemplateRenderer;
use Illuminate\Support\ServiceProvider;

/**
 * Registers Laravel Flow services and Artisan commands.
 */
class LaravelFlowServiceProvider extends ServiceProvider
{
    /**
     * Register package services.
     */
    public function register(): void
    {
        $this->app->singleton(ProjectProfiler::class, static fn (): ProjectProfiler => new ProjectProfiler());
        $this->app->singleton(WorkflowTemplateRenderer::class, static fn (): WorkflowTemplateRenderer => new WorkflowTemplateRenderer());
        $this->app->singleton(WorkflowFileWriter::class, static fn (): WorkflowFileWriter => new WorkflowFileWriter());
    }

    /**
     * Bootstrap package commands.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                FlowInstallCommand::class,
                FlowUpdateCommand::class,
                FlowDoctorCommand::class,
            ]);
        }
    }
}
