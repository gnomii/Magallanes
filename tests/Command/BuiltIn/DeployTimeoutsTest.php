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

namespace Hermod\Tests\Command\BuiltIn;

use Hermod\Runtime\ConfigurationValidator;
use Hermod\Tests\HermodApplicationMockup;
use Hermod\Tests\Runtime\RuntimeMockup;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class DeployTimeoutsTest extends TestCase
{
    private const SSH = 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost ';
    private const EXTRACT = self::SSH . '"cd /var/www/test/releases/1234567890 && tar xfzop hermodXYZ"';
    private const SWITCH = self::SSH . '"sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/1234567890 current.tmp && { e=\$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current || { echo \"\$e\" >&2; false; }; } && [ ! -L current.tmp ] && rm -f releases/1234567890.incomplete\'"';
    private const RSYNC = 'rsync -e "ssh -p 22 -q -o StrictHostKeyChecking=accept-new" -avz --exclude=.git --exclude=/.mage.lock'
        . " --exclude='/var/cache/*' --exclude='/var/log/*' --exclude=/web/app_dev.php ./ tester@testhost:/var/www/test";

    private function deploy(string $resource): RuntimeMockup
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/' . $resource);
        $tester = new CommandTester($application->find('deploy'));
        $tester->execute(['command' => 'deploy', 'environment' => 'test']);
        $this->assertSame(0, $tester->getStatusCode());

        /** @var RuntimeMockup $runtime */
        $runtime = $application->getRuntime();
        return $runtime;
    }

    public function testDefaultTimeoutsAreFinite(): void
    {
        $releases = $this->deploy('testhost.yml');
        $this->assertSame(600, $releases->getRanCommandTimeoutFor(self::EXTRACT));
        $this->assertSame(60, $releases->getRanCommandTimeoutFor(self::SWITCH));

        $rsync = $this->deploy('testhost-without-releases.yml');
        $this->assertSame(3600, $rsync->getRanCommandTimeoutFor(self::RSYNC));
    }

    public function testTimeoutsCanBeConfigured(): void
    {
        $releases = $this->deploy('testhost-timeouts.yml');
        $this->assertSame(900, $releases->getRanCommandTimeoutFor(self::EXTRACT));
        $this->assertSame(30, $releases->getRanCommandTimeoutFor(self::SWITCH));

        $rsync = $this->deploy('testhost-without-releases-timeouts.yml');
        $this->assertSame(0, $rsync->getRanCommandTimeoutFor(self::RSYNC));
    }

    public function testTimeoutsAreValidated(): void
    {
        $errors = (new ConfigurationValidator())->validate(['environments' => ['prod' => [
            'timeouts' => ['rsync' => -1, 'extrcat' => 10, 'release' => '60'],
        ]]]);

        $this->assertContains('"environments.prod.timeouts.rsync" must be a positive integer or 0', $errors);
        $this->assertContains('Unknown option "environments.prod.timeouts.extrcat"', $errors);
        $this->assertContains('"environments.prod.timeouts.release" must be a positive integer or 0', $errors);
    }
}
