<?php

/*
 * This file is part of the Magallanes package.
 *
 * (c) Andrés Montañez <andres@andresmontanez.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Mage\Tests\Command\BuiltIn;

use Mage\Deploy\Preflight;
use Mage\ExitCode;
use Mage\Runtime\CommandRunner\CommandProcess;
use Mage\Runtime\CommandRunner\CommandRunnerInterface;
use Mage\Runtime\Runtime;
use Mage\Tests\MageApplicationMockup;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class CheckCommandTest extends TestCase
{
    /**
     * @return array{CommandTester, string[]}
     */
    private function check(string $file, string $environment = 'test'): array
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/' . $file);
        $tester = new CommandTester($application->find('check'));
        $tester->execute(['command' => 'check', 'environment' => $environment]);

        return [$tester, $application->getRuntime()->getRanCommands()];
    }

    public function testUnknownEnvironment(): void
    {
        [$tester] = $this->check('testhost.yml', 'nope');

        $this->assertSame(ExitCode::UNKNOWN_ENVIRONMENT, $tester->getStatusCode());
    }

    public function testNoHosts(): void
    {
        [$tester] = $this->check('testhost-no-hosts.yml');

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertStringContainsString('No hosts defined', $tester->getDisplay());
    }

    public function testHostWithoutAnAnswerIsNotReady(): void
    {
        [$tester] = $this->check('testhost.yml');

        // The mock succeeds without printing anything
        $this->assertSame(ExitCode::CHECK_FAILED, $tester->getStatusCode());
        $this->assertStringContainsString('did not run the commands', $tester->getDisplay());
    }

    public function testHostThatNeverAnswers(): void
    {
        $process = CommandProcess::fromShellCommandline('true');
        $process->markInterrupted('The process "ssh" exceeded the timeout of 30 seconds.');
        $runner = $this->createStub(CommandRunnerInterface::class);
        $runner->method('run')->willReturn($process);
        $runtime = new Runtime();
        $runtime->setConfiguration(['environments' => ['test' => ['user' => 'tester', 'host_path' => '/var/www']]]);
        $runtime->setEnvironment('test')->setCommandRunner($runner);

        $this->assertSame(
            ['No answer over SSH after 30 seconds, try: ssh -p 22 tester@web1'],
            (new Preflight($runtime))->checkHost('web1')
        );
    }

    public function testToolsOfTheTasksAreLookedForWhereTheyRun(): void
    {
        [, $commands] = $this->check('testhost.yml');

        $this->assertContains('command -v git', $commands);
        $this->assertContains('command -v scp', $commands);
        $this->assertContains('command -v composer', $commands);
    }
}
