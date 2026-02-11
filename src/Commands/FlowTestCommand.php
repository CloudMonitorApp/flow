<?php

declare(strict_types=1);

namespace CloudMonitorApp\Flow\Commands;

use CloudMonitorApp\Flow\Engine\ProjectInspector;
use CloudMonitorApp\Flow\Engine\PhpVersionResolver;
use CloudMonitorApp\Flow\Testing\ActComposerFileGenerator;
use CloudMonitorApp\Flow\Testing\ActFileGenerator;
use CloudMonitorApp\Flow\Testing\ActWorkflowInspector;
use CloudMonitorApp\Flow\Testing\ProcessRunner;
use CloudMonitorApp\Flow\Support\HomeDirectoryResolver;
use DomainException;
use Illuminate\Console\Command;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Runs GitHub Actions workflows locally with `act`.
 */
class FlowTestCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'flow:test
        {--path= : Path to the repository root}
        {--pipeline : Alias for --workflow=pipeline}
        {--workflow= : Select quality or pipeline workflow}
        {--job= : Run a single job within the selected workflow}
        {--php= : Override FLOW_PHP_VERSION passed to act}
        {--arch= : Container architecture passed to act (for example linux/amd64)}
        {--list : List available workflows and jobs without running}
        {--dry-run : Print the act command and environment variables without executing}
        {--no-act-composer : Do not generate .github/act/composer.json when path repositories are detected}
        {--prepare : Generate optional .actrc and .env.act.example files}';

    /**
     * @var string
     */
    protected $description = 'Run generated workflows locally with act (ACT=true).';

    public function __construct(
        private readonly ProcessRunner $runner,
        private readonly ProjectInspector $inspectorService,
        private readonly ActWorkflowInspector $inspector,
        private readonly ActFileGenerator $fileGenerator,
        private readonly ActComposerFileGenerator $actComposerGenerator,
        private readonly ExecutableFinder $executableFinder,
        private readonly HomeDirectoryResolver $homeDirectoryResolver,
        private readonly PhpVersionResolver $phpVersionResolver,
    ) {
        parent::__construct();
    }

    /**
     * Execute the command.
     */
    public function handle(): int
    {
        $path = (string) ($this->option('path') ?: getcwd());

        if ((bool) $this->option('prepare')) {
            foreach ($this->fileGenerator->generate($path) as $message) {
                $this->line($message);
            }
        }

        if ((bool) $this->option('list')) {
            $this->listWorkflows($path);

            return self::SUCCESS;
        }

        $workflow = $this->selectedWorkflow();
        if ($workflow === null) {
            return self::FAILURE;
        }

        $resolvedPhpVersion = $this->resolvePhpVersionForRun($path);
        if ($resolvedPhpVersion === null) {
            return self::FAILURE;
        }

        [$phpVersion, $source] = $resolvedPhpVersion;
        if (! $this->validateQualityWorkflowPhpVersion($path, $phpVersion)) {
            return self::FAILURE;
        }

        $profile = $this->inspectorService->detect($path);
        if ($profile->pathRepositories !== []) {
            $detected = implode(', ', $profile->pathRepositories);
            $this->components->warn(sprintf(
                'Detected Composer path repositories (%s). act cannot see these by default.',
                $detected,
            ));

            if (! (bool) $this->option('no-act-composer') && $this->actComposerGenerator->generate($path, $profile->pathRepositories)) {
                $this->line('Generated .github/act/composer.json and will use it when ACT=true.');
            }
        }

        if ((bool) $this->option('dry-run')) {
            $command = $this->buildActCommand($workflow, 'act', $phpVersion);
            foreach ($this->displayActEnvValues($phpVersion) as $line) {
                $this->line($line);
            }
            $this->line('Using PHP version: '.$phpVersion.' ('.$source.')');
            $this->line('Command: '.$this->commandToString($command));

            return self::SUCCESS;
        }

        if (! $this->checkGitRepository($path)) {
            return self::FAILURE;
        }

        if (! $this->checkGitHeadReference($path)) {
            return self::FAILURE;
        }

        if (! $this->checkDockerInstalled($path)) {
            return self::FAILURE;
        }

        if (! $this->checkDockerDaemon($path)) {
            return self::FAILURE;
        }

        $actBinary = $this->resolveActBinary();
        if ($actBinary === null) {
            $this->renderActNotFoundError();

            return self::FAILURE;
        }

        $this->line('Using PHP version: '.$phpVersion.' ('.$source.')');

        $command = $this->buildActCommand($workflow, $actBinary, $phpVersion);
        $env = $this->buildActEnvironment($phpVersion);
        if ($env === null) {
            $this->renderMissingHomeError();

            return self::FAILURE;
        }

        $result = $this->runner->run($command, $path, $env);

        if ($result->stdout !== '') {
            $this->line($result->stdout);
        }

        if ($result->stderr !== '') {
            $this->line($result->stderr);
        }

        return $result->successful() ? self::SUCCESS : self::FAILURE;
    }

    private function selectedWorkflow(): ?string
    {
        $pipelineFlag = (bool) $this->option('pipeline');
        $workflow = (string) ($this->option('workflow') ?: '');

        if ($pipelineFlag && $workflow !== '' && $workflow !== 'pipeline') {
            $this->components->error('Use either --pipeline or --workflow=quality|pipeline, not conflicting values.');

            return null;
        }

        if ($pipelineFlag) {
            return 'pipeline';
        }

        if ($workflow === '') {
            return 'quality';
        }

        if (! in_array($workflow, ['quality', 'pipeline'], true)) {
            $this->components->error('The --workflow option must be quality or pipeline.');

            return null;
        }

        return $workflow;
    }

    private function checkDockerInstalled(string $path): bool
    {
        $result = $this->runner->run(['docker', '--version'], $path);

        if ($result->successful()) {
            return true;
        }

        $this->components->error('Docker is not installed or not available in PATH.');

        return false;
    }

    private function checkDockerDaemon(string $path): bool
    {
        $result = $this->runner->run(['docker', 'info'], $path);

        if ($result->successful()) {
            return true;
        }

        $this->components->error('Docker daemon is not running. Start Docker and retry.');

        return false;
    }

    private function checkGitRepository(string $path): bool
    {
        if ($this->resolveGitDirectory($path) !== null) {
            return true;
        }

        $this->components->error('The selected path is not a Git repository.');
        $this->line('`flow:test` requires a Git repository because `act` reads workflow metadata from git.');
        $this->line('Initialize one with: git init');

        return false;
    }

    private function checkGitHeadReference(string $path): bool
    {
        $gitDir = $this->resolveGitDirectory($path);
        if ($gitDir === null) {
            return false;
        }

        $headPath = $gitDir.DIRECTORY_SEPARATOR.'HEAD';
        if (! is_file($headPath)) {
            $this->renderMissingGitHeadError();

            return false;
        }

        $head = trim((string) file_get_contents($headPath));
        if ($head === '') {
            $this->renderMissingGitHeadError();

            return false;
        }

        if (! str_starts_with($head, 'ref: ')) {
            return true;
        }

        $ref = trim(substr($head, 5));
        if ($ref === '') {
            $this->renderMissingGitHeadError();

            return false;
        }

        $refPath = $gitDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $ref);
        if (is_file($refPath) && trim((string) file_get_contents($refPath)) !== '') {
            return true;
        }

        $packedRefsPath = $gitDir.DIRECTORY_SEPARATOR.'packed-refs';
        if (is_file($packedRefsPath)) {
            $packedRefs = (string) file_get_contents($packedRefsPath);
            if (preg_match('/^[0-9a-f]{40}\s+'.preg_quote($ref, '/').'$/m', $packedRefs) === 1) {
                return true;
            }
        }

        $this->renderMissingGitHeadError();

        return false;
    }

    private function renderMissingGitHeadError(): void
    {
        $this->components->error('Git repository has no valid HEAD commit.');
        $this->line('Create an initial commit before running `flow:test`.');
        $this->line('Example: git add . && git commit -m "Initial commit"');
    }

    private function resolveGitDirectory(string $path): ?string
    {
        $gitPath = rtrim($path, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'.git';

        if (is_dir($gitPath)) {
            return $gitPath;
        }

        if (! is_file($gitPath)) {
            return null;
        }

        $content = trim((string) file_get_contents($gitPath));
        if (! str_starts_with($content, 'gitdir:')) {
            return null;
        }

        $gitDir = trim(substr($content, strlen('gitdir:')));
        if ($gitDir === '') {
            return null;
        }

        if (! str_starts_with($gitDir, DIRECTORY_SEPARATOR)) {
            $gitDir = rtrim($path, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$gitDir;
        }

        return is_dir($gitDir) ? $gitDir : null;
    }

    /**
     * @return array{string, string}|null [phpVersion, source]
     */
    private function resolvePhpVersionForRun(string $path): ?array
    {
        $override = trim((string) ($this->option('php') ?: ''));
        if ($override !== '') {
            return [$override, '--php override'];
        }

        try {
            $resolution = $this->phpVersionResolver->resolve($path);
        } catch (DomainException $e) {
            $this->components->error($e->getMessage());

            return null;
        }

        return [$resolution->versionMinor(), $resolution->source];
    }

    private function validateQualityWorkflowPhpVersion(string $path, string $resolvedPhpVersion): bool
    {
        $qualityWorkflowPath = rtrim($path, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'.github/workflows/quality.yml';

        if (! is_file($qualityWorkflowPath)) {
            return true;
        }

        $contents = (string) file_get_contents($qualityWorkflowPath);
        $workflowPhpVersion = $this->extractWorkflowPhpVersion($contents);
        if ($workflowPhpVersion === null || $workflowPhpVersion === $resolvedPhpVersion) {
            return true;
        }

        $this->components->error(sprintf(
            'Workflow PHP version mismatch: resolved PHP is %s but .github/workflows/quality.yml uses %s.',
            $resolvedPhpVersion,
            $workflowPhpVersion,
        ));
        $this->line('Your workflow file is outdated. Run `php artisan flow:update` to regenerate managed workflows.');

        return false;
    }

    private function extractWorkflowPhpVersion(string $workflowContents): ?string
    {
        if (preg_match("/php-version:\\s*['\"]?([0-9]+\\.[0-9]+)['\"]?/", $workflowContents, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    private function resolveActBinary(): ?string
    {
        $actBinary = getenv('FLOW_ACT')
            ?: $this->executableFinder->find('act')
            ?: $this->executableFinder->find('act', null, $this->actSearchPaths());

        return $actBinary !== false && $actBinary !== '' ? $actBinary : null;
    }

    /**
     * @return array<string, string>|null
     */
    private function buildActEnvironment(string $phpVersion): ?array
    {
        $baseEnv = getenv();
        $baseEnv = is_array($baseEnv) ? $baseEnv : [];
        $baseEnv = array_filter($baseEnv, static fn (mixed $value): bool => $value !== false);

        $env = $baseEnv;
        $env['ACT'] = 'true';
        $env['FLOW_PHP_VERSION'] = $phpVersion;

        $home = $env['HOME'] ?? $_SERVER['HOME'] ?? $_ENV['HOME'] ?? null;
        if (! $this->isValidHomePath($home)) {
            $home = $this->homeDirectoryResolver->resolve();
        }

        if (! $this->isValidHomePath($home)) {
            return null;
        }

        $env['HOME'] = $home;

        return $env;
    }

    private function isValidHomePath(mixed $home): bool
    {
        return is_string($home) && $home !== '' && $home !== '~';
    }

    /**
     * @return array<string>
     */
    private function actSearchPaths(): array
    {
        return [
            '/opt/homebrew/bin',
            '/usr/local/bin',
            '/usr/bin',
            '/bin',
        ];
    }

    private function renderActNotFoundError(): void
    {
        $this->components->error('Could not locate the `act` binary.');
        $this->line('');
        $this->line('Checked:');
        $this->line('- PATH');

        foreach ($this->actSearchPaths() as $path) {
            $this->line('- '.$path);
        }

        $this->line('');
        $this->line('You can:');

        foreach ($this->actInstallInstructions() as $instruction) {
            $this->line($instruction);
        }

        $this->line('- OR set FLOW_ACT=/path/to/act');
    }

    private function renderMissingHomeError(): void
    {
        $this->components->error('Could not determine a HOME directory for running `act`.');
        $this->line('`flow:test` preserves your environment and requires HOME to be a real path.');
        $this->line('Try: HOME=/absolute/path/to/home php artisan flow:test');
    }

    /**
     * @return array<string>
     */
    private function actInstallInstructions(): array
    {
        return match (PHP_OS_FAMILY) {
            'Darwin' => ['- install via brew install act'],
            'Linux' => ['- install on Linux: https://nektosact.com/installation/index.html'],
            'Windows' => ['- install on Windows: choco install act-cli'],
            default => ['- install instructions: https://github.com/nektos/act#installation'],
        };
    }

    /**
     * @return array<string>
     */
    private function buildActCommand(string $workflow, string $actBinary = 'act', ?string $phpVersion = null): array
    {
        $event = $workflow === 'pipeline' ? 'push' : 'pull_request';
        $workflowPath = '.github/workflows/'.$workflow.'.yml';

        $command = [$actBinary, $event, '-W', $workflowPath];

        $job = (string) ($this->option('job') ?: '');
        if ($job !== '') {
            $command[] = '--job';
            $command[] = $job;
        }

        $arch = $this->resolvedContainerArchitecture();
        if ($arch !== '') {
            $command[] = '--container-architecture';
            $command[] = $arch;
        }

        if (is_string($phpVersion) && $phpVersion !== '') {
            $command[] = '--env';
            $command[] = 'FLOW_PHP_VERSION='.$phpVersion;
        }

        return $command;
    }

    /**
     * @return array<string>
     */
    private function displayActEnvValues(string $phpVersion): array
    {
        return ['ACT=true', 'FLOW_PHP_VERSION='.$phpVersion];
    }

    private function resolvedContainerArchitecture(): string
    {
        $arch = trim((string) ($this->option('arch') ?: ''));
        if ($arch !== '') {
            return $arch;
        }

        if (PHP_OS_FAMILY !== 'Darwin') {
            return '';
        }

        $machine = strtolower(php_uname('m'));
        if ($machine !== 'arm64' && $machine !== 'aarch64') {
            return '';
        }

        return 'linux/amd64';
    }

    private function commandToString(array $command): string
    {
        return implode(' ', array_map(
            static fn (string $part): string => str_contains($part, ' ') ? '"'.$part.'"' : $part,
            $command,
        ));
    }

    private function listWorkflows(string $path): void
    {
        $workflows = $this->inspector->listJobs($path);

        if ($workflows === []) {
            $this->components->warn('No workflow files found in .github/workflows.');

            return;
        }

        foreach ($workflows as $workflow => $jobs) {
            $this->line('Workflow: '.$workflow);

            if ($jobs === []) {
                $this->line('  jobs: none detected');

                continue;
            }

            foreach ($jobs as $job) {
                $this->line('  - '.$job);
            }
        }
    }
}
