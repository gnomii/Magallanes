<?php

/*
 * This file is part of the Hermod package.
 *
 * (c) Andrés Montañez <andres@andresmontanez.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Hermod;

/**
 * Gives hermod.phar access to the classes of the project (custom tasks and their dependencies).
 * The autoloader of the project runs its own code: it is loaded only when a class of the project is needed.
 */
final class ProjectAutoloader
{
    private static bool $loading = false;

    /**
     * @param string $autoload The vendor/autoload.php of the project
     * @param string $ownNamespace Namespace of the dependencies bundled in the PHAR, never searched in the project
     * @param mixed $ownLoader The Composer loader of the PHAR. Its class is not named: the build prefixes it
     */
    public static function register(string $autoload, string $ownNamespace, mixed $ownLoader): void
    {
        $load = static function (string $class) use (&$load, $autoload, $ownNamespace, $ownLoader): void {
            if ($ownNamespace !== '' && str_starts_with($class, $ownNamespace . '\\')) {
                return;
            }

            /** @var callable(string): void $load */
            spl_autoload_unregister($load);
            self::requireProject($autoload);

            // Composer puts the project first: put the PHAR back in front, so its Hermod classes win over a copy
            if (
                is_object($ownLoader)
                && method_exists($ownLoader, 'unregister')
                && method_exists($ownLoader, 'register')
            ) {
                $ownLoader->unregister();
                $ownLoader->register(true);
            }

            spl_autoload_call($class);
        };

        spl_autoload_register($load);
    }

    /**
     * A file of the project may call exit: without this, the command would end with a success, having done nothing
     */
    private static function requireProject(string $autoload): void
    {
        self::$loading = true;
        register_shutdown_function(static function () use ($autoload): void {
            if (self::$loading) {
                printf('Error: "%s" stopped hermod while it was being loaded.' . PHP_EOL, $autoload);
                exit(ExitCode::STARTUP_FAILED);
            }
        });

        try {
            require $autoload;
        } finally {
            self::$loading = false;
        }
    }
}
