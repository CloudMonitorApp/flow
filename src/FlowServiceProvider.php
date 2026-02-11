<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow;

use CloudMonitorApp\Flow\Commands\FlowDoctorCommand;
use CloudMonitorApp\Flow\Commands\FlowInstallCommand;
use CloudMonitorApp\Flow\Commands\FlowTestCommand;
use CloudMonitorApp\Flow\Commands\FlowUpdateCommand;
use CloudMonitorApp\Flow\Engine\ProjectInspector;
use CloudMonitorApp\Flow\Engine\ProjectProfiler;
use CloudMonitorApp\Flow\Engine\PhpVersionResolver;
use CloudMonitorApp\Flow\Engine\WorkflowFileWriter;
use CloudMonitorApp\Flow\Engine\WorkflowTemplateRenderer;
use CloudMonitorApp\Flow\Support\HomeDirectoryResolver;
use CloudMonitorApp\Flow\Support\PosixHomeDirectoryResolver;
use CloudMonitorApp\Flow\Testing\ActFileGenerator;
use CloudMonitorApp\Flow\Testing\ActComposerFileGenerator;
use CloudMonitorApp\Flow\Testing\ActWorkflowInspector;
use CloudMonitorApp\Flow\Testing\ProcessRunner;
use CloudMonitorApp\Flow\Testing\SystemProcessRunner;
use Illuminate\Support\ServiceProvider;

/**
 * Registers Laravel Flow services and Artisan commands.
 */
class FlowServiceProvider extends ServiceProvider
{
    /**
     * Register package services.
     */
    public function register(): void
    {
        $this->app->singleton(PhpVersionResolver::class, static fn (): PhpVersionResolver => new PhpVersionResolver());
        $this->app->singleton(
            ProjectInspector::class,
            fn (): ProjectInspector => new ProjectInspector($this->app->make(PhpVersionResolver::class)),
        );
        $this->app->singleton(
            ProjectProfiler::class,
            fn (): ProjectProfiler => new ProjectProfiler($this->app->make(PhpVersionResolver::class)),
        );
        $this->app->singleton(WorkflowTemplateRenderer::class, static fn (): WorkflowTemplateRenderer => new WorkflowTemplateRenderer());
        $this->app->singleton(WorkflowFileWriter::class, static fn (): WorkflowFileWriter => new WorkflowFileWriter());
        $this->app->singleton(HomeDirectoryResolver::class, static fn (): HomeDirectoryResolver => new PosixHomeDirectoryResolver());
        $this->app->singleton(ProcessRunner::class, static fn (): ProcessRunner => new SystemProcessRunner());
        $this->app->singleton(ActWorkflowInspector::class, static fn (): ActWorkflowInspector => new ActWorkflowInspector());
        $this->app->singleton(ActFileGenerator::class, static fn (): ActFileGenerator => new ActFileGenerator());
        $this->app->singleton(ActComposerFileGenerator::class, static fn (): ActComposerFileGenerator => new ActComposerFileGenerator());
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
                FlowTestCommand::class,
            ]);
        }
    }
}
