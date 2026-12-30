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
use Hermod\Tests\HermodApplicationWindowsMockup;
use Symfony\Component\Console\Tester\CommandTester;
use PHPUnit\Framework\TestCase;

class DeployCommandWithReleasesTest extends TestCase
{
    public function testDeploymentWithReleasesCommands()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ] && rm -f releases/1234567890.incomplete\'"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"',
            19 => 'rm /tmp/hermodXYZ',
            20 => 'git checkout master',
            21 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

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
            5 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            6 => 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            8 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ] && rm -f releases/1234567890.incomplete\'"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"',
            18 => 'rm /tmp/hermodXYZ',
            19 => 'git checkout master',
            20 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-custom-symlink.yml');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/prod ]; then echo \"hermod-current:\$(readlink /var/www/test/prod)\"; else echo hermod-current:; fi\'"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L prod ] || [ ! -d prod ]; } && ln -sfn releases/1234567890 prod.tmp && { e=\$(mv -fT prod.tmp prod 2>&1) || mv -fh prod.tmp prod || { echo \"\$e\" >&2; false; }; } && [ ! -L prod.tmp ] && rm -f releases/1234567890.incomplete\'"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"',
            19 => 'rm /tmp/hermodXYZ',
            20 => 'git checkout master',
            21 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-with-port.yml');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 202 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            12 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=prod"',
            13 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=prod --symlink --relative"',
            14 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=prod"',
            15 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'"',
            16 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ] && rm -f releases/1234567890.incomplete\'"',
            17 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            18 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"',
            19 => 'rm /tmp/hermodXYZ',
            20 => 'git checkout master',
            21 => 'ssh -p 202 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-with-from.yml');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./dist',
            7 => 'git -C ./dist describe --always --dirty --exclude=* && git -C ./dist rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ] && rm -f releases/1234567890.incomplete\'"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"',
            19 => 'rm /tmp/hermodXYZ',
            20 => 'git checkout master',
            21 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationWindowsMockup(__DIR__ . '/../../Resources/testhost-with-from.yml');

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
            6 => 'tar --force-local -c -z -p -f /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./dist',
            7 => 'git -C ./dist describe --always --dirty --exclude=* && git -C ./dist rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo ""hermod-current:$(readlink /var/www/test/current)""; else echo hermod-current:; fi\'"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ "^!" -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo ""$e"" >&2; false; }; } && [ "^!" -L current.tmp ] && rm -f releases/1234567890.incomplete\'"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"',
            19 => 'rm /tmp/hermodXYZ',
            20 => 'git checkout master',
            21 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-with-from-copy-directory.yml');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php -C ./dist ./',
            7 => 'git -C ./dist describe --always --dirty --exclude=* && git -C ./dist rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ] && rm -f releases/1234567890.incomplete\'"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"',
            19 => 'rm /tmp/hermodXYZ',
            20 => 'git checkout master',
            21 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-with-release-timeout.yml');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ] && rm -f releases/1234567890.incomplete\'"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"',
            19 => 'rm /tmp/hermodXYZ',
            20 => 'git checkout master',
            21 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-with-release-scp-flags.yml');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -p -l 1000 /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ] && rm -f releases/1234567890.incomplete\'"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"',
            19 => 'rm /tmp/hermodXYZ',
            20 => 'git checkout master',
            21 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-force-tar1.yml');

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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-force-tar2.yml');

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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-force-tar3.yml');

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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-fail-copy-tar.yml');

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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-force-release.yml');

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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $application->getRuntime()->forceFail('ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'[ ! /var/www/test/current -ef /var/www/test/releases/1234567890 ] && { touch /var/www/test/releases/1234567890.incomplete; rm -rf /var/www/test/releases/1234567890 /var/www/test/releases/1234567890.info; }\'"',
            12 => 'rm -f /tmp/hermodXYZ',
            13 => 'git checkout master',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $application->getRuntime()->forceFail('scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'[ ! /var/www/test/current -ef /var/www/test/releases/1234567890 ] && { touch /var/www/test/releases/1234567890.incomplete; rm -rf /var/www/test/releases/1234567890 /var/www/test/releases/1234567890.info; }\'"',
            11 => 'rm -f /tmp/hermodXYZ',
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

    public function testDeploymentFailCleanup()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $application->getRuntime()->forceFail('rm /tmp/hermodXYZ');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ] && rm -f releases/1234567890.incomplete\'"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"',
            19 => 'rm /tmp/hermodXYZ',
            20 => 'rm -f /tmp/hermodXYZ',
            21 => 'git checkout master',
            22 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

        $application->getRuntime()->setReleaseId('20170101015120');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $application->getRuntime()->forceFail('ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ] && rm -f releases/1234567890.incomplete\'"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            18 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "touch /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete; rm -rf /var/www/test/releases/20170101015110 /var/www/test/releases/20170101015111 /var/www/test/releases/20170101015112 /var/www/test/releases/20170101015113 && rm -f /var/www/test/releases/20170101015110.incomplete /var/www/test/releases/20170101015111.incomplete /var/www/test/releases/20170101015112.incomplete /var/www/test/releases/20170101015113.incomplete"',
            19 => 'rm -f /tmp/hermodXYZ',
            20 => 'git checkout master',
            21 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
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
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');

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
            6 => 'tar cfzp /tmp/hermodXYZ --exclude=.git --exclude=\'./var/cache/*\' --exclude=\'./var/log/*\' --exclude=./web/app_dev.php ./',
            7 => 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            9 => 'scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ tester@testhost:/var/www/test/releases/1234567890/hermodXYZ',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm /var/www/test/releases/1234567890/hermodXYZ"',
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:warmup --env=dev"',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console assets:install web --env=dev --symlink --relative"',
            14 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test/releases/1234567890 && bin/console cache:pool:prune --env=dev"',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'if [ -L /var/www/test/current ]; then echo \"hermod-current:\$(readlink /var/www/test/current)\"; else echo hermod-current:; fi\'"',
            16 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ] && rm -f releases/1234567890.incomplete\'"',
            17 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            18 => 'rm -f /tmp/hermodXYZ',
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
}
