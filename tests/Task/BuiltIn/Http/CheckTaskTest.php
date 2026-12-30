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

namespace Hermod\Tests\Task\BuiltIn\Http;

use Hermod\Runtime\Runtime;
use Hermod\Task\BuiltIn\Http\CheckTask;
use Hermod\Task\Exception\ErrorException;
use Hermod\Tests\Runtime\RuntimeMockup;
use PHPUnit\Framework\TestCase;

class CheckTaskTest extends TestCase
{
    private const CURL = "curl -sS -o /dev/null -w '%{http_code}' --max-time ";

    /**
     * @param array<string, mixed> $options
     */
    private function task(array $options, RuntimeMockup $runtime): CheckTask
    {
        $runtime->setConfiguration(['environments' => ['test' => ['user' => 'tester', 'host_path' => '/var/www']]]);
        $runtime->setEnvironment('test');
        $task = new CheckTask();
        $task->setOptions($options + ['delay' => 0]);
        $task->setRuntime($runtime);

        return $task;
    }

    public function testExpectedStatusSucceedsAtOnce(): void
    {
        $runtime = new RuntimeMockup();
        $command = self::CURL . '5 https://example.com/';
        $runtime->forceOutput($command, '200');

        $task = $this->task(['url' => 'https://example.com/'], $runtime);

        $this->assertSame('[Http] Checking https://example.com/', $task->getDescription());
        $this->assertTrue($task->execute());
        $this->assertSame([$command], $runtime->getRanCommands());
    }

    public function testRunsOnTheHostWithItsOptions(): void
    {
        $runtime = new RuntimeMockup();
        $runtime->setReleaseId('1234');
        $runtime->setStage(Runtime::ON_RELEASE)->setWorkingHost('web1:2222');
        $command = 'ssh -p 2222 -q -o StrictHostKeyChecking=accept-new tester@web1 "cd /var/www/releases/1234 && '
            . self::CURL . '9 -k \'http://web1/test?r=1234&a=1\'"';
        $runtime->forceOutput($command, '204');

        $task = $this->task([
            'url' => 'http://%host%/%environment%?r=%release%&a=1',
            'status' => 204,
            'timeout' => 9,
            'flags' => '-k',
        ], $runtime);

        $this->assertTrue($task->execute());
        $this->assertSame([$command], $runtime->getRanCommands());
    }

    public function testOtherStatusFailsAfterEveryAttempt(): void
    {
        $runtime = new RuntimeMockup();
        $command = self::CURL . '5 https://example.com/';
        $runtime->forceOutput($command, '502');

        try {
            $this->task(['url' => 'https://example.com/', 'attempts' => 3], $runtime)->execute();
            $this->fail('No exception');
        } catch (ErrorException $exception) {
            $this->assertSame('Got status 502 instead of 200, attempts: 3', $exception->getTrimmedMessage());
        }
        $this->assertSame([$command, $command, $command], $runtime->getRanCommands());
    }

    public function testNoAnswerFails(): void
    {
        $runtime = new RuntimeMockup();
        $runtime->forceFail(self::CURL . '5 https://example.com/');
        $runtime->forceOutput(self::CURL . '5 https://example.com/', '000');

        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('No answer, attempts: 1');
        $this->task(['url' => 'https://example.com/', 'attempts' => 1], $runtime)->execute();
    }

    public function testUrlIsRequired(): void
    {
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Parameter "url" is not defined');
        $this->task([], new RuntimeMockup())->execute();
    }

    public function testDryRunOnlyPrintsTheRequest(): void
    {
        $runtime = new RuntimeMockup();
        $runtime->setDryRun(true);

        $this->assertTrue($this->task(['url' => 'https://example.com/'], $runtime)->execute());
        $this->assertCount(1, $runtime->getRanCommands());
    }
}
