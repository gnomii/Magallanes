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

namespace Hermod\Tests\Task\BuiltIn;

use Hermod\Runtime\Runtime;
use Hermod\Task\BuiltIn\SleepTask;
use Hermod\Tests\Runtime\RuntimeMockup;
use PHPUnit\Framework\TestCase;

class SleepTaskTest extends TestCase
{
    public function testTaskWithDefault()
    {
        $runtime = new RuntimeMockup();
        $runtime->setConfiguration(['environments' => ['test' => []]]);
        $runtime->setEnvironment('test');

        $task = new SleepTask();
        $task->setRuntime($runtime);

        $this->assertSame('[Sleep] Sleeping for 1 second(s)', $task->getDescription());
        $task->execute();
    }

    public function testTaskWithValue()
    {
        $runtime = new RuntimeMockup();
        $runtime->setConfiguration(['environments' => ['test' => []]]);
        $runtime->setEnvironment('test');

        $task = new SleepTask();
        $task->setOptions(['seconds' => 2]);
        $task->setRuntime($runtime);

        $this->assertSame('[Sleep] Sleeping for 2 second(s)', $task->getDescription());

        $startedAt = microtime(true);
        $task->execute();
        $finishedAt = microtime(true);

        $this->assertGreaterThanOrEqual(2, $finishedAt - $startedAt);
    }

    public function testDryRunDoesNotSleep(): void
    {
        $runtime = new Runtime();
        $runtime->setDryRun(true);
        $task = new SleepTask();
        $task->setOptions(['seconds' => 5]);
        $task->setRuntime($runtime);

        $start = microtime(true);
        $this->assertTrue($task->execute());
        $this->assertLessThan(1, microtime(true) - $start);
    }
}
