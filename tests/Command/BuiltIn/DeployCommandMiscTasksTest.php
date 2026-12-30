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
use Hermod\Tests\HermodApplicationMockup;
use Hermod\Command\AbstractCommand;
use Symfony\Component\Console\Tester\CommandTester;
use PHPUnit\Framework\TestCase;

class DeployCommandMiscTasksTest extends TestCase
{
    public function testSymfonyEnvironmentConfiguration()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/symfony-envconf.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/var/cache/*\' --exclude=\'/var/log/*\' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test',
            2 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:warmup --env=testenv"',
            3 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console assets:install web --env=testenv --symlink --relative"',
            4 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:pool:prune --env=testenv"',
            5 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:pool:prune --env=prod"',
            6 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:pool:clear main --env=testenv"',
            7 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "cd /var/www/test && bin/console cache:pool:clear main --env=prod"',
            8 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testComposerFlags()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/composer.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => '/usr/bin/composer.phar install --prefer-source',
            2 => '/usr/bin/composer.phar dump-autoload --no-scripts',
            3 => 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/var/cache/*\' --exclude=\'/var/log/*\' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test',
            4 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testGlobalExcludeFlags()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/global-exclude.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => '/usr/bin/composer.phar install --prefer-source',
            2 => '/usr/bin/composer.phar dump-autoload --no-scripts',
            3 => 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/var/cache/*\' --exclude=\'/var/log/*\' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test',
            4 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testComposerEnvFlags()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/composer-env.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "mkdir -p /var/www/test && mkdir /var/www/test/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/test/.mage.lock/info"',
            1 => '/usr/foobar/composer install --prefer-source',
            2 => '/usr/foobar/composer dump-autoload --no-scripts',
            3 => 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock --exclude=\'/var/cache/*\' --exclude=\'/var/log/*\' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test',
            4 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "rm -rf /var/www/test/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testInvalidTaskName()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/invalid-task.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);

        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);
        $this->assertEquals(7, $tester->getStatusCode());
        $this->assertStringContainsString('Invalid task name "invalid/task"', $tester->getDisplay());
    }

    public function testBrokenGitBranch()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/broken-git-branch.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);

        $application->getRuntime()->forceFail('git symbolic-ref --short -q HEAD || git rev-parse HEAD');

        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $this->assertStringContainsString('Running [Git] Change Branch (broken-test) ... FAIL', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testBrokenGitCheckout()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/broken-git-branch.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);

        $application->getRuntime()->forceFail('git checkout broken-test');

        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $this->assertStringContainsString('Running [Git] Change Branch (broken-test) ... FAIL', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testBrokenGitUpdate()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/broken-git-branch.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);

        $application->getRuntime()->forceFail('git pull');

        $tester->execute(['command' => $command->getName(), 'environment' => 'test']);

        $this->assertStringContainsString('Running [Git] Update ... FAIL', $tester->getDisplay());
        $this->assertNotEquals(0, $tester->getStatusCode());
    }
}
