<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Testing;

/**
 * Creates optional local files for `act` convenience.
 */
class ActFileGenerator
{
    /**
     * @return array<string>
     */
    public function generate(string $rootPath): array
    {
        $messages = [];

        $actrcPath = rtrim($rootPath, DIRECTORY_SEPARATOR).'/.actrc';
        if (! is_file($actrcPath)) {
            file_put_contents($actrcPath, "-P ubuntu-latest=catthehacker/ubuntu:act-latest\n");
            $messages[] = 'Created .actrc';
        } else {
            $messages[] = '.actrc already exists';
        }

        $envExamplePath = rtrim($rootPath, DIRECTORY_SEPARATOR).'/.env.act.example';
        if (! is_file($envExamplePath)) {
            $template = implode("\n", [
                '# Copy values into .env.act (not committed) when needed.',
                'GITHUB_TOKEN=',
                '',
            ]);
            file_put_contents($envExamplePath, $template);
            $messages[] = 'Created .env.act.example';
        } else {
            $messages[] = '.env.act.example already exists';
        }

        return $messages;
    }
}
