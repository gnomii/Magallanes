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

/*
 * PHP-Scoper configuration used by Box to build mage.phar: the dependencies bundled in the PHAR
 * are prefixed, so they cannot clash with those of the project being deployed. The Mage namespace
 * is kept as is, since the custom tasks of the project extend its classes. The prefix is fixed so
 * it does not change from one build to the next.
 * Symfony Process is kept as is too: the Runtime gives its Process objects to the custom tasks, which
 * may name that class in their types. The copy of the PHAR is used, even if the project has its own.
 */
return [
    'prefix' => 'MageVendor',
    'exclude-namespaces' => ['Mage', 'Symfony\Component\Process'],
];
