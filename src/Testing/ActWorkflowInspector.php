<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Testing;

/**
 * Reads workflow files to enumerate available jobs for local act execution.
 */
class ActWorkflowInspector
{
    /**
     * @return array<string, array<string>>
     */
    public function listJobs(string $rootPath): array
    {
        $workflowsPath = rtrim($rootPath, DIRECTORY_SEPARATOR).'/.github/workflows';
        if (! is_dir($workflowsPath)) {
            return [];
        }

        $files = glob($workflowsPath.'/*.{yml,yaml}', GLOB_BRACE) ?: [];
        sort($files);

        $result = [];

        foreach ($files as $workflowFile) {
            $name = basename($workflowFile);
            $content = (string) file_get_contents($workflowFile);
            $result[$name] = $this->extractJobs($content);
        }

        return $result;
    }

    /**
     * @return array<string>
     */
    private function extractJobs(string $content): array
    {
        $jobs = [];
        $inJobsSection = false;

        foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $line) {
            if (! $inJobsSection && preg_match('/^jobs:\s*$/', trim($line)) === 1) {
                $inJobsSection = true;

                continue;
            }

            if (! $inJobsSection) {
                continue;
            }

            if (preg_match('/^[^\s]/', $line) === 1) {
                break;
            }

            if (preg_match('/^\s{2}([A-Za-z0-9_-]+):\s*$/', $line, $matches) === 1) {
                $jobs[] = $matches[1];
            }
        }

        return $jobs;
    }
}
