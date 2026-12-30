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

namespace Hermod\Tests\Command\BuiltIn;

use Hermod\ExitCode;
use Symfony\Component\Process\PhpProcess;

/**
 * Ctrl-C and kill during a deployment, with real signals
 */
class RealShellInterruptionTest extends RealShellTestCase
{
    private const OLD = '20260101000000';

    protected function setUp(): void
    {
        if (!function_exists('pcntl_signal') || !function_exists('posix_setsid')) {
            $this->markTestSkipped('Requires the pcntl and posix extensions');
        }

        parent::setUp();
        $this->release(self::OLD);
        $this->goLive(self::OLD);
    }

    /**
     * Starts hermod in its own process group, like a terminal does
     *
     * @param array<string, mixed> $options
     */
    private function start(array $options, string $input = '["deploy", "environment" => "test"]'): PhpProcess
    {
        $this->configure($options);
        $process = new PhpProcess(sprintf(
            '<?php namespace App;
            posix_setsid();
            require %s;
            class Loop extends \Hermod\Task\AbstractTask {
                public function getName(): string { return "loop"; }
                public function getDescription(): string { return "Loop"; }
                public function execute(): bool {
                    touch(%s);
                    for ($end = microtime(true) + 20; microtime(true) < $end;) { usleep(10000); }
                    return true;
                }
            }
            $input = new \Symfony\Component\Console\Input\ArrayInput(%s + ["--no-ansi" => true]);
            (new \Hermod\HermodApplication(%s))->run($input);',
            var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true),
            var_export($this->root . '/started', true),
            $input,
            var_export($this->root . '/hermod.yml', true)
        ));
        $process->setTimeout(30);
        $process->start();
        $this->waitFor($process, fn (): bool => file_exists($this->root . '/started'));

