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
 * Runs a shell command on the local machine, remote commands included (through ssh)
 */
interface CommandRunnerInterface
{
    /**
     * @param int $timeout Timeout in seconds, 0 for none
     * @param (callable(string, string): void)|null $onOutput Called with the type (Process::OUT or Process::ERR)
     *                                                       and each chunk of output, as it arrives
     */
    public function run(string $cmd, int $timeout, ?callable $onOutput = null): Process;
}
