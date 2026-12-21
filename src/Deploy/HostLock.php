<?php

/*
 * This file is part of the Magallanes package.
 *
 * (c) Andrés Montañez <andres@andresmontanez.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Mage\Deploy;

use Mage\Runtime\Exception\RuntimeException;
use Mage\Runtime\Runtime;
use Mage\Runtime\Shell;

/**
 * Prevents two deployments from running on the same hosts at the same time.
 * The lock is a directory created atomically with mkdir in the host path.
 */
class HostLock
{
    public const DIRECTORY = '.mage.lock';

    /** @var string[] Hosts locked by this instance */
    private array $lockedHosts = [];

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
                $lockDir = $hostPath . '/' . self::DIRECTORY;
                $cmdLock = sprintf(
                    'mkdir -p %s && mkdir %s && echo %s $(date -u +%%FT%%TZ) > %s',
                    Shell::arg($hostPath),
                    Shell::arg($lockDir),
                    Shell::arg($this->runtime->getLockOwner()),
                    Shell::arg($lockDir . '/info')
                );

                if (!$this->runtime->runRemoteCommand($cmdLock, false)->isSuccessful()) {
                    throw $this->lockedException($host, $lockDir);
                }

                $this->lockedHosts[] = $host;
            } finally {
                $this->runtime->setWorkingHost(null);
            }
        }
    }

    /**
     * Unlocks the hosts locked by this instance
     */
    public function release(): void
    {
        $this->remove($this->lockedHosts);
        $this->lockedHosts = [];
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

    private function lockedException(string $host, string $lockDir): RuntimeException
    {
        $process = $this->runtime->runRemoteCommand(sprintf('cat %s', Shell::arg($lockDir . '/info')), false);
        $holder = trim($process->getOutput());
        if (!$process->isSuccessful() || $holder === '') {
            return new RuntimeException(sprintf('Unable to lock host "%s".', $host), 120);
        }

        return new RuntimeException(sprintf(
            'Host "%s" is locked by %s. If no deployment is running, remove the lock with "mage deploy:unlock %s".',
            $host,
            $holder,
            $this->runtime->getEnvironment()
        ), 120);
    }

    /**
     * @return string[]
     */
    private function getHosts(): array
    {
        $hosts = $this->runtime->getEnvOption('hosts', []);
        return is_array($hosts) ? array_values(array_filter($hosts, 'is_string')) : [];
    }
}
