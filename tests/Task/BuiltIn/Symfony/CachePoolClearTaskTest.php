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

namespace Hermod\tests\Task\BuiltIn\Symfony;


use Hermod\Task\BuiltIn\Symfony\CachePoolClearTask;
use PHPUnit\Framework\TestCase;
use Hermod\Tests\Runtime\RuntimeMockup;
use Hermod\Task\Exception\ErrorException;

class CachePoolClearTaskTest extends TestCase
{
    /**
     * @var RuntimeMockup
     */
    private $runtime;

    public function setUp(): void
    {
        $this->runtime = new RuntimeMockup();
        $this->runtime->setConfiguration(['environments' => ['test' => []]]);
        $this->runtime->setEnvironment('test');
    }

    public function testAsseticDumpTask()
    {
        $task = new CachePoolClearTask();
        $task->setOptions(['env' => 'test']);
        $task->setRuntime($this->runtime);
        $this->assertEquals('[Symfony] Cache Pool Clear', $task->getDescription());

        try {
            $task->execute();
        } catch (ErrorException $exception) {
            $this->assertEquals('Parameter "pools" is not defined', $exception->getMessage());
        }
    }
}