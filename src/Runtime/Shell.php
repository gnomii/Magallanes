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
     * A leading "~/" or "~user/" is kept unquoted so home relative paths keep working.
     */
    public static function arg(string $argument): string
    {
        if (preg_match('#^[A-Za-z0-9_\-.,:/@%+=~]+$#', $argument) === 1) {
            return $argument;
        }

        if (preg_match('#^(~[A-Za-z0-9_\-.]*/)(.+)$#sD', $argument, $match) === 1) {
            return $match[1] . self::arg($match[2]);
        }

        // escapeshellarg() drops the accents under the "C" locale, but knows how to quote for Windows
        return DIRECTORY_SEPARATOR === '\\' ? escapeshellarg($argument) : self::quote($argument);
    }

    /**
     * Prefixes a command with sudo. Chained commands are run in a single root shell,
     * simple commands are prefixed as is so sudoers rules on specific commands keep working.
     * "~" is the home of the SSH user in both cases: the root shell would take its own.
     */
    public static function sudo(string $cmd): string
    {
        if (preg_match('/&&|\|\||;|\|/', $cmd) === 1) {
            $home = preg_match('#(?<!\S)~(?=/|\s|$)#', $cmd) === 1 ? 'env HOME="$HOME" ' : '';

            return sprintf('sudo %ssh -c %s', $home, self::quote($cmd));
        }

        return sprintf('sudo %s', $cmd);
    }

    /**
     * The program run by a command, without its options nor the variables set before it
     */
    public static function program(string $command): string
    {
        return explode(' ', strval(preg_replace('/^(\w+=\S*\s+)+/', '', trim($command))))[0];
    }

    /**
     * Runs a script using the syntax of sh ("if", "for", "$(...)"), whatever the login shell of the host is:
     * it may be csh on FreeBSD
     */
    public static function script(string $script): string
    {
        return 'sh -c ' . self::quote($script);
    }

    /**
     * Quotes for the shell of the host: escapeshellarg() follows the local system, on Windows it drops "!" and "%"
     */
    private static function quote(string $text): string
    {
        return "'" . str_replace("'", "'\\''", $text) . "'";
    }
}
