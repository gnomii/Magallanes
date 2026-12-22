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

use Symfony\Component\Console\Attribute\AsCommand;
use Mage\Mage;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Mage\Command\AbstractCommand;

/**
 * Version Command, return the current version of Magallanes
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
#[AsCommand(name: 'version', description: 'Get the version of Magallanes')]
class VersionCommand extends AbstractCommand
{
    /**
     * Executes the Command
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('Magallanes v%s [%s]', Mage::VERSION, Mage::CODENAME));

        return self::SUCCESS;
    }
}
