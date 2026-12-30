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
use Hermod\Runtime\CommandRunner\VerboseCommandRunner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Process\Process;

class VerboseCommandRunnerTest extends TestCase
{
    /**
     * @param array<int, array{string, string}> $chunks
     */
    private function runWithChunks(array $chunks, ?callable $onOutput = null): string
    {
        $runner = new class ($chunks) implements CommandRunnerInterface {
            /** @param array<int, array{string, string}> $chunks */
            public function __construct(private array $chunks)
            {
            }

            public function run(string $cmd, int $timeout, ?callable $onOutput = null): Process
            {
                foreach ($this->chunks as [$type, $buffer]) {
                    if ($onOutput !== null) {
                        $onOutput($type, $buffer);
                    }
                }
                return new ProcessMockup($cmd);
            }
        };

        $output = new BufferedOutput();
        (new VerboseCommandRunner($runner, $output))->run('make', 60, $onOutput);

        return $output->fetch();
    }

    public function testChunksEndingMidLineAreJoined(): void
    {
        $display = $this->runWithChunks([[Process::OUT, 'a'], [Process::OUT, "b\nc\n"]]);

        $this->assertSame("            $ make\n            > ab\n            > c\n", $display);
    }

    public function testLastLineWithoutNewlineIsPrinted(): void
    {
        $display = $this->runWithChunks([[Process::OUT, "one\r\ntwo"]]);

        $this->assertSame("            $ make\n            > one\n            > two\n", $display);
    }

    public function testStreamsAreKeptApart(): void
    {
        $display = $this->runWithChunks([[Process::OUT, 'out'], [Process::ERR, "err\n"], [Process::OUT, "put\n"]]);

        $this->assertSame("            $ make\n            > err\n            > output\n", $display);
    }

    public function testCallerStillReceivesRawChunks(): void
    {
        $received = [];
        $this->runWithChunks([[Process::OUT, 'a'], [Process::OUT, "b\n"]], function ($type, $buffer) use (&$received) {
            $received[] = $buffer;
        });

        $this->assertSame(['a', "b\n"], $received);
    }
}
