<?php

/*
 * This file is part of the Hermod package, formerly Magallanes.
 *
 * (c) 2011 - 2022 Andrés Montañez <andres@andresmontanez.com>
 * (c) 2026 gnomii <https://github.com/gnomii>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Hermod\Command\BuiltIn;

use Symfony\Component\Console\Attribute\AsCommand;
use Hermod\Hermod;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Hermod\Command\AbstractCommand;

/**
 * Version Command, return the current version of Hermod
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
#[AsCommand(name: 'version', description: 'Get the version of Hermod')]
class VersionCommand extends AbstractCommand
{
    /**
     * Executes the Command
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('Hermod v%s [%s]', Hermod::VERSION, Hermod::CODENAME));

        return self::SUCCESS;
    }
}
