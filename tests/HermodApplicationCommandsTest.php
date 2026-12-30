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

namespace Hermod\Tests;

use Hermod\Command\AbstractCommand;
use Hermod\ExitCode;
use Hermod\HermodApplication;
use Symfony\Component\Console\Tester\ApplicationTester;
use PHPUnit\Framework\TestCase;

class HermodApplicationCommandsTest extends TestCase
{
    public function testEveryBuiltInCommandIsRegistered(): void
    {
        $application = new HermodApplicationMockup(__DIR__ . '/Resources/basic.yml');

        $names = [];
        foreach ($application->all() as $name => $command) {
            if ($command instanceof AbstractCommand) {
                $names[] = $name;
                $this->assertNotSame('', $command->getDescription(), $name);
            }
        }
        sort($names);

        $this->assertSame([
            'check',
            'config:dump',
            'config:environments',
            'deploy',
            'deploy:unlock',
            'releases:list',
            'releases:rollback',
            'version',
        ], $names);
    }

    public function testEveryCommandClassIsInTheList(): void
    {
        $files = glob(__DIR__ . '/../src/Command/BuiltIn/{,*/}*Command.php', GLOB_BRACE);
        $this->assertIsArray($files);

        $application = new HermodApplicationMockup(__DIR__ . '/Resources/basic.yml');
        $registered = array_map(fn ($command): string => $command::class, $application->all());
        foreach ($files as $file) {
            $class = 'Hermod\\Command\\BuiltIn\\' . str_replace(
                ['/', '.php'],
                ['\\', ''],
                substr((string) realpath($file), strlen((string) realpath(__DIR__ . '/../src/Command/BuiltIn')) + 1)
            );
            $this->assertContains($class, $registered, $class . ' is missing from HermodApplication::BUILT_IN_COMMANDS');
        }
    }

    public function testMissingConfigurationExitsWithStartupFailed(): void
    {
        $application = new HermodApplication(__DIR__ . '/Resources/does-not-exist.yml');
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);

        $tester->run(['command' => 'deploy', 'environment' => 'test']);

        $this->assertSame(ExitCode::STARTUP_FAILED, $tester->getStatusCode());
    }

    public function testInvalidConfigurationExitsWithStartupFailed(): void
    {
        $application = new HermodApplication(__DIR__ . '/Resources/invalid.yml');
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);

        $tester->run(['command' => 'releases:list', 'environment' => 'test']);

        $this->assertSame(ExitCode::STARTUP_FAILED, $tester->getStatusCode());
    }
}
