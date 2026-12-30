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

use Hermod\Task\Exception\ErrorException;
use Exception;
use PHPUnit\Framework\TestCase;

class AbstractTaskTest extends TestCase
{
    public function testFailingTask()
    {
        $task = new TestCaseFailTask();

        try {
            $task->execute();
            $this->assertTrue(false, 'TestCaseFailTask did not throw exception');
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof ErrorException);

            if ($exception instanceof ErrorException) {
                $this->assertEquals('This is a text...', $exception->getTrimmedMessage(14));
                $this->assertEquals('This is a text with a lot of characters', $exception->getTrimmedMessage());
                $this->assertEquals('This is a text with a lot of characters', $exception->getMessage());
            }
        }
    }
}
