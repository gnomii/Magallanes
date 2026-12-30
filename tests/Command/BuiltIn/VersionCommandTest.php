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

use Hermod\Command\AbstractCommand;
use Hermod\Command\BuiltIn\VersionCommand;
use Hermod\Tests\HermodApplicationMockup;
use Hermod\Hermod;
use Symfony\Component\Console\Tester\CommandTester;
use PHPUnit\Framework\TestCase;

class VersionCommandTest extends TestCase
{
    public function testVersionOutput()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/basic.yml');
        
        /** @var AbstractCommand $command */
        $command = $application->find('version');
        $this->assertTrue($command instanceof VersionCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName()]);

        $output = trim($tester->getDisplay());
        $this->assertEquals(sprintf('Hermod v%s [%s]', Hermod::VERSION, Hermod::CODENAME), $output);
    }
}
