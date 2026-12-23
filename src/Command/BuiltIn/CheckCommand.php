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

namespace Mage\Command\BuiltIn;

use Mage\Command\AbstractCommand;
use Mage\Deploy\Preflight;
use Mage\ExitCode;
use Mage\Runtime\Exception\RuntimeException;
use Mage\Runtime\Value;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Tells whether an environment is ready for a deployment
 */
#[AsCommand(name: 'check', description: 'Check that an environment is ready for a deployment')]
class CheckCommand extends AbstractCommand
{
    private int $problems = 0;

    protected function configure(): void
    {
        $this
            ->addArgument('environment', InputArgument::REQUIRED, 'Name of the environment to check');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->requireConfig();

        $output->writeln('Starting <fg=blue>Magallanes</>');
        $output->writeln('');

        try {
            $this->runtime->setEnvironment(Value::string($input->getArgument('environment')));
            $this->checkHostPath();
            $output->writeln(sprintf('    Environment: <fg=green>%s</>', $this->runtime->getEnvironment()));
            $output->writeln('');

            $preflight = new Preflight($this->runtime);
            $this->report($output, 'This machine', $preflight->checkLocal());

            $hosts = $this->runtime->getHosts();
            if (count($hosts) === 0) {
                $output->writeln('    No hosts defined');
            }
            foreach ($hosts as $host) {
                $this->report($output, 'Host ' . $host, $preflight->checkHost($host));
            }

            $output->writeln('');
            if ($this->problems > 0) {
                throw new RuntimeException(
                    sprintf('Not ready, problems found: %d', $this->problems),
                    ExitCode::CHECK_FAILED
                );
            }
            $output->writeln('    <fg=green>Ready</>');
            $output->writeln('');
        } catch (RuntimeException $exception) {
            $output->writeln(sprintf('<error>%s</error>', $exception->getMessage()));
            $this->statusCode = $this->getExitCode($exception);
        }

        $output->writeln('Finished <fg=blue>Magallanes</>');

        return $this->statusCode;
    }

    /**
     * @param string[] $problems
     */
    private function report(OutputInterface $output, string $place, array $problems): void
    {
        $this->problems += count($problems);
        $output->writeln(sprintf(
            '    %s: %s',
            $place,
            $problems === [] ? '<fg=green>OK</>' : '<fg=red>FAIL</>'
        ));
        foreach ($problems as $problem) {
            $output->writeln('        - ' . OutputFormatter::escape($problem));
            $this->log(sprintf('%s: %s', $place, $problem));
        }
    }
}
