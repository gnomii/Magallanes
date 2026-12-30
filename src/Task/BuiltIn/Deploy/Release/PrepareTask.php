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

namespace Hermod\Task\BuiltIn\Deploy\Release;

use Hermod\Deploy\ReleaseInfo;
use Hermod\Runtime\Shell;
use Symfony\Component\Process\Process;
use Hermod\Task\AbstractTask;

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
            'mkdir -p %s && touch %s && mkdir -p %s && echo %s > %s',
            Shell::arg($hostPath . '/releases'),
            Shell::arg($hostPath . '/' . $this->runtime->getIncompleteMarker($releaseId)),
            Shell::arg($hostPath . '/releases/' . $releaseId),
            Shell::arg($this->getInfo($releaseId)),
            Shell::arg($hostPath . '/' . $this->runtime->getReleaseInfoFile($releaseId))
        );

        /** @var Process $process */
        $process = $this->runtime->runRemoteCommand($cmdMakeDir, false);
        return $process->isSuccessful();
    }

    /**
     * Read once for all the hosts, now that the branch is checked out
     */
    private function getInfo(string $releaseId): string
    {
        $info = $this->runtime->getVar('release_info');
        if ($info === null) {
            $info = ReleaseInfo::collect($this->runtime)->toLine($releaseId);
            $this->runtime->setVar('release_info', $info);
        }

        return $info;
    }
}
