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

namespace Hermod\Tests;

use Hermod\HermodApplication;
use Hermod\Runtime\Exception\RuntimeException;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Exception;
use PHPUnit\Framework\TestCase;

class HermodApplicationTest extends TestCase
{
    public function testValidConfiguration()
    {
        $application = new HermodApplication(__DIR__ . '/Resources/basic.yml');
        $this->assertTrue($application instanceof HermodApplication);
    }

    public function testInValidConfiguration()
    {
        try {
            $application = new HermodApplication(__DIR__ . '/Resources/invalid.yml');
            $application->configure();
            $this->assertTrue(false, 'Application did not throw exception.');
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('The file "%s" does not have a valid Hermod configuration.', __DIR__ . '/Resources/invalid.yml'), $exception->getMessage());
        }
    }

    public function testParserError()
    {
        try {
            $application = new HermodApplication(__DIR__ . '/Resources/invalid-yaml.yml');
            $application->configure();
            $this->assertTrue(false, 'Application did not throw exception.');
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('Error parsing the file "%s".', __DIR__ . '/Resources/invalid-yaml.yml'), $exception->getMessage());
        }
    }

    public function testInvalidFile()
    {
        try {
            $application = new HermodApplication(__DIR__ . '/Resources/this-does-not-exists.yml');
            $application->configure();
            $this->assertTrue(false, 'Application did not throw exception.');
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('The file "%s" does not exists or is not readable.', __DIR__ . '/Resources/this-does-not-exists.yml'), $exception->getMessage());
        }
    }

    public function testAppDispatcher()
    {
        $application = new HermodApplication(__DIR__ . '/Resources/basic.yml');
        $application->setAutoExit(false);
        $this->assertTrue($application instanceof HermodApplication);

        $application->register('foo')->setCode(function () {
            throw new \RuntimeException('foo');
        });

        $tester = new ApplicationTester($application);
        $tester->run(['command' => 'foo'], ['decorated' => false]);

        $this->assertStringContainsString('Oops, exception thrown while running command foo', $tester->getDisplay());
    }

    public function testCommandStoppedByASignalNeverSucceeds(): void
    {
        $application = new class (__DIR__ . '/Resources/basic.yml') extends HermodApplication {
            public ?EventDispatcherInterface $dispatcher = null;

            public function setDispatcher(EventDispatcherInterface $dispatcher): void
            {
                $this->dispatcher = $dispatcher;
                parent::setDispatcher($dispatcher);
            }
        };

        foreach ([[0, 2, 130], [7, 2, 7], [0, null, 0]] as [$code, $signal, $expected]) {
            $event = new ConsoleTerminateEvent(
                $application->find('check'),
                new ArrayInput([]),
                new NullOutput(),
                $code,
                $signal
            );
            $application->dispatcher?->dispatch($event, ConsoleEvents::TERMINATE);
            $this->assertSame($expected, $event->getExitCode());
        }
    }
}
