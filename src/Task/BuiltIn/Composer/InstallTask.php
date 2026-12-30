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
 * Composer Task - Install Vendors
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class InstallTask extends AbstractComposerTask
{
    public function getName(): string
    {
        return 'composer/install';
    }

    public function getDescription(): string
    {
        return '[Composer] Install';
    }

    public function execute(): bool
    {
        $options = $this->getOptions();
        $cmd = sprintf('%s install %s', $options['path'], $options['flags']);

        /** @var Process $process */
        $process = $this->runtime->runCommand(trim($cmd), intval($options['timeout']));

        return $process->isSuccessful();
    }

    protected function getComposerOptions(): array
    {
        return ['flags' => '--optimize-autoloader', 'timeout' => 120];
    }
}
