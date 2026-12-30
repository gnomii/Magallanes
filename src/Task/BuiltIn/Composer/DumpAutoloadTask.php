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

namespace Hermod\Task\BuiltIn\Composer;

use Symfony\Component\Process\Process;

/**
 * Composer Task - Generate Autoload
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class DumpAutoloadTask extends AbstractComposerTask
{
    public function getName(): string
    {
        return 'composer/dump-autoload';
    }

    public function getDescription(): string
    {
        return '[Composer] Dump Autoload';
    }

    public function execute(): bool
    {
        $options = $this->getOptions();
        $cmd = sprintf('%s dump-autoload %s', $options['path'], $options['flags']);

        /** @var Process $process */
        $process = $this->runtime->runCommand(trim($cmd));

        return $process->isSuccessful();
    }

    protected function getComposerOptions(): array
    {
        return ['flags' => '--optimize'];
    }
}
