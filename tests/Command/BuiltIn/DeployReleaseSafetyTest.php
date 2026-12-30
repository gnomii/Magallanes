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

/**
 * Atomic symlink switch, multi-host consistency and removal of incomplete releases
 */
class DeployReleaseSafetyTest extends TestCase
{
    private const SSH = 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@';
    private const RELEASE = '1234567890';
    private const PREVIOUS = 'releases/20170101015117';

    private static function ssh(string $host, string $cmd): string
    {
        return self::SSH . $host . ' "' . $cmd . '"';
    }

    private static function switchTo(string $host, string $target, string $symlink = 'current'): string
    {
        return self::ssh($host, sprintf(
            'sh -c \'cd /var/www/test && %4$s{ [ -L %2$s ] || [ ! -d %2$s ]; } && ln -sfn %1$s %2$s.tmp && { e=\$(mv -fT %2$s.tmp %2$s 2>&1) || mv -fh %2$s.tmp %2$s || { echo \"\$e\" >&2; false; }; } && [ ! -L %2$s.tmp ]%3$s\'',
            $target,
            $symlink,
            $target === 'releases/' . self::RELEASE ? ' && rm -f ' . $target . '.incomplete' : '',
            $target === self::PREVIOUS ? '[ -e ' . $target . ' ] && ' : ''
        ));
    }

    private static function readlink(string $host): string
    {
        return self::ssh($host, 'sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'');
    }

    private static function removeRelease(string $host, string $release = self::RELEASE): string
    {
        return self::ssh($host, sprintf(
            'sh -c \'[ ! /var/www/test/current -ef %1$s ] && { touch %1$s.incomplete; rm -rf %1$s %1$s.info; }\'',
            '/var/www/test/releases/' . $release
        ));
    }

    /**
     * @param array<string, string> $input
     * @return array{0: CommandTester, 1: string[]}
     */
    private function hermod(string $resource, ?callable $setup = null, string $command = 'deploy', array $input = []): array
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/' . $resource);
        /** @var RuntimeMockup $runtime */
        $runtime = $application->getRuntime();
        if ($setup !== null) {
            $setup($runtime);
        }

        $tester = new CommandTester($application->find($command));
        $tester->execute(array_merge(['command' => $command, 'environment' => 'test'], $input));

        return [$tester, $runtime->getRanCommands()];
    }

    /**
     * Position of a command, fails when it did not run
     *
     * @param string[] $commands
     */
    private function positionOf(string $command, array $commands): int
    {
        $position = array_search($command, $commands, true);
        $this->assertIsInt($position, sprintf('Command not run: %s', $command));

        return $position;
    }

    public function testSymlinkIsSwitchedAtomically(): void
    {
        [$tester, $commands] = $this->hermod('testhost.yml');

        $this->assertContains(self::switchTo('testhost', 'releases/' . self::RELEASE), $commands);
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testCustomSymlinkIsSwitchedAtomically(): void
    {
        [, $commands] = $this->hermod('testhost-custom-symlink.yml');

        $this->assertContains(self::switchTo('testhost', 'releases/' . self::RELEASE, 'prod'), $commands);
    }

    public function testAtomicSwitchCanBeDisabled(): void
    {
        [, $commands] = $this->hermod('testhost-symlink-not-atomic.yml');

        $this->assertContains(
            self::ssh('testhost', 'sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -snf releases/' . self::RELEASE
                . ' current && rm -f releases/' . self::RELEASE . '.incomplete\''),
            $commands
        );
    }

    public function testPreviousReleaseIsReadBeforeTheSwitch(): void
    {
        [, $commands] = $this->hermod('testhost.yml');

        $this->assertLessThan(
            $this->positionOf(self::switchTo('testhost', 'releases/' . self::RELEASE), $commands),
            $this->positionOf(self::readlink('testhost'), $commands)
        );
    }

    public function testFailedSwitchPutsEveryHostBackOnItsPreviousRelease(): void
    {
        [$tester, $commands] = $this->hermod('testhost-two-hosts.yml', function (RuntimeMockup $runtime) {
            $runtime->forceOutput(self::readlink('web1'), 'hermod-current:' . self::PREVIOUS . "\n");
            $runtime->forceOutput(self::readlink('web2'), 'hermod-current:' . self::PREVIOUS . "\n");
            $runtime->forceFail(self::switchTo('web2', 'releases/' . self::RELEASE));
        });

        $failure = $this->positionOf(self::switchTo('web2', 'releases/' . self::RELEASE), $commands);
        $this->assertGreaterThan($failure, $this->positionOf(self::switchTo('web1', self::PREVIOUS), $commands));
        $this->assertGreaterThan($failure, $this->positionOf(self::switchTo('web2', self::PREVIOUS), $commands));
        $this->assertContains(self::removeRelease('web1'), $commands);
        $this->assertContains(self::removeRelease('web2'), $commands);
        $this->assertStringContainsString('web1: back to ' . self::PREVIOUS, $tester->getDisplay());
        $this->assertNotSame(0, $tester->getStatusCode());
    }

    public function testFirstDeploymentHasNoPreviousReleaseToGoBackTo(): void
    {
        [, $commands] = $this->hermod('testhost.yml', function (RuntimeMockup $runtime) {
            $runtime->forceFail(self::switchTo('testhost', 'releases/' . self::RELEASE));
        });

        $switches = array_filter($commands, fn (string $command) => str_contains($command, 'mv -fT'));
        $this->assertCount(1, $switches);
        $this->assertContains(self::removeRelease('testhost'), $commands);
    }

    public function testFailureWhileDeployingRemovesTheIncompleteRelease(): void
    {
        [$tester, $commands] = $this->hermod('testhost.yml', function (RuntimeMockup $runtime) {
            $runtime->forceFail(self::ssh('testhost', 'cd /var/www/test/releases/' . self::RELEASE . ' && tar xfzop hermodXYZ'));
        });

        $this->assertContains(self::removeRelease('testhost'), $commands);
        $this->assertNotContains(self::readlink('testhost'), $commands);
        $this->assertNotSame(0, $tester->getStatusCode());
    }

    public function testFailureAfterTheSwitchKeepsTheRelease(): void
    {
        [$tester, $commands] = $this->hermod('testhost.yml', function (RuntimeMockup $runtime) {
            $runtime->forceFail(self::ssh('testhost', 'ls -1 /var/www/test/releases'));
        });

        $this->assertNotContains(self::removeRelease('testhost'), $commands);
        $this->assertNotSame(0, $tester->getStatusCode());
    }

    public function testFailedRollbackNeverRemovesTheRelease(): void
    {
        [$tester, $commands] = $this->hermod(
            'testhost.yml',
            function (RuntimeMockup $runtime) {
                $runtime->forceOutput(self::readlink('testhost'), 'hermod-current:' . self::PREVIOUS . "\n");
                $runtime->forceFail(self::switchTo('testhost', 'releases/20170101015115'));
            },
            'releases:rollback',
            ['release' => '20170101015115']
        );

        $this->assertContains(self::switchTo('testhost', self::PREVIOUS), $commands);
        $this->assertNotContains(self::removeRelease('testhost', '20170101015115'), $commands);
        $this->assertNotSame(0, $tester->getStatusCode());
    }
}
