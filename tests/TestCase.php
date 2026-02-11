<?php

declare(strict_types=1);

namespace Flow\LaravelFlow\Tests;

use Flow\LaravelFlow\LaravelFlowServiceProvider;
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
        return [LaravelFlowServiceProvider::class];
    }
}
