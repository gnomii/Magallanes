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

namespace Hermod\Task\BuiltIn\Symfony;

use Hermod\Task\Exception\ErrorException;
use Symfony\Component\Process\Process;

/**
 * Symfony Task - Cache Pool Clear
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class CachePoolClearTask extends AbstractSymfonyTask
{
    public function getName(): string
    {
        return 'symfony/cache-pool-clear';
    }

    public function getDescription(): string
    {
        return '[Symfony] Cache Pool Clear';
    }

    public function execute(): bool
    {
        $options = $this->getOptions();

        if (!$options['pools']) {
            throw new ErrorException('Parameter "pools" is not defined');
        }

        $command = sprintf(
            '%s cache:pool:clear %s --env=%s %s',
            $options['console'],
            $options['pools'],
            $options['env'],
            $options['flags']
        );

        /** @var Process $process */
        $process = $this->runtime->runCommand(trim($command));

        return $process->isSuccessful();
    }

    protected function getSymfonyOptions(): array
    {
        return ['pools' => null];
    }
}
