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
use Hermod\Runtime\Exception\RuntimeException;
use Hermod\Tests\HermodApplicationMockup;
use Hermod\Command\AbstractCommand;
use Symfony\Component\Console\Tester\CommandTester;
use PHPUnit\Framework\TestCase;

class DeployCommandMiscTest extends TestCase
{
    public function testDeploymentWithNoHosts()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/no-hosts.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $this->assertStringContainsString('No hosts defined, skipping On Deploy tasks', $tester->getDisplay());
        $this->assertStringContainsString('No hosts defined, skipping On Release tasks', $tester->getDisplay());
        $this->assertStringContainsString('No hosts defined, skipping Post Release tasks', $tester->getDisplay());

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testTagAndBranch()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/no-hosts.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute([
            'command' => $command->getName(),
            'environment' => 'test',
            '--branch' => 'branch',
            '--tag' => 'tag'
        ]);

        $this->assertTrue(strpos($tester->getDisplay(), 'Branch and Tag options are mutually exclusive.') !== false);
        $this->assertGreaterThan(0, $tester->getStatusCode());
    }

    public function testInvalidLog()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/invalid-log.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        try {
            $tester = new CommandTester($command);
            $tester->execute(['command' => $command->getName(), 'environment' => 'test']);
        } catch (RuntimeException $exception) {
            $this->assertEquals('The configured log_dir "/no-temp" does not exists or is not a directory.', $exception->getMessage());
        } catch (\Exception $exception) {
            $this->assertFalse(true, sprintf('Exception "%s" catched, message: "%s"', get_class($exception), $exception->getMessage()));
        }
    }

    public function testDeploymentWithSudo()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-sudo.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'[ -d /var/www/test ] || mkdir -p /var/www/test 2>/dev/null || true\'"',
            1 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sudo sh -c \'mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'\\\\\'\'deployer 2026-12-22T10:00:00Z run-test\'\\\\\'\' > /var/www/test/.mage.lock/info\'"',
            2 => 'git symbolic-ref --short -q HEAD || git rev-parse HEAD',
            3 => 'git checkout test',
            4 => 'git pull',
            5 => 'composer install --optimize-autoloader',
            6 => 'composer dump-autoload --optimize',
            7 => 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/var/cache/*\' --exclude=\'/var/log/*\' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && sudo bin/console cache:clear --env=dev"',
            9 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && sudo bin/console cache:warmup --env=dev"',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && sudo bin/console assets:install web --env=dev --symlink --relative"',
            11 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && sudo bin/console cache:pool:prune --env=dev"',
            12 => 'git checkout master',
            13 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sudo rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithBranchOverwrite()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-without-releases.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test', '--branch' => 'maintenance']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => 'git symbolic-ref --short -q HEAD || git rev-parse HEAD',
            2 => 'git checkout maintenance',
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

    public function testDeploymentWithCustomTask()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-custom-task.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => 'composer install --optimize-autoloader',
            2 => 'composer dump-autoload --optimize',
            3 => 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/var/cache/*\' --exclude=\'/var/log/*\' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test',
            4 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertTrue(strpos($tester->getDisplay(), '[Custom] Dummy Task') !== false);

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithErrorTaskCommands()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-with-error.yml');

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
            12 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "sh -c \'[ ! /var/www/test/current -ef /var/www/test/releases/1234567890 ] && { touch /var/www/test/releases/1234567890.incomplete; rm -rf /var/www/test/releases/1234567890 /var/www/test/releases/1234567890.info; }\'"',
            13 => 'rm -f /tmp/hermodXYZ',
            14 => 'git checkout master',
            15 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertTrue(strpos($tester->getDisplay(), 'ERROR') !== false);

        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithFailingPostDeployTaskCommands()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-with-postdeploy-error.yml');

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
            7 => 'git checkout master',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertTrue(strpos($tester->getDisplay(), 'ERROR') !== false);

        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testDeploymentWithSkippingTask()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost-skipping.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => 'git symbolic-ref --short -q HEAD || git rev-parse HEAD',
            2 => 'git pull',
            3 => 'composer install --optimize-autoloader',
            4 => 'composer dump-autoload --optimize',
            5 => 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/var/cache/*\' --exclude=\'/var/log/*\' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test',
            6 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:warmup --env=dev"',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console assets:install web --env=dev --symlink --relative"',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:pool:prune --env=dev"',
            9 => 'git symbolic-ref --short -q HEAD || git rev-parse HEAD',
            10 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertTrue(strpos($tester->getDisplay(), 'SKIPPED') !== false);

        $this->assertEquals(0, $tester->getStatusCode());
    }
}
