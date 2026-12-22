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

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

/**
 * Prints the commands instead of running them: every command succeeds with an empty output
 */
class DryRunCommandRunner implements CommandRunnerInterface
{
    public function __construct(private OutputInterface $output)
    {
    }

    public function run(string $cmd, int $timeout, ?callable $onOutput = null): Process
    {
        $this->output->writeln(sprintf('            <fg=cyan>[dry-run]</> %s', OutputFormatter::escape($cmd)));

        return new DryRunProcess($cmd);
    }
}
