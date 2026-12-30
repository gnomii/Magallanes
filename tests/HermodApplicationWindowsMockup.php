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

namespace Hermod\Tests;

use Hermod\Tests\Runtime\RuntimeWindowsMockup;
use Hermod\HermodApplication;
use Hermod\Runtime\Runtime;

class HermodApplicationWindowsMockup extends HermodApplication
{
    /**
     * Gets the Runtime instance to use
     *
     * @return RuntimeWindowsMockup
     */
    protected function instantiateRuntime(): Runtime
    {
        return new RuntimeWindowsMockup();
    }
}
