<?php

/*
 * This file is part of the Hermod package, formerly Magallanes.
 *
 * (c) 2011 - 2022 Andrés Montañez <andres@andresmontanez.com>
 * (c) 2026 gnomii <https://github.com/gnomii>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Hermod\Runtime;

use Hermod\ExitCode;
use Hermod\Deploy\Strategy\ReleasesStrategy;
use Hermod\Runtime\CommandRunner\CommandRunnerInterface;
use Hermod\Runtime\CommandRunner\ProcessCommandRunner;
use Hermod\Deploy\Strategy\RsyncStrategy;
use Hermod\Deploy\Strategy\StrategyInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\Process\Process;
use Hermod\Runtime\Exception\RuntimeException;
use Hermod\Task\AbstractTask;

/**
 * Runtime is a container of all run in time configuration, stages of progress, hosts being deployed, etc.
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class Runtime
{
    public const PRE_DEPLOY = 'pre-deploy';
    public const ON_DEPLOY = 'on-deploy';
    public const POST_DEPLOY = 'post-deploy';
    public const ON_RELEASE = 'on-release';
    public const POST_RELEASE = 'post-release';

    /**
     * Default SSH flags: host keys are checked, unknown hosts are trusted on first use
     */
    public const DEFAULT_SSH_FLAGS = '-q -o StrictHostKeyChecking=accept-new';

    public const INCOMPLETE_SUFFIX = '.incomplete';

    public const INFO_SUFFIX = '.info';

    /**
     * Default timeouts in seconds of the long running steps, overridable with the "timeouts" option
     */
    public const DEFAULT_TIMEOUTS = [
        'rsync' => 3600,
        'extract' => 600,
        'release' => 60,
    ];

    /**
     * @var array<string, mixed> Hermod configuration
     */
    protected array $configuration = [];

    protected bool $dryRun = false;

    private ?Interruption $interruption = null;

    private ?SshConnections $sshConnections = null;

    /** Identifies the locks taken by this run */
    private ?string $lockSignature = null;

    /**
     * @var string|null Environment being deployed
     */
    protected ?string $environment = null;

    /**
     * @var string|null Stage of Deployment
     */
    protected ?string $stage = null;

    /**
     * @var string|null The host being deployed to
     */
    protected ?string $workingHost = null;

    /**
     * @var string|null The Release ID
     */
    protected ?string $releaseId = null;

    /**
     * @var array<string, string> Hold a bag of variables for sharing information between tasks, if needed
     */
    protected $vars = [];

    protected ?LoggerInterface $logger = null;

    protected ?CommandRunnerInterface $commandRunner = null;

    /**
     * @var bool Indicates if a Rollback operation is in progress
     */
    protected bool $rollback = false;

    public function isWindows(): bool
    {
        return stripos(PHP_OS, 'WIN') === 0;
    }

    /**
     * With --dry-run commands are printed instead of being run: a task acting without them (HTTP call,
     * file written in PHP...) must check it
     */
    public function isDryRun(): bool
    {
        return $this->dryRun;
    }

    public function setDryRun(bool $dryRun): self
    {
        $this->dryRun = $dryRun;
        return $this;
    }

    public function getInterruption(): Interruption
    {
        return $this->interruption ??= new Interruption();
    }

    public function hasPosix(): bool
    {
        return function_exists('posix_getpwuid');
    }

    /**
     * Generate the Release ID
     */
    public function generateReleaseId(): self
    {
        $this->setReleaseId(date('YmdHis'));
        return $this;
    }

    /**
     * Sets the Release ID
     */
    public function setReleaseId(string $releaseId): self
    {
        $this->releaseId = $releaseId;
        return $this;
    }

    /**
     * Retrieve the current Release ID
     */
    public function getReleaseId(): ?string
    {
        return $this->releaseId;
    }

    /**
     * Sets the Runtime in Rollback mode On or Off
     */
    public function setRollback(bool $inRollback): self
    {
        $this->rollback = $inRollback;
        return $this;
    }

    /**
     * Indicates if Runtime is in rollback
     */
    public function inRollback(): bool
    {
        return $this->rollback;
    }

    /**
     * Sets a value in the Vars bag
     */
    public function setVar(string $key, string $value): self
    {
        $this->vars[$key] = $value;
        return $this;
    }

    /**
     * Retrieve a value from the Vars bag, or a default (null) if not set
     */
    public function getVar(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, $this->vars)) {
            return $this->vars[$key];
        }

        return $default;
    }

    /**
     * Sets the runner used to execute every command
     */
    public function setCommandRunner(CommandRunnerInterface $commandRunner): self
    {
        $this->commandRunner = $commandRunner;
        return $this;
    }

    /**
     * Retrieve the runner used to execute every command
     */
    public function getCommandRunner(): CommandRunnerInterface
    {
        if ($this->commandRunner === null) {
            $this->commandRunner = new ProcessCommandRunner($this->getInterruption());
        }

        return $this->commandRunner;
    }

    /**
     * Sets the Logger instance
     */
    public function setLogger(?LoggerInterface $logger = null): self
    {
        $this->logger = $logger;
        return $this;
    }

    /**
     * Sets the Hermod Configuration to the Runtime
     *
     * @param array<string, mixed> $configuration
     */
    public function setConfiguration(array $configuration): self
    {
        $this->configuration = $configuration;
        return $this;
    }

    /**
     * Retrieve the Configuration
     *
     * @return array<string, mixed> $configuration
     */
    public function getConfiguration(): array
    {
        return $this->configuration;
    }

    /**
     * Retrieves the Configuration Option for a specific section in the configuration
     */
    public function getConfigOption(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->configuration)) {
            return $this->configuration[$key];
        }

        return $default;
    }

    /**
     * A global configuration option as a string
     */
    public function getConfigString(string $key, string $default = ''): string
    {
        return Value::string($this->getConfigOption($key), $default);
    }

    /**
     * An option of the current environment as a string
     */
    public function getEnvString(string $key, string $default = ''): string
    {
        return Value::string($this->getEnvOption($key), $default);
    }

    /**
     * The hosts of the current environment
     *
     * @return list<string>
     */
    public function getHosts(): array
    {
        return Value::stringList($this->getEnvOption('hosts'));
    }

    /**
     * Returns the Configuration Option for a specific section the current Environment
     */
    public function getEnvOption(string $key, mixed $default = null): mixed
    {
        $environment = $this->getEnvironmentConfiguration();
        if ($environment !== null && array_key_exists($key, $environment)) {
            return $environment[$key];
        }

        return $default;
    }

    /**
     * Configuration of the current Environment, null when there is none
     *
     * @return array<mixed>|null
     */
    private function getEnvironmentConfiguration(): ?array
    {
        $environments = $this->configuration['environments'] ?? null;
        if ($this->environment === null || !is_array($environments)) {
            return null;
        }

        $environment = $environments[$this->environment] ?? null;
        return is_array($environment) ? $environment : null;
    }

    /**
     * Shortcut to get the the configuration option for a specific environment and merge it with
     * the global one (environment specific overrides the global one if present).
     *
     * @param array<string, mixed> $defaultEnv
     * @return array<string, mixed>
     */
    public function getMergedOption(string $key, array $defaultEnv = []): array
    {
        $userGlobalOptions = $this->getConfigOption($key, $defaultEnv);
        $userEnvOptions = $this->getEnvOption($key, $defaultEnv);

        return array_merge(Value::map($userGlobalOptions), Value::map($userEnvOptions));
    }

    /**
     * Overwrites an Environment Configuration Option
     */
    public function setEnvOption(string $key, mixed $value): self
    {
        $environment = $this->getEnvironmentConfiguration();
        if ($this->environment !== null && $environment !== null) {
            $environment[$key] = $value;
            $environments = Value::map($this->configuration['environments']);
            $environments[$this->environment] = $environment;
            $this->configuration['environments'] = $environments;
        }

        return $this;
    }

    /**
     * Sets the working Environment
     *
     * @throws RuntimeException
     */
    public function setEnvironment(string $environment): self
    {
        $environments = $this->configuration['environments'] ?? null;
        if (is_array($environments) && array_key_exists($environment, $environments)) {
            $this->environment = $environment;
            return $this;
        }

        throw new RuntimeException(
            sprintf('The environment "%s" does not exists.', $environment),
            ExitCode::UNKNOWN_ENVIRONMENT
        );
    }

    /**
     * Returns the current working Environment
     */
    public function getEnvironment(): ?string
    {
        return $this->environment;
    }

    /**
     * Sets the working stage
     */
    public function setStage(string $stage): self
    {
        $this->stage = $stage;
        return $this;
    }

    /**
     * Retrieve the current working Stage
     */
    public function getStage(): ?string
    {
        return $this->stage;
    }

    /**
     * Retrieve the defined Tasks for the current Environment and Stage:
     * a task name, or a map of a task name to its options
     *
     * @return list<string|array<mixed>>
     */
    public function getTasks(): array
    {
        $environment = $this->getEnvironmentConfiguration();
        if ($environment === null || $this->stage === null) {
            return [];
        }

        $tasks = $environment[$this->stage] ?? null;
        if (!is_array($tasks)) {
            return [];
        }

        $list = [];
        foreach ($tasks as $task) {
            if (is_string($task) || is_array($task)) {
                $list[] = $task;
            }
        }

        return $list;
    }

    /**
     * Sets the working Host
     */
    public function setWorkingHost(?string $host): self
    {
        $this->workingHost = $host;
        return $this;
    }

    /**
     * Retrieve the working Host
     */
    public function getWorkingHost(): ?string
    {
        return $this->workingHost;
    }

    /**
     * Logs a Message into the Logger
     */
    public function log(string $message, string $level = LogLevel::DEBUG): void
    {
        if (!$this->logger instanceof LoggerInterface) {
            return;
        }

        try {
            $this->logger->log($level, $message);
        } catch (\Throwable $exception) {
            // Such as a full disk: the hosts still have to be recovered and unlocked
            $this->logger = null;
            file_put_contents('php://stderr', sprintf(
                "Warning: the log stops here, it cannot be written: %s\n",
                explode("\n", $exception->getMessage())[0]
            ));
        }
    }

    /**
     * Executes a command, it will be run Locally or Remotely based on the working Stage
     */
    public function runCommand(string $cmd, int $timeout = 120): Process
    {
        switch ($this->getStage()) {
            case self::ON_DEPLOY:
            case self::ON_RELEASE:
            case self::POST_RELEASE:
                return $this->runRemoteCommand($cmd, true, $timeout);
            default:
                return $this->runLocalCommand($cmd, $timeout);
        }
    }

    /**
     * Execute a command locally
     */
    public function runLocalCommand(string $cmd, int $timeout = 120): Process
    {
        $this->log($cmd, LogLevel::INFO);

        $process = $this->getCommandRunner()->run($cmd, $timeout);

        $this->log($process->getOutput(), LogLevel::DEBUG);
        if (!$process->isSuccessful()) {
            $this->log($process->getErrorOutput(), LogLevel::ERROR);
        }

        return $process;
    }

    /**
     * Executes a command remotely, if jail is true, it will run inside the Host Path and the Release (if available)
     */
    public function runRemoteCommand(string $cmd, bool $jail, int $timeout = 120, bool $useSudo = true): Process
    {
        $user = $this->getEnvString('user', $this->getCurrentUser());
        $sudo = $this->getEnvOption('sudo', false);
        $host = strval($this->getHostName());
        $sshConfig = $this->getSSHConfig();

        $cmdDelegate = $cmd;
        if ($sudo === true && $useSudo) {
            $cmdDelegate = Shell::sudo($cmd);
        }

        if ($jail) {
            $jailPath = $this->getHostPath();
            if ($this->getReleaseId() !== null) {
                $jailPath = sprintf('%s/releases/%s', $jailPath, $this->getReleaseId());
            }
            $cmdDelegate = sprintf('cd %s && %s', Shell::arg($jailPath), $cmdDelegate);
        }

        $cmdLocal = sprintf(
            'ssh -p %d %s %s@%s %s',
            $sshConfig['port'],
            $sshConfig['flags'] . $this->getSharedConnectionFlags(),
            $user,
            $host,
            $this->quoteForLocalShell($cmdDelegate)
        );

        return $this->runLocalCommand($cmdLocal, $timeout);
    }

    /**
     * The remote command travels inside double quotes through the local shell:
     * escapes every character interpreted there
     */
    private function quoteForLocalShell(string $cmd): string
    {
        if (!$this->isWindows()) {
            return '"' . addcslashes($cmd, '\\"$`') . '"';
        }

        // Format Symfony Process expects for a quoted argument on Windows: it hands the argument over through a
        // variable, so cmd.exe interprets nothing in it. A bare "!" would be lost, inverting the tests sent to the host
        $escaped = strval(preg_replace('/(\\\\+)$/D', '$1$1', $cmd));

        return '"' . strtr($escaped, [
            '"' => '""',
            '^' => '"^^"',
            '%' => '"^%"',
            '!' => '"^!"',
            "\n" => '!LF!',
        ]) . '"';
    }

    /**
     * Get the deployment path on the hosts, without trailing slash
     *
     * @throws RuntimeException if the "host_path" option is not defined
     */
    public function getHostPath(): string
    {
        $hostPath = rtrim($this->getEnvString('host_path'), '/');
        if ($hostPath === '') {
            throw new RuntimeException(
                sprintf(
                    'The "host_path" option is not defined for the environment "%s".',
                    strval($this->getEnvironment())
                ),
                ExitCode::HOST_PATH_MISSING
            );
        }

        return $hostPath;
    }

    /**
     * Marker of a release that never went live, relative to the host path. It sits beside the release folder,
     * is created with it and removed by the symlink switch: a killed deployment leaves it behind.
     */
    public function getIncompleteMarker(string $releaseId): string
    {
        return 'releases/' . $releaseId . self::INCOMPLETE_SUFFIX;
    }

    /**
     * File telling where a release comes from, relative to the host path, beside the release folder
     */
    public function getReleaseInfoFile(string $releaseId): string
    {
        return 'releases/' . $releaseId . self::INFO_SUFFIX;
    }

    /**
     * Timeout in seconds of a long running step ("rsync", "extract" or "release"), 0 for none
     */
    public function getTimeout(string $step): int
    {
        $timeouts = $this->getEnvOption('timeouts', []);
        if (is_array($timeouts) && is_int($timeouts[$step] ?? null)) {
            return $timeouts[$step];
        }

        return self::DEFAULT_TIMEOUTS[$step] ?? 120;
    }

    /**
     * Get the SSH configuration based on the environment
     *
     * @return array{port: int, flags: string, scp_flags: string, timeout: int}
     */
    public function getSSHConfig(): array
    {
        $sshConfig = $this->getEnvOption('ssh', []);
        $sshConfig = is_array($sshConfig) ? $sshConfig : [];

        $flags = Value::string($sshConfig['flags'] ?? null, self::DEFAULT_SSH_FLAGS);

        return [
            'port' => $this->getHostPort() ?? Value::int($sshConfig['port'] ?? null, 22),
            'flags' => $flags,
            'scp_flags' => Value::string($sshConfig['scp_flags'] ?? null, $flags),
            'timeout' => Value::int($sshConfig['timeout'] ?? null, 300),
        ];
    }

    /**
     * Options to add to the flags of ssh, scp and rsync to share the connection to the working host, with a leading
     * space. Only for commands to that host: whatever the destination, ssh sends the command to the shared one.
     */
    public function getSharedConnectionFlags(): string
    {
        $sshConfig = $this->getEnvOption('ssh', []);
        if (!is_array($sshConfig) || ($sshConfig['multiplex'] ?? false) !== true || !$this->canShareConnections()) {
            return '';
        }

        $user = $this->getEnvString('user', $this->getCurrentUser());
        $port = $this->getSSHConfig()['port'];

        return $this->getSshConnections()->getFlags(sprintf('%s@%s:%d', $user, $this->getHostName(), $port));
    }

    /**
     * Closes the SSH connections shared by the commands of this run
     */
    public function closeConnections(): void
    {
        $this->sshConnections?->close(fn (string $cmd): Process => $this->runLocalCommand($cmd, 10));
    }

    private function getSshConnections(): SshConnections
    {
        return $this->sshConnections ??= new SshConnections();
    }

    /**
     * The ssh of Windows cannot share a connection, and --dry-run opens none. An ssh through a shared connection
     * stops on Ctrl-C, which the cleanup must not do
     */
    private function canShareConnections(): bool
    {
        return !$this->isWindows()
            && !$this->isDryRun()
            && !$this->getInterruption()->isCleaningUp()
            && $this->getWorkingHost() !== null;
    }

    /**
     * Get the current Host Port or default ssh port
     */
    public function getHostPort(): ?int
    {
        $info = explode(':', strval($this->getWorkingHost()));
        return isset($info[1]) ? intval($info[1]) : null;
    }

    /**
     * Get the current Host Name
     */
    public function getHostName(): ?string
    {
        $host = $this->getWorkingHost();
        if ($host === null || !str_contains($host, ':')) {
            return $host;
        }

        return explode(':', $host)[0];
    }

    /**
     * Gets a Temporal File name
     */
    public function getTempFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'hermod');
        if ($file === false) {
            throw new RuntimeException('Unable to create a temporary file', ExitCode::TEMPORARY_FILE_FAILED);
        }

        return $file;
    }

    /**
     * Get the current user
     */
    public function getCurrentUser(): string
    {
        if ($this->hasPosix()) {
            $userData = posix_getpwuid(posix_geteuid());
            if ($userData !== false) {
                return $userData['name'];
            }
        }

        // Windows fallback
        return strval(getenv('USERNAME'));
    }

    /**
     * Content of the deployment lock of the hosts: the user, the date, and a token identifying this run.
     * Built here rather than on the host, whose shell may not know "$(date)"
     */
    public function getLockSignature(): string
    {
        return $this->lockSignature ??= sprintf(
            '%s %s run-%s',
            $this->getCurrentUser(),
            gmdate('Y-m-d\TH:i:s\Z'),
            bin2hex(random_bytes(8))
        );
    }

    /**
     * The branch to deploy, false when none is set
     */
    public function getBranch(): string|false
    {
        $branch = $this->getEnvString('branch');
        return $branch === '' ? false : $branch;
    }

    /**
     * The tag to deploy, false when none is set
     */
    public function getTag(): string|false
    {
        $tag = $this->getEnvString('tag');
        return $tag === '' ? false : $tag;
    }

    /**
     * Guesses the Deploy Strategy to use
     */
    public function guessStrategy(): StrategyInterface
    {
        $strategy = new RsyncStrategy();

        if ($this->getEnvOption('releases', false)) {
            $strategy = new ReleasesStrategy();
        }

        $strategy->setRuntime($this);
        return $strategy;
    }
}
