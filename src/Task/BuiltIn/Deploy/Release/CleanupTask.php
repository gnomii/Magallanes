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

use Mage\Runtime\Runtime;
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
        $entries = explode("\n", trim($process->getOutput()));
        $releases = array_filter($entries, fn (string $release): bool => ctype_digit($release));
        sort($releases);

        // Releases that never went live do not count, or they would push out the good ones
        $isIncomplete = fn (string $release): bool => in_array($release . Runtime::INCOMPLETE_SUFFIX, $entries, true);
        $complete = array_values(array_filter($releases, fn (string $release): bool => !$isIncomplete($release)));
        if (count($complete) <= $maxReleases) {
            return true;
        }

        $oldestKept = $complete[count($complete) - $maxReleases];
        $releasesToDelete = array_slice($releases, 0, intval(array_search($oldestKept, $releases, true)));
        foreach ($releasesToDelete as $releaseId) {
            if ($releaseId === $currentReleaseId) {
                continue;
            }

            $cmdDeleteRelease = sprintf('rm -rf %s', Shell::arg($hostPath . '/releases/' . $releaseId));
            if ($isIncomplete($releaseId)) {
                $marker = $this->runtime->getIncompleteMarker($releaseId);
                $cmdDeleteRelease .= ' ' . Shell::arg($hostPath . '/' . $marker);
            }

            if (in_array($releaseId . Runtime::INFO_SUFFIX, $entries, true)) {
                $infoFile = $this->runtime->getReleaseInfoFile($releaseId);
                $cmdDeleteRelease .= ' ' . Shell::arg($hostPath . '/' . $infoFile);
            }

            /** @var Process $process */
            $process = $this->runtime->runRemoteCommand($cmdDeleteRelease, false);
            if (!$process->isSuccessful()) {
                return false;
            }
        }

        return true;
    }
}
