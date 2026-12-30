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

namespace Hermod\Tests\Task;

use Hermod\Command\AbstractCommand;
use Hermod\Command\BuiltIn\DeployCommand;
use Hermod\Task\TaskFactory;
use Hermod\Runtime\Runtime;
use Hermod\Runtime\Exception\RuntimeException;
use Exception;
use Hermod\Tests\HermodApplicationMockup;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class TaskFactoryTest extends TestCase
{
    public function testEachGetReturnsAFreshInstance(): void
    {
        $runtime = new Runtime();
        $runtime->setConfiguration(['environments' => ['test' => []]]);
        $runtime->setEnvironment('test');
        $factory = new TaskFactory($runtime);

        $first = $factory->get(['fs/copy' => ['from' => 'a.txt', 'to' => 'b.txt']]);
        $second = $factory->get(['fs/copy' => ['from' => 'c.txt', 'to' => 'd.txt']]);

        $this->assertNotSame($first, $second);
        $this->assertSame('[FS] Copy "a.txt" to "b.txt"', $first->getDescription());
        $this->assertSame('[FS] Copy "c.txt" to "d.txt"', $second->getDescription());
    }

    public function testEachGetOfAClassNameReturnsAFreshInstance(): void
    {
        $runtime = new Runtime();
        $factory = new TaskFactory($runtime);

        $first = $factory->get('Hermod\Tests\Task\CustomTask');
        $second = $factory->get('Hermod\Tests\Task\CustomTask');

        $this->assertNotSame($first, $second);
    }

    public function testNonInstantiable()
    {
        $runtime = new Runtime();
        $factory = new TaskFactory($runtime);

        try {
            $factory->get('Traversable');
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals('Invalid task name "Traversable"', $exception->getMessage());
        }
    }

    public function testNotExtendingAbstractTask()
    {
        $runtime = new Runtime();
        $factory = new TaskFactory($runtime);

        try {
            $factory->get('stdClass');
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals('Invalid task name "stdClass"', $exception->getMessage());
        }
    }

    public function testPreRegisteredCustomTask()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../Resources/custom-task.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'production']);

        $this->assertStringContainsString('[Custom] Valid*', $tester->getDisplay());

        $ranCommands = $application->getRuntime()->getRanCommands();

        $testCase = array(
            0 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new app@webserver "mkdir -p /var/www/myapp && mkdir /var/www/myapp/.mage.lock && echo \'deployer 2026-12-22T10:00:00Z run-test\' > /var/www/myapp/.mage.lock/info"',
            1 => 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock ./ app@webserver:/var/www/myapp',
            2 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new app@webserver "cd /var/www/myapp && echo \"custom-valid\""',
            3 => 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new app@webserver "rm -rf /var/www/myapp/.mage.lock"',
        );

        // Check total of Executed Commands
        $this->assertEquals($testCase, $ranCommands);

        // Check Generated Commands
        foreach ($testCase as $index => $command) {
            $this->assertEquals($command, $ranCommands[$index]);
        }

        $this->assertEquals(0, $tester->getStatusCode());
    }

    public function testPreRegisteredCustomTaskInvalidClass()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../Resources/custom-task-invalid-class.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'production']);

        $this->assertStringContainsString('Custom Task "Hermod\Tests\Task\Custom\InvalidClass" does not exists.', $tester->getDisplay());

        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testPreRegisteredCustomTaskNonInstantiable()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../Resources/custom-task-not-instantiable.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'production']);

        $this->assertStringContainsString('Custom Task "Hermod\Tests\Task\Custom\NotInstantiableTask" can not be instantiated.', $tester->getDisplay());

        $this->assertNotEquals(0, $tester->getStatusCode());
    }

    public function testPreRegisteredCustomTaskInvalidInheritance()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../Resources/custom-task-invalid-inheritance.yml');

        /** @var AbstractCommand $command */
        $command = $application->find('deploy');
        $this->assertTrue($command instanceof DeployCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName(), 'environment' => 'production']);

        $this->assertStringContainsString('Custom Task "Hermod\Tests\Task\Custom\InvalidInheritanceTask" must inherit "Hermod\Task\AbstractTask".', $tester->getDisplay());

        $this->assertNotEquals(0, $tester->getStatusCode());
    }
}
