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

use Hermod\Runtime\Runtime;
use Hermod\Runtime\Shell;
use Symfony\Component\Process\Process;
use Hermod\Task\AbstractTask;
use Hermod\Task\Exception\SkipException;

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
        $isOld = fn (string $releaseId): bool => $releaseId < $oldestKept && $releaseId !== $currentReleaseId;
        // One connection for many releases, but not for all: the length of a command is limited
        foreach (array_chunk(array_filter($releases, $isOld), self::RELEASES_PER_COMMAND) as $releaseIds) {
            $markers = [];
            $paths = [];
            foreach ($releaseIds as $releaseId) {
                $markers[] = Shell::arg($hostPath . '/' . $this->runtime->getIncompleteMarker($releaseId));
                $paths[] = Shell::arg($hostPath . '/releases/' . $releaseId);
                if (in_array($releaseId . Runtime::INFO_SUFFIX, $entries, true)) {
                    $paths[] = Shell::arg($hostPath . '/' . $this->runtime->getReleaseInfoFile($releaseId));
                }
            }

            // Marked until it is gone: what would remain of a release must not pass for a good one.
            // On a full disk the marker cannot be written, and the removal is needed all the more
            $markers = implode(' ', $markers);
            $process = $this->runtime->runRemoteCommand(
                sprintf('touch %1$s; rm -rf %2$s && rm -f %1$s', $markers, implode(' ', $paths)),
                false,
                self::TIMEOUT_PER_RELEASE * count($releaseIds)
            );
            if (!$process->isSuccessful()) {
                return false;
            }
        }

        // Left by failed deployments, whose folder was removed without the marker
        $orphans = array_filter($entries, function (string $entry) use ($releases, $isOld): bool {
            $releaseId = basename($entry, Runtime::INCOMPLETE_SUFFIX);

            return $releaseId !== $entry && ctype_digit($releaseId)
                && !in_array($releaseId, $releases, true) && $isOld($releaseId);
        });
        foreach (array_chunk($orphans, self::RELEASES_PER_COMMAND) as $markers) {
            $paths = array_map(fn (string $marker): string => Shell::arg($hostPath . '/releases/' . $marker), $markers);
            if (!$this->runtime->runRemoteCommand('rm -f ' . implode(' ', $paths), false)->isSuccessful()) {
                return false;
            }
        }

        return true;
    }
}
