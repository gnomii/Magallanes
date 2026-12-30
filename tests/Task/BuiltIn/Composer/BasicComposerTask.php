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

namespace Hermod\Tests\Task\BuiltIn\Composer;

use Hermod\Task\BuiltIn\Composer\AbstractComposerTask;
use Symfony\Component\Process\Process;

/**
 * Basic Composer Task
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class BasicComposerTask extends AbstractComposerTask
{
    public function getName(): string
    {
        return 'composer/help';
    }

    public function getDescription(): string
    {
        return '[Composer] Help';
    }

    public function execute(): bool
    {
        $options = $this->getOptions();
        $cmd = sprintf('%s help', $options['path']);

        /** @var Process $process */
        $process = $this->runtime->runCommand(trim($cmd));

        return $process->isSuccessful();
    }
}
