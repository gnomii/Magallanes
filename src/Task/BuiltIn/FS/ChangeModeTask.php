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
 * @author Marian Bäuerle
 */
class ChangeModeTask extends AbstractFileTask
{
    public function getName(): string
    {
        return 'fs/chmod';
    }

    public function getDescription(): string
    {
        try {
            return sprintf('[FS] Change mode of "%s" to "%s"', $this->getFile('file'), $this->getStringOption('mode'));
        } catch (\Exception $exception) {
            return '[FS] Chmod [missing parameters]';
        }
    }

    public function execute(): bool
    {
        $file = $this->getFile('file');
        $mode = $this->getStringOption('mode');
        $flags = $this->getStringOption('flags');

        $cmd = sprintf('chmod %s %s %s', $flags, $mode, Shell::arg($file));

        /** @var Process $process */
        $process = $this->runtime->runCommand($cmd);

        return $process->isSuccessful();
    }

    protected function getParameters(): array
    {
        return ['file', 'mode', 'flags'];
    }

    public function getDefaults(): array
    {
        return ['flags' => null];
    }
}
