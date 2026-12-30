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
