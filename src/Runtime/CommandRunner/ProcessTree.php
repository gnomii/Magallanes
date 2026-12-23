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

namespace Mage\Runtime\CommandRunner;

/**
 * The processes started by a command: a signal sent to its shell does not reach them
 */
final class ProcessTree
{
    /**
     * To be read before the shell is stopped: its children cannot be found afterwards
     *
     * @return list<int>
     */
    public static function getDescendants(int $pid): array
    {
        if (DIRECTORY_SEPARATOR === '\\' || !function_exists('posix_kill')) {
            return [];
        }

        $children = self::readChildren();
        $descendants = [];
        $parents = [$pid];
        while ($parents !== []) {
            $found = $children[array_shift($parents)] ?? [];
            $descendants = array_merge($descendants, $found);
            $parents = array_merge($parents, $found);
        }

        return $descendants;
    }

    /**
     * @param list<int> $pids
     */
    public static function signal(array $pids, int $signal): void
    {
        foreach ($pids as $pid) {
            @posix_kill($pid, $signal);
        }
    }

    /**
     * Waits for the end of processes that were told to stop, then kills those still there
     *
     * @param list<int> $pids
     */
    public static function waitForEnd(array $pids, float $seconds): void
    {
        $end = microtime(true) + $seconds;
        do {
            $pids = array_values(array_filter($pids, fn (int $pid): bool => @posix_kill($pid, 0)));
            if ($pids === []) {
                return;
            }
            usleep(20000);
        } while (microtime(true) < $end);

        self::signal($pids, 9);
    }

    /**
     * @return array<int, list<int>> The children of each process
     */
    private static function readChildren(): array
    {
        $children = [];
        // Linux, where "ps" may be missing in a container
        foreach (glob('/proc/[0-9]*/stat') ?: [] as $file) {
            // The name of the program, between parentheses, may contain anything
            if (preg_match('/^(\d+) \(.*\) \S+ (\d+) /s', strval(@file_get_contents($file)), $match) === 1) {
                $children[intval($match[2])][] = intval($match[1]);
            }
        }

        if ($children === []) {
            $list = strval(@shell_exec('ps -A -o pid= -o ppid='));
            preg_match_all('/^\s*(\d+)\s+(\d+)\s*$/m', $list, $lines, PREG_SET_ORDER);
            foreach ($lines as $line) {
                $children[intval($line[2])][] = intval($line[1]);
            }
        }

        return $children;
    }
}
