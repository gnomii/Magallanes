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

namespace Hermod\Task\BuiltIn\FS;

use Hermod\Runtime\Shell;
use Symfony\Component\Process\Process;

/**
 * File System Task - Copy a File
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class CopyTask extends AbstractFileTask
{
    public function getName(): string
    {
        return 'fs/copy';
    }

    public function getDescription(): string
    {
        try {
            return sprintf('[FS] Copy "%s" to "%s"', $this->getFile('from'), $this->getFile('to'));
        } catch (\Exception $exception) {
            return '[FS] Copy [missing parameters]';
        }
    }

    public function execute(): bool
    {
        $copyFrom = $this->getFile('from');
        $copyTo = $this->getFile('to');
        $flags = $this->getStringOption('flags');

        $cmd = sprintf('cp %s %s %s', $flags, Shell::arg($copyFrom), Shell::arg($copyTo));

        /** @var Process $process */
        $process = $this->runtime->runCommand($cmd);

        return $process->isSuccessful();
    }

    protected function getParameters(): array
    {
        return ['from', 'to', 'flags'];
    }

    public function getDefaults(): array
    {
        return ['flags' => '-p'];
    }
}
