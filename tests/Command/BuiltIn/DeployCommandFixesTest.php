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

use Hermod\Runtime\Exception\RuntimeException;
use Hermod\Runtime\Runtime;
use Hermod\Tests\HermodApplicationMockup;
use Hermod\Tests\Runtime\RuntimeMockup;
use Hermod\HermodApplication;
use Symfony\Component\Console\Tester\CommandTester;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Regression tests for the fixes made in version 6
 */
class DeployCommandFixesTest extends TestCase
{
    private const SSH = 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new';
    private const GIT_CURRENT = 'git symbolic-ref --short -q HEAD || git rev-parse HEAD';

    private function resource(string $file): string
    {
        return __DIR__ . '/../../Resources/' . $file;
    }

    /**
     * @param array<string, string> $input
     * @return array{0: CommandTester, 1: RuntimeMockup}
     */
    private function hermod(string $resource, string $commandName, array $input, ?callable $setup = null): array
    {
        $application = new HermodApplicationMockup($this->resource($resource));
        /** @var RuntimeMockup $runtime */
        $runtime = $application->getRuntime();
        if ($setup !== null) {
            $setup($runtime);
        }

        $command = $application->find($commandName);
        $tester = new CommandTester($command);
        $tester->execute(array_merge(['command' => $command->getName()], $input));

        return [$tester, $runtime];
    }

    public function testRemoteCommandIsEscapedForTheLocalShell(): void
    {
        $runtime = new RuntimeMockup();
        $runtime->setConfiguration(['environments' => ['test' => ['user' => 'tester', 'host_path' => '/var/www/test']]]);
        $runtime->setEnvironment('test');
        $runtime->setWorkingHost('testhost');
        $runtime->setStage(Runtime::ON_DEPLOY);

        $runtime->runCommand('echo $(hostname) `id` "q" \\n');

        $this->assertEquals(
            [self::SSH . ' tester@testhost "cd /var/www/test && echo \$(hostname) \`id\` \"q\" \\\\n"'],
            $runtime->getRanCommands()
        );
    }

    public function testDefaultSshFlagsCheckHostKeys(): void
    {
        $runtime = new Runtime();
        $flags = $runtime->getSSHConfig()['flags'];

        $this->assertStringNotContainsString('StrictHostKeyChecking=no', $flags);
        $this->assertStringNotContainsString('UserKnownHostsFile=/dev/null', $flags);
    }

    public function testHostPathIsRequired(): void
    {
        $runtime = new Runtime();
        $runtime->setConfiguration(['environments' => ['test' => ['hosts' => ['testhost']]]]);
        $runtime->setEnvironment('test');

        $this->expectException(RuntimeException::class);
        $runtime->getHostPath();
    }

