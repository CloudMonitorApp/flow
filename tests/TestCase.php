<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Tests;

use CloudMonitorApp\Flow\FlowServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Base package test case.
 */
abstract class TestCase extends Orchestra
{
    /**
     * Register package providers.
     *
     * @param  \Illuminate\Foundation\Application  $app
     * @return array<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [FlowServiceProvider::class];
    }
}
