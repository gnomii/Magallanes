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

namespace Hermod\Runtime;

use Hermod\ExitCode;
use Hermod\Runtime\CommandRunner\CommandProcess;
use Hermod\Runtime\Exception\RuntimeException;

/**
 * State of a run stopped by Ctrl-C or by a signal: the command in progress finishes, or is stopped when the
 * user insists, no other one starts, then the usual recovery after a failure runs without being interrupted
 */
final class Interruption
{
    private bool $watched = false;
    private bool $requested = false;
    private bool $cleaningUp = false;
    private bool $inTask = false;
    private bool $stopping = false;
    private ?CommandProcess $command = null;

    /**
     * Signals are handled from now on
     */
    public function watch(): void
    {
        $this->watched = true;
    }

    public function isRequested(): bool
    {
        return $this->requested;
    }

    /**
     * Whether new commands are refused
     */
    public function refusesCommands(): bool
    {
        return $this->requested && !$this->cleaningUp;
    }

    /**
     * From now on, commands run to their end whatever the signals
     */
    public function beginCleanup(): void
    {
        $this->cleaningUp = true;
    }

    public function isCleaningUp(): bool
    {
        return $this->cleaningUp;
    }

    public function setInTask(bool $inTask): void
    {
        $this->inTask = $inTask;
    }

    /**
     * The command being run, null when it is over
     */
    public function setCommand(?CommandProcess $command): void
    {
        $this->command = $command;
        $this->stopping = false;
    }

    /**
     * Signals the commands must not receive: a terminal sends Ctrl-C to them as well, and an ssh cut short
     * leaves its command running on the host. A copy is not protected: it would hang instead of stopping
     *
     * @return list<int>
     */
    public function getShieldedSignals(CommandProcess $command): array
    {
        if (!$this->watched) {
            return [];
        }

        if ($this->cleaningUp) {
            return [SIGINT, SIGTERM, SIGHUP];
        }

        return $command->stopsOnCtrlC() ? [] : [SIGINT];
    }

    /**
     * Called by the signal handler
     *
     * @param bool $atOnce Whether to stop the command in progress on the first request
     * @return string What to tell the user
     * @throws RuntimeException to leave a task running code of its own
     */
    public function request(bool $atOnce): string
    {
        if ($this->cleaningUp) {
            return 'Already cleaning up, please wait.';
        }

        $insists = $this->requested || $atOnce || $this->command?->stopsOnCtrlC() === true;
        $this->requested = true;
        if ($this->command === null && !$this->inTask) {
            return 'Interrupted, cleaning up.';
        }

        if (!$insists) {
            return 'Interrupted: waiting for the current command to finish, press Ctrl-C again to stop it.';
        }

        if ($this->command === null) {
            throw new RuntimeException('Interrupted', ExitCode::INTERRUPTED);
        }

        // Its shell may be over while the processes it started are still stopping
        $this->command->signalAll($this->stopping ? SIGKILL : SIGTERM);
        $this->stopping = true;

        return 'Stopping the current command.';
    }
}
