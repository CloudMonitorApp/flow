<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Tests\Concerns;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Provides isolated temp fixture copies for file-writing tests.
 */
trait InteractsWithFixtures
{
    /**
     * @var array<string>
     */
    private array $tempDirectories = [];

    protected function fixturePath(string $name): string
    {
        return __DIR__.'/../Fixtures/'.$name;
    }

    protected function copyFixtureToTemp(string $name): string
    {
        $source = $this->fixturePath($name);
        $target = sys_get_temp_dir().'/laravel-flow-tests/'.uniqid($name.'-', true);

        $this->recursiveCopy($source, $target);
        $this->tempDirectories[] = $target;

        return $target;
    }

    protected function tearDownFixtureDirectories(): void
    {
        foreach ($this->tempDirectories as $directory) {
            $this->recursiveDelete($directory);
        }

        $this->tempDirectories = [];
    }

    private function recursiveCopy(string $source, string $target): void
    {
        if (! is_dir($target)) {
            mkdir($target, 0777, true);
        }

        $items = scandir($source);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $sourcePath = $source.'/'.$item;
            $targetPath = $target.'/'.$item;

            if (is_dir($sourcePath)) {
                $this->recursiveCopy($sourcePath, $targetPath);

                continue;
            }

            copy($sourcePath, $targetPath);
        }
    }

    private function recursiveDelete(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            $path = $item->getPathname();
            $item->isDir() ? rmdir($path) : unlink($path);
        }

        rmdir($directory);
    }
}
