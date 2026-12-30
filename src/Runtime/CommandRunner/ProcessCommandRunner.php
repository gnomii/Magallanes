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

namespace Hermod\Runtime\CommandRunner;

use Hermod\Runtime\Interruption;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Runs commands with Symfony Process, waiting for them to finish.
 * A command stopped by its timeout or by a signal is a failed process, not an exception: callers go on
 * with their own failure handling (recovery of the hosts, unlock...)
 */
class ProcessCommandRunner implements CommandRunnerInterface
{
    public function __construct(private Interruption $interruption = new Interruption())
    {
    }

    public function run(string $cmd, int $timeout, ?callable $onOutput = null): Process
    {
        $process = CommandProcess::fromShellCommandline($cmd);
        $process->setTimeout($timeout);
        if ($this->interruption->refusesCommands()) {
            $process->markInterrupted("Not run: hermod was interrupted\n");
            return $process;
        }

        $this->interruption->setCommand($process);
        try {
            $this->startShielded($process, $onOutput);
            $process->wait();
        } catch (ProcessTimedOutException | ProcessSignaledException $exception) {
            $reason = $exception->getMessage() . "\n";
            $process->markInterrupted($reason);
            if ($onOutput !== null) {
                $onOutput(Process::ERR, $reason);
            }
        } finally {
            $process->waitForStopped();
            $this->interruption->setCommand(null);
        }

        return $process;
    }

    /**
     * Starts a command that ignores some signals: it inherits what hermod ignores at that moment.
     * Process::setIgnoredSignals() is not enough, some shells (dash) reset the mask it relies on.
     *
     * @param (callable(string, string): void)|null $onOutput
     */
    private function startShielded(CommandProcess $process, ?callable $onOutput): void
    {
        $signals = $this->interruption->getShieldedSignals($process);
        if ($signals === []) {
            $process->start($onOutput);
            return;
        }

        // Blocked meanwhile: one received at that moment is handled right after, not lost
        pcntl_sigprocmask(SIG_BLOCK, $signals);
        $handlers = [];
        foreach ($signals as $signal) {
            $handlers[$signal] = pcntl_signal_get_handler($signal);
            pcntl_signal($signal, SIG_IGN);
        }

        try {
            $process->start($onOutput);
        } finally {
            foreach ($handlers as $signal => $handler) {
                pcntl_signal($signal, $handler);
            }
            pcntl_sigprocmask(SIG_UNBLOCK, $signals);
        }
    }
}
