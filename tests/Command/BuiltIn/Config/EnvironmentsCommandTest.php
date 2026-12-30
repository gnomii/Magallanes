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

namespace Hermod\Tests\Command\BuiltIn\Config;

use Hermod\Command\BuiltIn\Config\EnvironmentsCommand;
use Hermod\Command\AbstractCommand;
use Hermod\Tests\HermodApplicationMockup;
use Symfony\Component\Console\Tester\CommandTester;
use PHPUnit\Framework\TestCase;

class EnvironmentsCommandTest extends TestCase
{
    public function testConfigDumpTermination()
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../../Resources/basic.yml');
        
        /** @var AbstractCommand $command */
        $command = $application->find('config:environments');
        $this->assertTrue($command instanceof EnvironmentsCommand);

        $tester = new CommandTester($command);
        $tester->execute(['command' => $command->getName()]);

        $this->assertEquals(0, $tester->getStatusCode());
    }
}
