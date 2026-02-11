<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Engine;

use CloudMonitorApp\Flow\Support\Flow;

/**
 * Renders workflow files from package stubs and project profile.
 */
class WorkflowTemplateRenderer
{
    public function __construct(private readonly string $templatePath = __DIR__.'/../../resources/workflows')
    {
    }

    /**
     * @return array<string, string>
     */
    public function render(ProjectProfile $profile): array
    {
        return [
            '.github/workflows/quality.yml' => $this->renderQuality($profile),
            '.github/workflows/pipeline.yml' => $this->renderPipeline($profile),
        ];
    }

    /**
     * Render quality workflow based on detected tools.
     */
    public function renderQuality(ProjectProfile $profile): string
    {
        $content = $this->loadStub('quality.stub');

        return $this->replacePlaceholders($content, [
            '{{managed_marker}}' => Flow::MANAGED_MARKER,
            '{{trigger_branches}}' => $this->branchList($profile),
            '{{flow_php_version}}' => $profile->flowPhpVersion,
            '{{test_steps}}' => $this->testSteps($profile),
            '{{analysis_steps}}' => $this->analysisSteps($profile),
            '{{format_steps}}' => $this->formatSteps($profile),
        ]);
    }

    /**
     * Render push pipeline workflow based on detected tools.
     */
    public function renderPipeline(ProjectProfile $profile): string
    {
        $content = $this->loadStub('pipeline.stub');

        return $this->replacePlaceholders($content, [
            '{{managed_marker}}' => Flow::MANAGED_MARKER,
            '{{trigger_branches}}' => $this->branchList($profile),
            '{{flow_php_version}}' => $profile->flowPhpVersion,
            '{{node_build_steps}}' => $this->nodeBuildSteps($profile),
        ]);
    }

    private function loadStub(string $name): string
    {
        $path = $this->templatePath.'/'.$name;
        $content = (string) file_get_contents($path);

        return $this->normalizeNewlines($content);
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function replacePlaceholders(string $template, array $replacements): string
    {
        $content = strtr($template, $replacements);

        return $this->normalizeNewlines($content);
    }

    private function normalizeNewlines(string $content): string
    {
        $content = str_replace(["\r\n", "\r"], "\n", $content);

        return rtrim($content, "\n")."\n";
    }

    private function branchList(ProjectProfile $profile): string
    {
        $branches = $profile->targetBranches;

        return implode("\n", array_map(
            static fn (string $branch): string => '      - '.$branch,
            $branches,
        ));
    }

    private function testSteps(ProjectProfile $profile): string
    {
        if ($profile->usesPest) {
            return "      - name: Run Pest\n        run: ./vendor/bin/pest --colors=never";
        }

        if ($profile->usesPhpUnit) {
            return "      - name: Run PHPUnit\n        run: ./vendor/bin/phpunit --colors=never";
        }

        return "      - name: No PHP tests detected\n        run: echo \"Flow did not detect Pest or PHPUnit.\"";
    }

    private function analysisSteps(ProjectProfile $profile): string
    {
        if (! $profile->hasPhpStan) {
            return '';
        }

        return "      - name: Run PHPStan\n        run: ./vendor/bin/phpstan analyse --no-progress";
    }

    private function formatSteps(ProjectProfile $profile): string
    {
        if (! $profile->hasPint) {
            return '';
        }

        return "      - name: Run Pint\n        run: ./vendor/bin/pint --test";
    }

    private function nodeBuildSteps(ProjectProfile $profile): string
    {
        if (! $profile->hasNode) {
            return '';
        }

        return <<<'YAML'
      - name: Setup Node.js
        uses: actions/setup-node@v4
        with:
          node-version: '20'
          cache: npm
      - name: Install Node dependencies
        run: |
          if [ -f package-lock.json ]; then
            npm ci
          else
            npm install
          fi
      - name: Build frontend assets
        run: npm run build --if-present
YAML;
    }
}
