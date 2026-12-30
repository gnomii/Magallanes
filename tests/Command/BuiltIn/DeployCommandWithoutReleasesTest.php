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

namespace Hermod\Tests\Command\BuiltIn;

use Hermod\Command\BuiltIn\DeployCommand;
use Hermod\Command\AbstractCommand;
use Hermod\Tests\HermodApplicationMockup;
use Symfony\Component\Console\Tester\CommandTester;
use PHPUnit\Framework\TestCase;

class DeployCommandWithoutReleasesTest extends TestCase
{
    public function testDeploymentWithoutReleasesCommands()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-without-releases.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => 'git symbolic-ref --short -q HEAD || git rev-parse HEAD',
            2 => 'git checkout test',
            3 => 'git pull',
            4 => 'composer install --optimize-autoloader',
            5 => 'composer dump-autoload --optimize',
            6 => 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/var/cache/*\' --exclude=\'/var/log/*\' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:warmup --env=dev"',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console assets:install web --env=dev --symlink --relative"',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:pool:prune --env=dev"',
            10 => 'git checkout master',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithoutReleasesWithPortCommands()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-without-releases-with-port.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => 'git symbolic-ref --short -q HEAD || git rev-parse HEAD',
            2 => 'git checkout test',
            3 => 'git pull',
            4 => 'composer install --optimize-autoloader',
            5 => 'composer dump-autoload --optimize',
            6 => 'rsync -e "ssh -p 202 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/var/cache/*\' --exclude=\'/var/log/*\' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test',
            7 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:warmup --env=dev"',
            8 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console assets:install web --env=dev --symlink --relative"',
            9 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:pool:prune --env=dev"',
            10 => 'git checkout master',
            11 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithoutReleasesWithFromCommands()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-without-releases-with-from.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => 'git symbolic-ref --short -q HEAD || git rev-parse HEAD',
            2 => 'git checkout test',
            3 => 'git pull',
            4 => 'composer install --optimize-autoloader',
            5 => 'composer dump-autoload --optimize',
            6 => 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/dist/var/cache/*\' --exclude=\'/dist/var/log/*\' --exclude=/dist/web/app_dev.php ./dist tester@testhost:/var/www/test',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:warmup --env=dev"',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console assets:install web --env=dev --symlink --relative"',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:pool:prune --env=dev"',
            10 => 'git checkout master',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentFailMidway()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-without-releases.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $application->getRuntime()->forceFail('rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/var/cache/*\' --exclude=\'/var/log/*\' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test');

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => 'git symbolic-ref --short -q HEAD || git rev-parse HEAD',
            2 => 'git checkout test',
            3 => 'git pull',
            4 => 'composer install --optimize-autoloader',
            5 => 'composer dump-autoload --optimize',
            6 => 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/var/cache/*\' --exclude=\'/var/log/*\' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test',
            7 => 'git checkout master',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertStringContainsString('Stage "On Deploy" did not finished successfully, halting command.', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }
}
