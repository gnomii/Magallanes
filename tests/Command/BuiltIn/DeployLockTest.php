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

use Hermod\Tests\HermodApplicationMockup;
use Hermod\Tests\Runtime\RuntimeMockup;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class DeployLockTest extends TestCase
{
    private const SSH = 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@';

    private static function lock(string $host): string
    {
        return self::SSH . $host . ' "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock'
            . ' && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"';
    }

    private static function info(string $host): string
    {
        return self::SSH . $host . ' "cat /var/www/test/.mage.lock/info"';
    }

    private static function unlock(string $host): string
    {
        return self::SSH . $host . ' "rm -rf /var/www/test/.mage.lock"';
    }

    /**
     * @param array<string, string> $input
     * @return array{0: CommandTester, 1: string[]}
     */
    private function hermod(string $resource, string $command, array $input, ?callable $setup = null): array
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/' . $resource);
        /** @var RuntimeMockup $runtime */
        $runtime = $application->getRuntime();
        if ($setup !== null) {
            $setup($runtime);
        }

        $tester = new CommandTester($application->find($command));
        $tester->execute(array_merge(['command' => $command], $input));

        return [$tester, $runtime->getRanCommands()];
    }

    public function testDeployLocksEveryHostFirstAndUnlocksThemLast(): void
    {
        [$tester, $commands] = $this->hermod('testhost-two-hosts.yml', 'deploy', ['environment' => 'test']);

        $this->assertSame([self::lock('web1'), self::lock('web2')], array_slice($commands, 0, 2));
        $this->assertSame([self::unlock('web1'), self::unlock('web2')], array_slice($commands, -2));
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testLockedHostStopsTheDeploymentBeforeAnythingRuns(): void
    {
        [$tester, $commands] = $this->hermod(
            'testhost.yml',
            'deploy',
            ['environment' => 'test'],
            function (RuntimeMockup $runtime) {
                $runtime->forceFail(self::lock('testhost'));
                $runtime->forceOutput(self::info('testhost'), "alice 2026-12-22T10:00:00Z\n");
            }
        );

        $this->assertSame([self::lock('testhost'), self::info('testhost')], $commands);
        $this->assertStringContainsString('Host "testhost" is locked by alice 2026-12-22T10:00:00Z', $tester->getDisplay());
        $this->assertStringContainsString('hermod deploy:unlock test', $tester->getDisplay());
        $this->assertNotSame(0, $tester->getStatusCode());
    }

    public function testOnlyTheHostsLockedByThisDeploymentAreUnlocked(): void
    {
        [$tester, $commands] = $this->hermod(
            'testhost-two-hosts.yml',
            'deploy',
            ['environment' => 'test'],
            function (RuntimeMockup $runtime) {
                $runtime->forceFail(self::lock('web2'));
            }
        );

        $this->assertSame(
            [self::lock('web1'), self::lock('web2'), self::info('web2'), self::unlock('web1')],
            $commands
        );
        $this->assertNotSame(0, $tester->getStatusCode());
    }

    public function testLocksAreReleasedWhenTheDeploymentFails(): void
    {
        [$tester, $commands] = $this->hermod(
            'testhost.yml',
            'deploy',
            ['environment' => 'test'],
            function (RuntimeMockup $runtime) {
                $runtime->forceFail('composer install --optimize-autoloader');
            }
        );

        $this->assertSame(self::unlock('testhost'), end($commands));
        $this->assertNotSame(0, $tester->getStatusCode());
    }

    public function testLockCanBeDisabled(): void
    {
        [$tester, $commands] = $this->hermod('testhost-no-lock.yml', 'deploy', ['environment' => 'test']);

        foreach ($commands as $command) {
            $this->assertStringNotContainsString('.mage.lock', $command);
        }
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testRollbackLocksToo(): void
    {
        [$tester, $commands] = $this->hermod(
            'testhost.yml',
            'releases:rollback',
            ['environment' => 'test', 'release' => '20170101015115']
        );

        $this->assertContains(self::lock('testhost'), $commands);
        $this->assertSame(self::unlock('testhost'), end($commands));
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testUnlockCommandRemovesTheLockOnEveryHost(): void
    {
        [$tester, $commands] = $this->hermod('testhost-two-hosts.yml', 'deploy:unlock', ['environment' => 'test']);

        $this->assertSame([self::unlock('web1'), self::unlock('web2')], $commands);
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testHolderIsShownWithoutItsRunToken(): void
    {
        [$tester] = $this->hermod('testhost.yml', 'deploy', ['environment' => 'test'], function (RuntimeMockup $runtime) {
            $runtime->forceFail(self::lock('testhost'));
            $runtime->forceOutput(self::info('testhost'), "alice 2026-12-22T10:00:00Z run-0123456789abcdef\n");
        });

        $this->assertStringContainsString('locked by alice 2026-12-22T10:00:00Z. If', $tester->getDisplay());
    }

    public function testLockThatCannotBeTakenExplainsHowToGoOn(): void
    {
        [$tester] = $this->hermod('testhost.yml', 'deploy', ['environment' => 'test'], function (RuntimeMockup $runtime) {
            $runtime->forceFail(self::lock('testhost'));
        });

        $this->assertStringContainsString('Unable to lock host "testhost"', $tester->getDisplay());
        $this->assertStringContainsString('"lock: false"', $tester->getDisplay());
        $this->assertStringContainsString('hermod deploy:unlock test', $tester->getDisplay());
    }

    public function testLockLeftByALostAnswerIsReleased(): void
    {
        [$tester, $commands] = $this->hermod(
            'testhost.yml',
            'deploy',
            ['environment' => 'test'],
            function (RuntimeMockup $runtime) {
                $runtime->forceFail(self::lock('testhost'));
                $runtime->forceOutput(self::info('testhost'), $runtime->getLockSignature() . "\n");
            }
        );

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertSame(self::unlock('testhost'), end($commands));
    }
}
