<?php

/*
 * This file is part of the Hermod package.
 *
 * (c) Andrés Montañez <andres@andresmontanez.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Hermod\Deploy;

use Hermod\ExitCode;
use Hermod\Runtime\Exception\RuntimeException;
use Hermod\Runtime\Runtime;
use Hermod\Runtime\Shell;

/**
 * Prevents two deployments from running on the same hosts at the same time.
 * The lock is a directory created atomically with mkdir in the host path.
 */
class HostLock
{
    /** Former name of Hermod, kept so that an older version sees the lock */
    public const DIRECTORY = '.mage.lock';

    /** @var string[] Hosts locked by this instance */
    private array $lockedHosts = [];

    /** Host whose lock was being taken when hermod was interrupted: nobody knows if it was */
    private ?string $uncertainHost = null;

    public function __construct(private Runtime $runtime)
    {
    }

    public function isEnabled(): bool
    {
        return $this->runtime->getEnvOption('lock', true) !== false;
    }

    /**
     * Locks every host of the environment, stops at the first host already locked
     *
     * @throws RuntimeException
     */
    public function acquire(): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        foreach ($this->getHosts() as $host) {
            $this->runtime->setWorkingHost($host);
            try {
                $hostPath = $this->runtime->getHostPath();
                $this->createHostPath($hostPath);
                $lockDir = $hostPath . '/' . self::DIRECTORY;
                $cmdLock = sprintf(
                    'mkdir -p %s && mkdir %s && echo %s > %s',
                    Shell::arg($hostPath),
                    Shell::arg($lockDir),
                    Shell::arg($this->runtime->getLockSignature()),
                    Shell::arg($lockDir . '/info')
                );

                $process = $this->runtime->runRemoteCommand($cmdLock, false);
                if (!$process->isSuccessful()) {
                    if ($this->runtime->getInterruption()->isRequested()) {
                        $this->uncertainHost = $host;
                    }
                    $holder = $this->readHolder($lockDir);
                    if ($holder !== $this->runtime->getLockSignature()) {
                        throw $this->lockedException($host, $holder, $process->getErrorOutput());
                    }

                    // Our own lock, taken through another entry of "hosts" with the same path: that entry
                    // removes it. On the first host, the lock was taken but the answer was lost.
                    if ($this->lockedHosts !== []) {
                        continue;
                    }
                }

                $this->lockedHosts[] = $host;
            } finally {
                $this->runtime->setWorkingHost(null);
            }
        }
    }

    /**
     * Rsync copies without sudo: the folder must belong to the user when that is possible
     */
    private function createHostPath(string $hostPath): void
    {
        if ($this->runtime->getEnvOption('sudo', false) !== true || $this->runtime->getEnvOption('releases', false)) {
            return;
        }

        $cmdCreate = sprintf('[ -d %1$s ] || mkdir -p %1$s 2>/dev/null || true', Shell::arg($hostPath));
        $this->runtime->runRemoteCommand(Shell::script($cmdCreate), false, useSudo: false);
    }

    /**
     * Unlocks the hosts locked by this instance
     *
     * @return string[] The hosts where the lock could not be removed
     */
    public function release(): array
    {
        if ($this->uncertainHost !== null) {
            $this->runtime->setWorkingHost($this->uncertainHost);
            $lockDir = $this->runtime->getHostPath() . '/' . self::DIRECTORY;
            if ($this->readHolder($lockDir) === $this->runtime->getLockSignature()) {
                $this->lockedHosts[] = $this->uncertainHost;
            }
            $this->runtime->setWorkingHost(null);
            $this->uncertainHost = null;
        }

        $failed = $this->remove($this->lockedHosts);
        $this->lockedHosts = [];

        return $failed;
    }

    /**
     * Removes the lock of every host of the environment, whoever holds it
     *
     * @return string[] The hosts where the lock could not be removed
     */
    public function forceRelease(): array
    {
        return $this->remove($this->getHosts());
    }

    /**
     * @param string[] $hosts
     * @return string[] The hosts where the lock could not be removed
     */
    private function remove(array $hosts): array
    {
        $failed = [];
        foreach ($hosts as $host) {
            $this->runtime->setWorkingHost($host);
            $lockDir = $this->runtime->getHostPath() . '/' . self::DIRECTORY;
            if (!$this->runtime->runRemoteCommand(sprintf('rm -rf %s', Shell::arg($lockDir)), false)->isSuccessful()) {
                $failed[] = $host;
            }
            $this->runtime->setWorkingHost(null);
        }

        return $failed;
    }

    /**
     * Content of the lock found on the working host, empty when there is none or it cannot be read
     */
    private function readHolder(string $lockDir): string
    {
        $process = $this->runtime->runRemoteCommand(sprintf('cat %s', Shell::arg($lockDir . '/info')), false);

        return $process->isSuccessful() ? trim($process->getOutput()) : '';
    }

    private function lockedException(string $host, string $holder, string $cause): RuntimeException
    {
        $environment = $this->runtime->getEnvironment();
        if ($holder === '') {
            $cause = trim($cause);
            return new RuntimeException(sprintf(
                'Unable to lock host "%s"%s. The user must be able to run "mkdir" in "host_path" over SSH.'
                    . ' If a killed deployment left its lock, remove it with "hermod deploy:unlock %s".'
                    . ' To deploy without locking the hosts, set "lock: false" in the environment.',
                $host,
                $cause === '' ? '' : sprintf(' (%s)', $cause),
                $environment
            ), ExitCode::HOST_LOCKED);
        }

        return new RuntimeException(sprintf(
            'Host "%s" is locked by %s. If no deployment is running, remove the lock with "hermod deploy:unlock %s".',
            $host,
            preg_replace('/ run-\w+$/D', '', $holder),
            $environment
        ), ExitCode::HOST_LOCKED);
    }

    /**
     * @return list<string>
     */
    private function getHosts(): array
    {
        return $this->runtime->getHosts();
    }
}
