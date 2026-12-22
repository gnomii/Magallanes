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

namespace Mage\Task\BuiltIn\Deploy\Release;

use Mage\Runtime\Shell;
use Symfony\Component\Process\Process;
use Mage\Task\AbstractTask;

/**
 * Release Task - Create the Release Directory
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class PrepareTask extends AbstractTask
{
    public function getName(): string
    {
        return 'deploy/release/prepare';
    }

    public function getDescription(): string
    {
        return '[Release] Preparing Release';
    }

    public function execute(): bool
    {
        $hostPath = $this->runtime->getHostPath();

        $releaseId = strval($this->runtime->getReleaseId());

        // The marker comes first: a release folder without it has been live
        $cmdMakeDir = sprintf(
            'mkdir -p %s && touch %s && mkdir -p %s',
            Shell::arg($hostPath . '/releases'),
            Shell::arg($hostPath . '/' . $this->runtime->getIncompleteMarker($releaseId)),
            Shell::arg($hostPath . '/releases/' . $releaseId)
        );

        /** @var Process $process */
        $process = $this->runtime->runRemoteCommand($cmdMakeDir, false);
        return $process->isSuccessful();
    }
}
