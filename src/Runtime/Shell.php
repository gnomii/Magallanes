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

namespace Mage\Runtime;

/**
 * Helpers to build shell commands safely
 */
final class Shell
{
    /**
     * Quotes an argument for the shell, only when it contains characters the shell would interpret.
     * A leading "~" is kept unquoted so home relative paths keep working.
     */
    public static function arg(string $argument): string
    {
        if (preg_match('#^[A-Za-z0-9_\-.,:/@%+=~]+$#', $argument) === 1) {
            return $argument;
        }

        return escapeshellarg($argument);
    }

    /**
     * Prefixes a command with sudo. Chained commands are run in a single root shell,
     * simple commands are prefixed as is so sudoers rules on specific commands keep working.
     */
    public static function sudo(string $cmd): string
    {
        if (preg_match('/&&|\|\||;|\|/', $cmd) === 1) {
            return sprintf('sudo sh -c %s', escapeshellarg($cmd));
        }

        return sprintf('sudo %s', $cmd);
    }
}
