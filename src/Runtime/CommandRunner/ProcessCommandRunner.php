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
 * Runs commands with Symfony Process, waiting for them to finish
 */
class ProcessCommandRunner implements CommandRunnerInterface
{
    public function run(string $cmd, int $timeout, ?callable $onOutput = null): Process
    {
        $process = Process::fromShellCommandline($cmd);
        $process->setTimeout($timeout);
        $process->run($onOutput);

        return $process;
    }
}
