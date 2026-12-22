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

use Mage\Command\BuiltIn\DeployCommand;
use Mage\Command\AbstractCommand;
use Mage\Tests\MageApplicationMockup;
use Mage\Tests\MageApplicationWindowsMockup;
use Symfony\Component\Console\Tester\CommandTester;
use PHPUnit\Framework\TestCase;

class DeployCommandWithReleasesTest extends TestCase
{
    public function testDeploymentWithReleasesCommands()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! -L /var/www/test/current ] || readlink /var/www/test/current"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 current.tmp && mv -fT current.tmp current && rm -f releases/1234567890.incomplete"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015111"',
            19 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015112"',
            20 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015113"',
            21 => 'rm /tmp/mageXYZ',
            22 => 'git checkout master',
            23 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithReleasesCommandsWithTag()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test', '--tag' => 'v1.0.0']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => 'git symbolic-ref --short -q HEAD || git rev-parse HEAD',
            2 => 'git checkout v1.0.0',
            3 => 'composer install --optimize-autoloader',
            4 => 'composer dump-autoload --optimize',
            5 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            6 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            7 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! -L /var/www/test/current ] || readlink /var/www/test/current"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 current.tmp && mv -fT current.tmp current && rm -f releases/1234567890.incomplete"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015111"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015112"',
            19 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015113"',
            20 => 'rm /tmp/mageXYZ',
            21 => 'git checkout master',
            22 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithReleasesCommandsCustomSymlink()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost-custom-symlink.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! -L /var/www/test/prod ] || readlink /var/www/test/prod"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 prod.tmp && mv -fT prod.tmp prod && rm -f releases/1234567890.incomplete"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015111"',
            19 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015112"',
            20 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015113"',
            21 => 'rm /tmp/mageXYZ',
            22 => 'git checkout master',
            23 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithReleasesWithPortCommands()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost-with-port.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 202 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            11 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=prod"',
            12 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=prod --symlink --relative"',
            13 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=prod"',
            14 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! -L /var/www/test/current ] || readlink /var/www/test/current"',
            15 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 current.tmp && mv -fT current.tmp current && rm -f releases/1234567890.incomplete"',
            16 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"',
            18 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015111"',
            19 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015112"',
            20 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015113"',
            21 => 'rm /tmp/mageXYZ',
            22 => 'git checkout master',
            23 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithReleasesWithFromCommands()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost-with-from.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./dist',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! -L /var/www/test/current ] || readlink /var/www/test/current"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 current.tmp && mv -fT current.tmp current && rm -f releases/1234567890.incomplete"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015111"',
            19 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015112"',
            20 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015113"',
            21 => 'rm /tmp/mageXYZ',
            22 => 'git checkout master',
            23 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithReleasesWithFromCommandsOnWindows()
    {
        $application = new MageApplicationWindowsMockup(__DIR__ . '/../../Resources/testhost-with-from.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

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
            6 => 'tar --force-local -c -z -p -f /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./dist',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ "^!" -L /var/www/test/current ] || readlink /var/www/test/current"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 current.tmp && mv -fT current.tmp current && rm -f releases/1234567890.incomplete"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015111"',
            19 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015112"',
            20 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015113"',
            21 => 'rm /tmp/mageXYZ',
            22 => 'git checkout master',
            23 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithReleasesWithFromCommandsWithDirectoryCopy()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost-with-from-copy-directory.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php -C ./dist ./',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! -L /var/www/test/current ] || readlink /var/www/test/current"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 current.tmp && mv -fT current.tmp current && rm -f releases/1234567890.incomplete"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015111"',
            19 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015112"',
            20 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015113"',
            21 => 'rm /tmp/mageXYZ',
            22 => 'git checkout master',
            23 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithReleasesWithTimeout()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost-with-release-timeout.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! -L /var/www/test/current ] || readlink /var/www/test/current"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 current.tmp && mv -fT current.tmp current && rm -f releases/1234567890.incomplete"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015111"',
            19 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015112"',
            20 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015113"',
            21 => 'rm /tmp/mageXYZ',
            22 => 'git checkout master',
            23 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithReleasesWithSCPFlags()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost-with-release-scp-flags.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -p -l 1000 /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! -L /var/www/test/current ] || readlink /var/www/test/current"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 current.tmp && mv -fT current.tmp current && rm -f releases/1234567890.incomplete"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015111"',
            19 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015112"',
            20 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015113"',
            21 => 'rm /tmp/mageXYZ',
            22 => 'git checkout master',
            23 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithoutReleasesTarPrepare()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost-force-tar1.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $this->assertStringContainsString('This task is only available with releases enabled', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithoutReleasesTarCopy()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost-force-tar2.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $this->assertStringContainsString('This task is only available with releases enabled', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithoutReleasesTarCleanup()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost-force-tar3.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $this->assertStringContainsString('This task is only available with releases enabled', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentFailCopyCommands()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost-fail-copy-tar.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $this->assertStringContainsString('Copying files with Tar ... FAIL', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithoutReleasesForceRelease()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost-force-release.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $this->assertStringContainsString('This task is only available with releases enabled', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentFailToExtract()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $application->getRuntime()->forceFail('ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! /var/www/test/current -ef /var/www/test/releases/1234567890 ] && rm -rf /var/www/test/releases/1234567890 /var/www/test/releases/1234567890.incomplete"',
            11 => 'rm -f /tmp/mageXYZ',
            12 => 'git checkout master',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertStringContainsString('Running [Deploy] Copying files with Tar ... FAIL', $tester->getDisplay());
        $this->assertStringContainsString('Stage "On Deploy" did not finished successfully, halting command.', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentFailToCopy()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $application->getRuntime()->forceFail('scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! /var/www/test/current -ef /var/www/test/releases/1234567890 ] && rm -rf /var/www/test/releases/1234567890 /var/www/test/releases/1234567890.incomplete"',
            10 => 'rm -f /tmp/mageXYZ',
            11 => 'git checkout master',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertStringContainsString('Running [Deploy] Copying files with Tar ... FAIL', $tester->getDisplay());
        $this->assertStringContainsString('Stage "On Deploy" did not finished successfully, halting command.', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentFailCleanup()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $application->getRuntime()->forceFail('rm /tmp/mageXYZ');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! -L /var/www/test/current ] || readlink /var/www/test/current"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 current.tmp && mv -fT current.tmp current && rm -f releases/1234567890.incomplete"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015111"',
            19 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015112"',
            20 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015113"',
            21 => 'rm /tmp/mageXYZ',
            22 => 'rm -f /tmp/mageXYZ',
            23 => 'git checkout master',
            24 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertStringContainsString('Running [Deploy] Cleanup Tar file ... FAIL', $tester->getDisplay());
        $this->assertStringContainsString('Stage "Post Deploy" did not finished successfully, halting command.', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentFailCleanupReleases()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $application->getRuntime()->forceFail('ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! -L /var/www/test/current ] || readlink /var/www/test/current"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 current.tmp && mv -fT current.tmp current && rm -f releases/1234567890.incomplete"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/releases/20170101015110"',
            18 => 'rm -f /tmp/mageXYZ',
            19 => 'git checkout master',
            20 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertStringContainsString('Running [Release] Cleaning up old Releases ... FAIL', $tester->getDisplay());
        $this->assertStringContainsString('Stage "Post Release" did not finished successfully, halting command.', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentFailMidway()
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $application->getRuntime()->forceFail('ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"');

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
            6 => 'tar cfzp /tmp/mageXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/mageXYZ tester@testhost:/var/www/test/releases/1234567890/mageXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop mageXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/mageXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "[ ! -L /var/www/test/current ] || readlink /var/www/test/current"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && ln -sfn releases/1234567890 current.tmp && mv -fT current.tmp current && rm -f releases/1234567890.incomplete"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'rm -f /tmp/mageXYZ',
            18 => 'git checkout master',
            19 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertStringContainsString('Running [Release] Cleaning up old Releases ... FAIL', $tester->getDisplay());
        $this->assertStringContainsString('Stage "Post Release" did not finished successfully, halting command.', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }
}
