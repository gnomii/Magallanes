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

namespace Hermod\Tests\Command\BuiltIn\Releases;

use Hermod\ExitCode;
use Hermod\Tests\HermodApplicationMockup;
use Hermod\Tests\Runtime\RuntimeMockup;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class RollbackPreviousTest extends TestCase
{
    private const SSH = 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@';

    private static function switchTo(string $host, string $release): string
    {
        return self::SSH . $host . ' "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; }'
            . ' && ln -sfn releases/' . $release . ' current.tmp'
            . ' && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ]\'"';
    }

    /**
     * @return array{0: CommandTester, 1: string[]}
     */
    private function rollback(string $resource, ?callable $setup = null): array
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../../Resources/' . $resource);
        /** @var RuntimeMockup $runtime */
        $runtime = $application->getRuntime();
        if ($setup !== null) {
            $setup($runtime);
        }
        $tester = new CommandTester($application->find('releases:rollback'));
        $tester->execute(['command' => 'releases:rollback', 'environment' => 'test']);

        return [$tester, $runtime->getRanCommands()];
    }

    private static function releases(string $host, string $output): callable
    {
        return function (RuntimeMockup $runtime) use ($host, $output) {
            $runtime->forceOutput(self::SSH . $host . ' "ls -1 /var/www/test/releases"', $output);
        };
    }

    private static function current(string $host, string $release): callable
    {
        return function (RuntimeMockup $runtime) use ($host, $release) {
            $runtime->forceOutput(
                self::SSH . $host . ' "readlink -f /var/www/test/current"',
                '/var/www/test/releases/' . $release . "\n"
            );
        };
    }

    public function testWithoutReleaseIdGoesBackToThePreviousRelease(): void
    {
        [$tester, $commands] = $this->rollback('testhost.yml');

        $this->assertContains(self::switchTo('testhost', '20170101015116'), $commands);
        $this->assertStringContainsString('Rollback to Release Id: 20170101015116', $tester->getDisplay());
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testEntriesThatAreNotReleasesAreIgnored(): void
    {
        [, $commands] = $this->rollback('testhost.yml', function (RuntimeMockup $runtime) {
            self::releases('testhost', "20170101015115\nshared\n20170101015117\n")($runtime);
        });

        $this->assertContains(self::switchTo('testhost', '20170101015115'), $commands);
    }

    public function testHostsMustAgreeOnThePreviousRelease(): void
    {
        [$tester, $commands] = $this->rollback('testhost-two-hosts.yml', function (RuntimeMockup $runtime) {
            self::releases('web1', "20170101015110\n20170101015111\n20170101015112\n")($runtime);
            self::releases('web2', "20170101015110\n20170101015111\n20170101015112\n")($runtime);
            self::current('web1', '20170101015112')($runtime);
            self::current('web2', '20170101015111')($runtime);
        });

        $this->assertStringContainsString(
            'The previous release is not the same on all hosts (web1: 20170101015111, web2: 20170101015110)',
            $tester->getDisplay()
        );
        foreach ($commands as $command) {
            $this->assertStringNotContainsString('ln -sfn', $command);
        }
        $this->assertNotSame(0, $tester->getStatusCode());
    }

    public function testNoPreviousRelease(): void
    {
        [$tester] = $this->rollback('testhost.yml', function (RuntimeMockup $runtime) {
            self::releases('testhost', "20170101015117\n")($runtime);
        });

        $this->assertStringContainsString('No release before the current one on host "testhost"', $tester->getDisplay());
        $this->assertNotSame(0, $tester->getStatusCode());
    }

    public function testCurrentReleaseMustBeReadable(): void
    {
        [$tester] = $this->rollback('testhost.yml', function (RuntimeMockup $runtime) {
            $runtime->forceFail(self::SSH . 'testhost "readlink -f /var/www/test/current"');
        });

        $this->assertStringContainsString('Unable to read the current release on host "testhost"', $tester->getDisplay());
        $this->assertSame(ExitCode::CURRENT_RELEASE_UNREADABLE, $tester->getStatusCode());
        $this->assertNotSame(0, $tester->getStatusCode());
    }
}
