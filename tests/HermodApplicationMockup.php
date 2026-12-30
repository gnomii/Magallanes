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

use Hermod\Tests\Runtime\RuntimeMockup;
use Hermod\HermodApplication;

class HermodApplicationMockup extends HermodApplication
{
    /**
     * Gets the Runtime instance to use
     *
     * @return RuntimeMockup
     */
    protected function instantiateRuntime(): RuntimeMockup
    {
        return new RuntimeMockup();
    }
}
