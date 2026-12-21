<?php

/*
 * This file is part of the Magallanes package.
 *
 * (c) Andrés Montañez <andres@andresmontanez.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Mage\Runtime;

use Mage\Deploy\Strategy\ReleasesStrategy;
use Mage\Runtime\CommandRunner\CommandRunnerInterface;
use Mage\Runtime\CommandRunner\ProcessCommandRunner;
use Mage\Deploy\Strategy\RsyncStrategy;
use Mage\Deploy\Strategy\StrategyInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\Process\Process;
use Mage\Runtime\Exception\RuntimeException;
use Mage\Task\AbstractTask;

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

    /**
     * Default timeouts in seconds of the long running steps, overridable with the "timeouts" option
     */
    public const DEFAULT_TIMEOUTS = [
        'rsync' => 3600,
        'extract' => 600,
        'release' => 60,
    ];

    /**
     * @var array<string, mixed> Magallanes configuration
     */
    protected array $configuration = [];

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
    public function getVar(string $key, mixed $default = null): ?string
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
            $this->commandRunner = new ProcessCommandRunner();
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
     * Sets the Magallanes Configuration to the Runtime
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

        return array_merge(
            (is_array($userGlobalOptions) ? $userGlobalOptions : []),
            (is_array($userEnvOptions) ? $userEnvOptions : [])
        );
    }

    /**
     * Overwrites an Environment Configuration Option
     */
    public function setEnvOption(string $key, mixed $value): self
    {
        if ($this->environment !== null && $this->getEnvironmentConfiguration() !== null) {
            $this->configuration['environments'][$this->environment][$key] = $value;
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
        if (
            array_key_exists('environments', $this->configuration) &&
            array_key_exists($environment, $this->configuration['environments'])
        ) {
            $this->environment = $environment;
            return $this;
        }

        throw new RuntimeException(sprintf('The environment "%s" does not exists.', $environment), 100);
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
     * Retrieve the defined Tasks for the current Environment and Stage
     *
     * @return string[]
     */
    public function getTasks(): array
    {
        $environment = $this->getEnvironmentConfiguration();
        if ($environment === null || $this->stage === null) {
            return [];
        }

        $tasks = $environment[$this->stage] ?? null;
        return is_array($tasks) ? $tasks : [];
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
        if ($this->logger instanceof LoggerInterface) {
            $this->logger->log($level, $message);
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
    public function runRemoteCommand(string $cmd, bool $jail, int $timeout = 120): Process
    {
        $user = $this->getEnvOption('user', $this->getCurrentUser());
        $sudo = $this->getEnvOption('sudo', false);
        $host = $this->getHostName();
        $sshConfig = $this->getSSHConfig();

        $cmdDelegate = $cmd;
        if ($sudo === true) {
            $cmdDelegate = Shell::sudo($cmd);
        }

        if ($jail) {
            $jailPath = $this->getHostPath();
            if ($this->getReleaseId() !== null) {
                $jailPath = sprintf('%s/releases/%s', $jailPath, $this->getReleaseId());
            }
            $cmdDelegate = sprintf('cd %s && %s', Shell::arg($jailPath), $cmdDelegate);
        }

        // The remote command travels inside double quotes through the local shell:
        // escape every character the local shell would interpret there
        $cmdRemote = addcslashes($cmdDelegate, '\\"$`');
        $cmdLocal = sprintf(
            'ssh -p %d %s %s@%s "%s"',
            $sshConfig['port'],
            $sshConfig['flags'],
            $user,
            $host,
            $cmdRemote
        );

        return $this->runLocalCommand($cmdLocal, $timeout);
    }

    /**
     * Get the deployment path on the hosts, without trailing slash
     *
     * @throws RuntimeException if the "host_path" option is not defined
     */
    public function getHostPath(): string
    {
        $hostPath = rtrim(strval($this->getEnvOption('host_path', '')), '/');
        if ($hostPath === '') {
            throw new RuntimeException(
                sprintf('The "host_path" option is not defined for the environment "%s".', $this->getEnvironment()),
                110
            );
        }

        return $hostPath;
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
     * @return array<string, string>
     */
    public function getSSHConfig(): array
    {
        $sshConfig = $this->getEnvOption(
            'ssh',
            [
                'port' => 22,
                'flags' => self::DEFAULT_SSH_FLAGS
            ]
        );

        if ($this->getHostPort() !== null) {
            $sshConfig['port'] = $this->getHostPort();
        }

        if (!array_key_exists('port', $sshConfig)) {
            $sshConfig['port'] = '22';
        }

        if (!array_key_exists('flags', $sshConfig)) {
            $sshConfig['flags'] = self::DEFAULT_SSH_FLAGS;
        }

        if (!array_key_exists('timeout', $sshConfig)) {
            $sshConfig['timeout'] = 300;
        }

        return $sshConfig;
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
        if (strpos(strval($this->getWorkingHost()), ':') === false) {
            return $this->getWorkingHost();
        }

        $info = explode(':', $this->getWorkingHost());
        return strval($info[0]);
    }

    /**
     * Gets a Temporal File name
     */
    public function getTempFile(): string
    {
        return tempnam(sys_get_temp_dir(), 'mage');
    }

    /**
     * Get the current user
     */
    public function getCurrentUser(): string
    {
        if ($this->hasPosix()) {
            $userData = posix_getpwuid(posix_geteuid());
            return $userData['name'];
        }

        // Windows fallback
        return strval(getenv('USERNAME'));
    }

    /**
     * Name recorded in the deployment lock of the hosts
     */
    public function getLockOwner(): string
    {
        return $this->getCurrentUser();
    }

    /**
     * Shortcut for getting Branch information
     *
     * @return bool|string
     */
    public function getBranch(): mixed
    {
        return $this->getEnvOption('branch', false);
    }

    /**
     * Shortcut for getting Tag information
     *
     * @return bool|string
     */
    public function getTag(): mixed
    {
        return $this->getEnvOption('tag', false);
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
