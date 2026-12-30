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

namespace Hermod\Tests\Runtime;

use Hermod\Runtime\CommandRunner\CommandRunnerInterface;
use Hermod\Runtime\CommandRunner\ProcessCommandRunner;
use Hermod\Runtime\Runtime;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class CommandRunnerTest extends TestCase
{
    public function testRuntimeDelegatesLocalCommandsToTheRunner(): void
    {
        $runner = new class implements CommandRunnerInterface {
            /** @var array<int, array{string, int}> */
            public array $calls = [];

            public function run(string $cmd, int $timeout, ?callable $onOutput = null): Process
            {
                $this->calls[] = [$cmd, $timeout];
                return new ProcessMockup($cmd);
            }
        };

        $runtime = new Runtime();
        $runtime->setCommandRunner($runner);
        $runtime->runLocalCommand('ls -l', 42);

        $this->assertSame([['ls -l', 42]], $runner->calls);
    }

    public function testDefaultRunnerExecutesTheCommand(): void
    {
        $runtime = new Runtime();
        $this->assertInstanceOf(ProcessCommandRunner::class, $runtime->getCommandRunner());

        $process = $runtime->runLocalCommand('echo "hermod"', 5);

        $this->assertTrue($process->isSuccessful());
        $this->assertSame("hermod\n", $process->getOutput());
        $this->assertSame(5.0, $process->getTimeout());
    }

    public function testTimeoutIsAFailureNotAnException(): void
    {
        $output = '';
        $process = (new ProcessCommandRunner())->run(
            'sleep 5',
            1,
            function (string $type, string $buffer) use (&$output): void {
                $output .= $buffer;
            }
        );

        $this->assertFalse($process->isSuccessful());
        $this->assertStringContainsString('exceeded the timeout of 1 seconds', $process->getErrorOutput());
        $this->assertStringContainsString('exceeded the timeout of 1 seconds', $output);
    }

    public function testTimeoutIsAFailureEvenWhenTheCommandExitsWithZero(): void
    {
        $process = (new ProcessCommandRunner())->run('trap "exit 0" TERM; sleep 3 & wait', 1);

        $this->assertFalse($process->isSuccessful());
    }

    public function testCommandKilledByASignalIsAFailureNotAnException(): void
    {
        $process = (new ProcessCommandRunner())->run('kill -9 $$', 5);

        $this->assertFalse($process->isSuccessful());
    }
}
