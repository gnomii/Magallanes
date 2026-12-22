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

namespace Mage\Tests\Runtime;

use Mage\Runtime\CommandRunner\CommandRunnerInterface;
use Symfony\Component\Process\Process;

/**
 * Records the commands in the RuntimeMockup instead of running them
 */
class MockCommandRunner implements CommandRunnerInterface
{
    public function __construct(private RuntimeMockup $runtime)
    {
    }

    public function run(string $cmd, int $timeout, ?callable $onOutput = null): Process
    {
        $process = $this->runtime->recordCommand($cmd, $timeout);
        if ($onOutput !== null && $process->getOutput() !== '') {
            $onOutput(Process::OUT, $process->getOutput());
        }

        return $process;
    }
}
