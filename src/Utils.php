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

namespace Hermod;

use Hermod\Runtime\Runtime;

/**
 * Utility class for resolving trivial operations
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class Utils
{
    /**
     * Given a stage code it will resolve a human friendly name
     */
    public function getStageName(string $stage): string
    {
        switch ($stage) {
            case Runtime::PRE_DEPLOY:
                return 'Pre Deploy';

            case Runtime::ON_DEPLOY:
                return 'On Deploy';

            case Runtime::POST_DEPLOY:
                return 'Post Deploy';

            case Runtime::ON_RELEASE:
                return 'On Release';

            case Runtime::POST_RELEASE:
                return 'Post Release';
        }

        return $stage;
    }

    /**
     * Given a Release ID, convert it to a DateTime instance
     */
    public function getReleaseDate(string $releaseId): \DateTime
    {
        $formatted = sprintf(
            '%d%d%d%d-%d%d-%d%d %d%d:%d%d:%d%d',
            $releaseId[0],
            $releaseId[1],
            $releaseId[2],
            $releaseId[3],
            $releaseId[4],
            $releaseId[5],
            $releaseId[6],
            $releaseId[7],
            $releaseId[8],
            $releaseId[9],
            $releaseId[10],
            $releaseId[11],
            $releaseId[12],
            $releaseId[13]
        );

        return new \DateTime($formatted);
    }

    /**
     * The timezone of php.ini, for the dates people read. Hermod itself works in UTC (see bin/hermod),
     * so that release IDs always sort in the order of the deployments
     */
    public function getLocalTimezone(): \DateTimeZone
    {
        try {
            return new \DateTimeZone(strval(ini_get('date.timezone')));
        } catch (\Exception) {
            // Not defined, or unknown
            return new \DateTimeZone(date_default_timezone_get());
        }
    }

    /**
     * Given a number of seconds, write it in a human friendly way
     */
    public function getDuration(float $seconds): string
    {
        if ($seconds < 59.95) {
            return sprintf('%.1F s', $seconds);
        }

        $total = intval(round($seconds));
        if ($total < 3600) {
            return sprintf('%d min %02d s', intdiv($total, 60), $total % 60);
        }

        return sprintf('%d h %02d min %02d s', intdiv($total, 3600), intdiv($total % 3600, 60), $total % 60);
    }

    /**
     * Given a Date, calculate friendly how much time has passed
     */
    public function getTimeDiff(\DateTime $releaseDate): string
    {
        $now = new \DateTime();
        $diff = $now->diff($releaseDate);

        if ($diff->days > 7) {
            return '';
        }

        if ($diff->days == 7) {
            return 'a week ago';
        }

        if ($diff->days >= 1) {
            return sprintf('%d day(s) ago', $diff->days);
        }

        if ($diff->h >= 1) {
            return sprintf('%d hour(s) ago', $diff->h);
        }

        if ($diff->i >= 1) {
            return sprintf('%d minute(s) ago', $diff->i);
        }

        return 'just now';
    }
}
