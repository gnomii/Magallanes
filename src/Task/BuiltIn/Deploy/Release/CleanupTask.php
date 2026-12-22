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
use Mage\Task\Exception\SkipException;

/**
 * Release Task - Cleanup old releases
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class CleanupTask extends AbstractTask
{
    public function getName(): string
    {
        return 'deploy/release/cleanup';
    }

    public function getDescription(): string
    {
        return '[Release] Cleaning up old Releases';
    }

    public function execute(): bool
    {
        $maxReleases = $this->runtime->getEnvOption('releases');
        if (!is_int($maxReleases) || $maxReleases < 1) {
            // "releases: true" enables releases without a limit: nothing to clean up
            throw new SkipException();
        }

        $hostPath = $this->runtime->getHostPath();
        $currentReleaseId = $this->runtime->getReleaseId();

        $cmdListReleases = sprintf('ls -1 %s', Shell::arg($hostPath . '/releases'));

        /** @var Process $process */
        $process = $this->runtime->runRemoteCommand($cmdListReleases, false);
        if (!$process->isSuccessful()) {
            return false;
        }

        // Only numeric entries are releases, anything else in the folder is left alone
        $releases = array_values(array_filter(
            explode("\n", trim($process->getOutput())),
            fn (string $release): bool => ctype_digit($release)
        ));

        if (count($releases) <= $maxReleases) {
            return true;
        }

        sort($releases);
        $releasesToDelete = array_slice($releases, 0, count($releases) - $maxReleases);
        foreach ($releasesToDelete as $releaseId) {
            if ($releaseId === $currentReleaseId) {
                continue;
            }

            $cmdDeleteRelease = sprintf('rm -rf %s', Shell::arg($hostPath . '/releases/' . $releaseId));

            /** @var Process $process */
            $process = $this->runtime->runRemoteCommand($cmdDeleteRelease, false);
            if (!$process->isSuccessful()) {
                return false;
            }
        }

        return true;
    }
}
