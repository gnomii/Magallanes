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
 * Prints each command before running it, then its output as it arrives
 */
class VerboseCommandRunner implements CommandRunnerInterface
{
    public function __construct(private CommandRunnerInterface $runner, private OutputInterface $output)
    {
    }

    public function getRunner(): CommandRunnerInterface
    {
        return $this->runner;
    }

    public function run(string $cmd, int $timeout, ?callable $onOutput = null): Process
    {
        $this->output->writeln(sprintf('            <fg=cyan>$</> %s', OutputFormatter::escape($cmd)));

        // Output arrives in chunks that may end mid-line: complete lines only are printed
        $pending = [Process::OUT => '', Process::ERR => ''];
        $process = $this->runner->run(
            $cmd,
            $timeout,
            function (string $type, string $buffer) use (&$pending, $onOutput): void {
                $lines = explode("\n", $pending[$type] . $buffer);
                $pending[$type] = array_pop($lines);
                foreach ($lines as $line) {
                    $this->printLine($type, $line);
                }

                if ($onOutput !== null) {
                    $onOutput($type, $buffer);
                }
            }
        );

        foreach ($pending as $type => $line) {
            if ($line !== '') {
                $this->printLine($type, $line);
            }
        }

        return $process;
    }

    private function printLine(string $type, string $line): void
    {
        $format = $type === Process::ERR ? '            <fg=red>></> %s' : '            > %s';
        $this->output->writeln(sprintf($format, OutputFormatter::escape(rtrim($line, "\r"))));
    }
}
