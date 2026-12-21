<?php

/*
 * This file is part of the Magallanes package.
 *
 * (c) Andrés Montañez <andres@andresmontanez.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Mage\Command\BuiltIn;

use Mage\Command\AbstractCommand;
use Mage\Deploy\HostLock;
use Mage\Runtime\Exception\RuntimeException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Removes a stale deployment lock from the hosts of an environment
 */
class UnlockCommand extends AbstractCommand
{
    protected function configure(): void
    {
        $this
            ->setName('deploy:unlock')
            ->setDescription('Remove the deployment lock from the hosts of an environment')
            ->addArgument('environment', InputArgument::REQUIRED, 'Name of the environment to unlock');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->requireConfig();

        $output->writeln('Starting <fg=blue>Magallanes</>');
        $output->writeln('');

        try {
            $this->runtime->setEnvironment($input->getArgument('environment'));
            $this->checkHostPath();

            $failed = (new HostLock($this->runtime))->forceRelease();
            if (count($failed) > 0) {
                throw new RuntimeException(sprintf('Unable to unlock host(s): %s', implode(', ', $failed)), 121);
            }

            $output->writeln(sprintf('    Environment <fg=green>%s</> unlocked', $this->runtime->getEnvironment()));
            $output->writeln('');
        } catch (RuntimeException $exception) {
            $output->writeln(sprintf('<error>%s</error>', $exception->getMessage()));
            $this->statusCode = $this->getExitCode($exception);
        }

        $output->writeln('Finished <fg=blue>Magallanes</>');

        return $this->statusCode;
    }
}
