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