    public function testDeployWithoutHostPathRunsNothing(): void
    {
        $application = new HermodApplicationMockup($this->resource('testhost-no-host-path.yml'));
        /** @var RuntimeMockup $runtime */
        $runtime = $application->getRuntime();
        $tester = new CommandTester($application->find('deploy'));

        try {
            $tester->execute(['command' => 'deploy', 'environment' => 'test']);
            $this->fail('The configuration was not rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('"environments.test.host_path" is required', $exception->getMessage());
        }

        $this->assertEquals([], $runtime->getRanCommands());
    }

    public function testRollbackFailureReturnsNonZeroExitCode(): void
    {
        [$tester] = $this->hermod(
            'testhost-rollback-invalid-task.yml',
            'releases:rollback',
            ['environment' => 'test', 'release' => '20170101015115']
        );

        $this->assertStringContainsString('Invalid task name "invalid/task"', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testFailedDeploymentRestoresBranchAndRemovesTarball(): void
    {
        [$tester, $runtime] = $this->hermod(
            'testhost.yml',
            'deploy',
            ['environment' => 'test'],
            function (RuntimeMockup $runtime) {
                $runtime->forceFail(self::SSH . ' tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"');
            }
        );

        $ranCommands = $runtime->getRanCommands();
        $this->assertEquals([
            self::SSH . ' tester@testhost "sh -c \'[ ! /var/www/test/current -ef /var/www/test/releases/1234567890 ] && { touch /var/www/test/releases/1234567890.incomplete; rm -rf /var/www/test/releases/1234567890 /var/www/test/releases/1234567890.info; }\'"',
            'rm -f /tmp/hermodXYZ',
            'git checkout master',
            self::SSH . ' tester@testhost "rm -rf /var/www/test/.mage.lock"',
        ], array_slice($ranCommands, -4));
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testReleasesTrueDoesNotDeleteAnything(): void
    {
        [$tester, $runtime] = $this->hermod('testhost-releases-true.yml', 'deploy', ['environment' => 'test']);

        foreach ($runtime->getRanCommands() as $command) {
            $this->assertStringNotContainsString('rm -rf /var/www/test/releases', $command);
        }
        $this->assertStringContainsString('[Release] Cleaning up old Releases ... SKIPPED', $tester->getDisplay());
        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testCleanupIgnoresEntriesThatAreNotReleases(): void
    {
        [$tester, $runtime] = $this->hermod('testhost-polluted-releases.yml', 'deploy', ['environment' => 'test']);

        $deletions = array_values(array_filter(
            $runtime->getRanCommands(),
            fn (string $command) => str_contains($command, 'rm -rf /var/www/test/releases')
        ));

        $this->assertEquals(
            [self::SSH . ' tester@pollutedhost "touch /var/www/test/releases/20170101015110.incomplete; rm -rf /var/www/test/releases/20170101015110 && rm -f /var/www/test/releases/20170101015110.incomplete"'],
            $deletions
        );
        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testConfiguredTagWinsOverConfiguredBranch(): void
    {
        [$tester, $runtime] = $this->hermod('git-branch-and-tag.yml', 'deploy', ['environment' => 'test']);

        $this->assertContains('git checkout v1.0.0', $runtime->getRanCommands());
        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDetachedHeadIsRestored(): void
    {
        [$tester, $runtime] = $this->hermod(
            'testhost.yml',
            'deploy',
            ['environment' => 'test'],
            function (RuntimeMockup $runtime) {
                $runtime->forceOutput(self::GIT_CURRENT, "a1b2c3d4e5\n");
            }
        );

        $ranCommands = $runtime->getRanCommands();
        $this->assertEquals('git checkout a1b2c3d4e5', $ranCommands[count($ranCommands) - 2]);
        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testListSkipsEntriesThatAreNotReleases(): void
    {
        [$tester] = $this->hermod('testhost-polluted-releases.yml', 'releases:list', ['environment' => 'test']);

        $this->assertStringContainsString('Release ID: 20170101015114', $tester->getDisplay());
        $this->assertStringNotContainsString('Release ID: shared', $tester->getDisplay());
        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testEmptyConfigurationFileIsRejected(): void
    {
        $application = new HermodApplication($this->resource('empty.yml'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('does not have a valid Hermod configuration');
        $application->configure();
    }

    public function testBranchOptionWinsOverConfiguredTag(): void
    {
        [$tester, $runtime] = $this->hermod(
            'git-branch-and-tag.yml',
            'deploy',
            ['environment' => 'test', '--branch' => 'hotfix']
        );

        $this->assertContains('git checkout hotfix', $runtime->getRanCommands());
        $this->assertNotContains('git checkout v1.0.0', $runtime->getRanCommands());
        $this->assertEquals(0, $tester->getStatusCode());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function emptyReferences(): array
    {
        return ['tag' => ['--tag', ''], 'branch' => ['--branch', ''], 'spaces' => ['--tag', ' ']];
    }

    #[DataProvider('emptyReferences')]
    public function testEmptyReferenceIsRefused(string $option, string $value): void
    {
        [$tester, $runtime] = $this->hermod('testhost.yml', 'deploy', ['environment' => 'test', $option => $value]);

        $this->assertSame([], $runtime->getRanCommands());
        $this->assertStringContainsString(sprintf('The option "%s" is empty', $option), $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function strategies(): array
    {
        return ['rsync' => [false], 'releases' => [true]];
    }

    #[DataProvider('strategies')]
    public function testChangeBranchWithOptionsIsNotAddedTwice(bool $releases): void
    {
        $runtime = new RuntimeMockup();
        $task = ['git/change-branch' => ['path' => '/usr/bin/git']];
        $runtime->setConfiguration(['environments' => ['test' => [
            'branch' => 'main',
            'releases' => $releases,
            'pre-deploy' => [$task],
            'post-deploy' => [$task],
        ]]]);
        $runtime->setEnvironment('test');
        $strategy = $runtime->guessStrategy();

        $runtime->setStage(Runtime::PRE_DEPLOY);
        $this->assertSame($releases ? [$task, 'deploy/tar/prepare'] : [$task], $strategy->getPreDeployTasks());
        $runtime->setStage(Runtime::POST_DEPLOY);
        $this->assertSame($releases ? ['deploy/tar/cleanup', $task] : [$task], $strategy->getPostDeployTasks());
    }

    public function testListTellsIncompleteReleases(): void
    {
        [$tester] = $this->hermod(
            'testhost.yml',
            'releases:list',
            ['environment' => 'test'],
            function (RuntimeMockup $runtime) {
                $runtime->forceOutput(
                    self::SSH . ' tester@testhost "ls -1 /var/www/test/releases"',
                    "20170101015116\n20170101015116.incomplete\n20170101015117\n"
                );
            }
        );

        $this->assertMatchesRegularExpression('/20170101015116 .*\[incomplete\]/', $tester->getDisplay());
        $this->assertMatchesRegularExpression('/20170101015117 .*\[current\]/', $tester->getDisplay());
    }
}
