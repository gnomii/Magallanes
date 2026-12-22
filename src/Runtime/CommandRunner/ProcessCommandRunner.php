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
    public function run(string $cmd, int $timeout, ?callable $onOutput = null): Process
    {
        $process = CommandProcess::fromShellCommandline($cmd);
        $process->setTimeout($timeout);
        try {
            $process->run($onOutput);
        } catch (ProcessTimedOutException | ProcessSignaledException $exception) {
            $reason = $exception->getMessage() . "\n";
            $process->markInterrupted($reason);
            if ($onOutput !== null) {
                $onOutput(Process::ERR, $reason);
            }
        }

        return $process;
    }
}
