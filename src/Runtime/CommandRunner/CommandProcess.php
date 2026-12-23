<?php

/*
 * This file is part of the Magallanes package.
 *
 * (c) Andrés Montañez <andres@andresmontanez.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Mage\Runtime\CommandRunner;

use Symfony\Component\Process\Process;

/**
 * A process that can be marked as interrupted, by its timeout or by a signal
 */
class CommandProcess extends Process
{
    private const SIGNAL_TERM = 15;

    private ?string $interruption = null;

    /** @var list<int> Processes told to stop along with this one */
    private array $stopped = [];

    /**
     * Scp and rsync stop at once on Ctrl-C even when started with the signal ignored, and so does an ssh going
     * through a shared connection: mage cannot wait for their end
     */
    public function stopsOnCtrlC(): bool
    {
        return preg_match('/^(scp|rsync)\s|^ssh\s.*\sControlPath=/s', $this->getCommandLine()) === 1;
    }

    /**
     * Sends a signal to the command and to all the processes it started
     */
    public function signalAll(int $signal): void
    {
        $pid = $this->getPid();
        $descendants = $pid === null ? [] : ProcessTree::getDescendants($pid);
        $this->stopped = array_values(array_unique([...$this->stopped, ...$descendants]));
        if ($this->isRunning()) {
            // First, or the shell would go on with its next command
            $this->signal($signal);
        }
        ProcessTree::signal($this->stopped, $signal);
    }

    /**
     * Waits for the processes told to stop: the hosts must not be unlocked while one still writes there
     */
    public function waitForStopped(): void
    {
        ProcessTree::waitForEnd($this->stopped, 5);
        $this->stopped = [];
    }

    /**
     * Called by Process itself when the timeout is reached
     */
    public function stop(float $timeout = 10, ?int $signal = null): ?int
    {
        if ($this->isRunning() && DIRECTORY_SEPARATOR !== '\\') {
            $this->signalAll($signal ?? self::SIGNAL_TERM);
        }

        return parent::stop($timeout, $signal);
    }

    /**
     * Records why the process was stopped: it is a failure even if the command then exited with 0
     */
    public function markInterrupted(string $reason): void
    {
        $this->interruption = $reason;
    }

    public function isSuccessful(): bool
    {
        return $this->interruption === null && parent::isSuccessful();
    }

    /**
     * Empty when the command was refused, never started
     */
    public function getOutput(): string
    {
        return $this->isStarted() ? parent::getOutput() : '';
    }

    public function getErrorOutput(): string
    {
        return ($this->isStarted() ? parent::getErrorOutput() : '') . $this->interruption;
    }
}
