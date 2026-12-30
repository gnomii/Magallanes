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

class TestCaseTask extends AbstractTask
{
    public function getName(): string
    {
        return 'test';
    }

    public function getDescription(): string
    {
        return '[Test] This is a Test Task';
    }

    public function execute(): bool
    {
        return true;
    }

    public function getOptions()
    {
        return $this->options;
    }
}
