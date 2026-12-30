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

namespace Hermod\Tests\Task;

use Hermod\Task\AbstractTask;

/**
 * Custom Task for Testing
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class CustomTask extends AbstractTask
{
    public function getName(): string
    {
        return 'custom';
    }

    public function getDescription(): string
    {
        return '[Custom] Dummy Task';
    }

    public function execute(): bool
    {
        return true;
    }
}
