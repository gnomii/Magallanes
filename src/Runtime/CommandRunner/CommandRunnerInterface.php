<?php

/*
 * This file is part of the Magallanes package.
 *
 * (c) Andrés Montañez <andres@andresmontanez.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Mage\Runtime\CommandRunner;

use Symfony\Component\Process\Process;

/**
 * Runs a shell command on the local machine, remote commands included (through ssh)
 */
interface CommandRunnerInterface
{
    /**
     * @param int $timeout Timeout in seconds, 0 for none
     */
    public function run(string $cmd, int $timeout): Process;
}