        return $process;
    }

    private function waitFor(PhpProcess $process, callable $condition): void
    {
        for ($end = microtime(true) + 15; !$condition(); usleep(20000)) {
            // It may be reached just before the end of the process
            if ((!$process->isRunning() && !$condition()) || microtime(true) > $end) {
                $this->fail('Not reached: ' . $process->getOutput() . $process->getErrorOutput());
            }
        }
    }

    /**
     * Ctrl-C: the terminal sends the signal to hermod and to the commands it runs
     */
    private function ctrlC(PhpProcess $process, string $expectedAnswer): void
    {
        $answers = substr_count($process->getOutput(), $expectedAnswer);
        posix_kill(-intval($process->getPid()), SIGINT);
        $this->waitFor(
            $process,
            fn (): bool => substr_count($process->getOutput(), $expectedAnswer) > $answers
        );
    }

    /**
     * @return array<mixed>
     */
    private function exec(string $cmd): array
    {
        return [['exec' => ['cmd' => sprintf("touch '%s/started' && %s", $this->root, $cmd), 'timeout' => 25]]];
    }

    /**
     * Shell code waiting for resume(): the signals are sent while the command runs, however slow the machine is
     */
    private function pause(): string
    {
        // Through sh: the shell of the host may be csh
        return sprintf("sh -c \"while [ ! -e '%s/resume' ]; do sleep 0.05; done\"", $this->root);
    }

    private function resume(): void
    {
        touch($this->root . '/resume');
    }

    private function assertRecovered(PhpProcess $process, int $exitCode = ExitCode::DEPLOY_FAILED): void
    {
        $process->wait();
        $display = $process->getOutput() . $process->getErrorOutput();
        $this->assertSame($exitCode, $process->getExitCode(), $display);
        $this->assertStringContainsString('Finished Hermod', $display);
        $this->assertSame('releases/' . self::OLD, readlink($this->host . '/current'), $display);
        $this->assertSame([self::OLD], $this->releases(), $display);
        $this->assertDirectoryDoesNotExist($this->host . '/.mage.lock');
    }

    public function testCtrlCLetsTheCommandFinishThenCleansUp(): void
    {
        $process = $this->start(['on-deploy' => [
            ...$this->exec(sprintf("%s; touch '%s/finished'", $this->pause(), $this->root)),
            ['exec' => ['cmd' => sprintf("touch '%s/next'", $this->root)]],
        ]]);
        $this->ctrlC($process, 'waiting for the current command');
        $this->resume();

        $this->assertRecovered($process);
        $this->assertFileExists($this->root . '/finished');
        $this->assertFileDoesNotExist($this->root . '/next');
    }

    public function testSecondCtrlCStopsTheCommand(): void
    {
        $start = microtime(true);
        $process = $this->start(['on-deploy' => $this->exec('exec sleep 20')]);
        $this->ctrlC($process, 'waiting for the current command');
        $this->ctrlC($process, 'Stopping the current command');

        $this->assertRecovered($process);
        $this->assertLessThan(10, microtime(true) - $start);
    }

    public function testCtrlCStopsACopyAtOnce(): void
    {
        $start = microtime(true);
        // Like the real one: Ctrl-C is not ignored, and it waits for an ssh that does ignore it
        $this->script('scp', sprintf("#!/bin/bash\nsleep 20 &\ntrap 'wait' INT\ntouch '%s/started'\nwait", $this->root));
        $process = $this->start([]);
        $this->ctrlC($process, 'Stopping the current command');

        $this->assertRecovered($process);
        $this->assertLessThan(10, microtime(true) - $start);
    }

    public function testTerminationStopsTheCommandAtOnce(): void
    {
        $start = microtime(true);
        $process = $this->start(['on-deploy' => $this->exec('exec sleep 20')]);
        $process->signal(SIGTERM);

        $this->assertRecovered($process);
        $this->assertLessThan(10, microtime(true) - $start);
    }

    public function testInterruptionAfterTheSwitchGoesBack(): void
    {
        $process = $this->start(['on-release' => [
            ...$this->exec($this->pause()),
            ['exec' => ['cmd' => 'true']],
        ]]);
        $this->assertNotSame('releases/' . self::OLD, readlink($this->host . '/current'));
        $this->ctrlC($process, 'waiting for the current command');
        $this->resume();

        $this->assertRecovered($process);
    }

    public function testCleanupIsNotInterrupted(): void
    {
        // A slow removal of the release, during which Ctrl-C is pressed again
        $this->script('rm', "#!/bin/sh\ncase \"$*\" in *-rf*releases*) touch '" . $this->root . "/cleaning'; " . $this->pause() . ";; esac\n"
            . 'PATH=${PATH#*:} exec rm "$@"');
        $process = $this->start(['on-deploy' => $this->exec('false')]);
        $this->waitFor($process, fn (): bool => file_exists($this->root . '/cleaning'));
        $this->ctrlC($process, 'Already cleaning up');
        $process->signal(SIGTERM);
        $this->resume();

        $this->assertRecovered($process);
    }

    public function testTaskWithoutCommandIsStoppedByTheSecondCtrlC(): void
    {
        $start = microtime(true);
        $process = $this->start(['on-deploy' => ['App\Loop']]);
        $this->ctrlC($process, 'waiting for the current command');
        posix_kill(-intval($process->getPid()), SIGINT);

        $this->assertRecovered($process);
        $this->assertLessThan(10, microtime(true) - $start);
    }

    public function testInterruptedRollbackGoesBack(): void
    {
        $this->release('20260102000000');
        $this->goLive('20260102000000');
        // The switch itself is slow
        $this->script('ln', "#!/bin/sh\ncase \"$*\" in *" . self::OLD . "*) touch '" . $this->root . "/started'; " . $this->pause() . ";; esac\n"
            . 'PATH=${PATH#*:} exec ln "$@"');
        $process = $this->start(
            ['hosts' => ['web1', 'web2']],
            '["releases:rollback", "environment" => "test", "release" => "' . self::OLD . '"]'
        );
        $this->ctrlC($process, 'waiting for the current command');
        $this->resume();
        $process->wait();

        $this->assertSame(ExitCode::INTERRUPTED, $process->getExitCode(), $process->getOutput());
        $this->assertSame('releases/20260102000000', readlink($this->host . '/current'));
        $this->assertSame([self::OLD, '20260102000000'], $this->releases());
        $this->assertDirectoryDoesNotExist($this->host . '/.mage.lock');
    }
}
