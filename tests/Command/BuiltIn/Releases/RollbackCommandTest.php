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

namespace Hermod\Tests\Command\BuiltIn\Releases;

use Hermod\Command\BuiltIn\Releases\RollbackCommand;
use Hermod\Command\AbstractCommand;
use Hermod\Tests\HermodApplicationMockup;
use Symfony\Component\Console\Tester\CommandTester;
use PHPUnit\Framework\TestCase;

class RollbackCommandTest extends TestCase
{
    public function testRollbackReleaseCommands()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../../Resources/testhost.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('releases:rollback');
        $this->assertTrue($command instanceof RollbackCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test', 'release' => '20170101015115']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            2 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'"',
            3 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/20170101015115 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ]\'"',
            4 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }
    }

    public function testRollbackReleaseWithInvalidEnvironment()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../../Resources/testhost.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('releases:rollback');
        $this->assertTrue($command instanceof RollbackCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'developers', 'release' => '20170101015115']);

        $this->assertNotEquals(0, $tester->getStatusCode());
        $this->assertStringContainsString('The environment "developers" does not exists.', $tester->getDisplay());
    }

    public function testRollbackReleaseWithoutReleases()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../../Resources/testhost-without-releases.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('releases:rollback');
        $this->assertTrue($command instanceof RollbackCommand);

        $tester = new CommandTester($command);

        $tester->execute(['command' => $command->getName(), 'environment' => 'test', 'release' => '20170101015115']);
        $this->assertNotEquals(0, $tester->getStatusCode());
        $this->assertStringContainsString('Releases are not enabled', $tester->getDisplay());
    }

    public function testRollbackReleaseNotAvailable()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../../Resources/testhost-not-have-release.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('releases:rollback');
        $this->assertTrue($command instanceof RollbackCommand);

        $tester = new CommandTester($command);

        $tester->execute(['command' => $command->getName(), 'environment' => 'test', 'release' => '20170101015115']);
        $this->assertNotEquals(0, $tester->getStatusCode());
        $this->assertStringContainsString('Release "20170101015115" is not available on all hosts', $tester->getDisplay());
    }
}
