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

namespace Hermod\Command\BuiltIn\Config;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Helper\Table;
use Hermod\Command\AbstractCommand;
use Hermod\Runtime\Value;

/**
 * Command for listing all the Environments
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
#[AsCommand(name: 'config:environments', description: 'List all Hermod configured Environments')]
class EnvironmentsCommand extends AbstractCommand
{
    /**
     * Execute the Command
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->requireConfig();

        $output->writeln('Starting <fg=blue>Hermod</>');
        $output->writeln('');

        $table = new Table($output);
        $table->setHeaders(['Environment', 'User', 'Branch', 'Hosts']);

        $environments = Value::map($this->runtime->getConfigOption('environments'));
        foreach ($environments as $environment => $config) {
            $config = Value::map($config);
            $hosts = Value::stringList($config['hosts'] ?? null);

            $row = [$environment];
            $row[] = Value::string($config['user'] ?? null, '-');
            $row[] = Value::string($config['branch'] ?? null, '-');
            $row[] = count($hosts) > 0 ? implode(PHP_EOL, $hosts) : '-';

            $table->addRow($row);
        }

        $table->render();

        $output->writeln('');
        $output->writeln('Finished <fg=blue>Hermod</>');

        return self::SUCCESS;
    }
}
