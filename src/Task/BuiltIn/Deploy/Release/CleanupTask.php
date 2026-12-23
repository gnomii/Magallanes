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
    private const RELEASES_PER_COMMAND = 50;
    private const TIMEOUT_PER_RELEASE = 120;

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
        $pathsToDelete = [];
        foreach ($releasesToDelete as $releaseId) {
            if ($releaseId === $currentReleaseId) {
                continue;
            }

            $paths = Shell::arg($hostPath . '/releases/' . $releaseId);
            if ($isIncomplete($releaseId)) {
                $marker = $this->runtime->getIncompleteMarker($releaseId);
                $paths .= ' ' . Shell::arg($hostPath . '/' . $marker);
            }

            if (in_array($releaseId . Runtime::INFO_SUFFIX, $entries, true)) {
                $infoFile = $this->runtime->getReleaseInfoFile($releaseId);
                $paths .= ' ' . Shell::arg($hostPath . '/' . $infoFile);
            }

            $pathsToDelete[] = $paths;
        }

        // One connection for many releases, but not for all: the length of a command is limited
        foreach (array_chunk($pathsToDelete, self::RELEASES_PER_COMMAND) as $paths) {
            $process = $this->runtime->runRemoteCommand(
                'rm -rf ' . implode(' ', $paths),
                false,
                self::TIMEOUT_PER_RELEASE * count($paths)
            );
            if (!$process->isSuccessful()) {
                return false;
            }
        }

        return true;
    }
}
