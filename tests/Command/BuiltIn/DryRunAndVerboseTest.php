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

use Hermod\Tests\HermodApplicationMockup;
use Hermod\Tests\Runtime\RuntimeMockup;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

class DryRunAndVerboseTest extends TestCase
{
    private const SSH = 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost ';

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $options
     * @return array{0: CommandTester, 1: string[]}
     */
    private function hermod(string $command, array $input, array $options = []): array
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');
        /** @var RuntimeMockup $runtime */
        $runtime = $application->getRuntime();
        $tester = new CommandTester($application->find($command));
        $tester->execute(array_merge(['command' => $command, 'environment' => 'test'], $input), $options);

        return [$tester, $runtime->getRanCommands()];
    }

    public function testDryRunPrintsCommandsWithoutRunningThem(): void
    {
        [$tester, $commands] = $this->hermod('deploy', ['--dry-run' => true]);

        $display = $tester->getDisplay();
        $this->assertSame([], $commands);
        $this->assertStringContainsString('[dry-run] composer install --optimize-autoloader', $display);
        $this->assertStringContainsString(
            '[dry-run] ' . self::SSH . '"mkdir -p /var/www/test/releases && touch /var/www/test/releases/1234567890.incomplete && mkdir -p /var/www/test/releases/1234567890 && echo \'1234567890 - - deployer\' > /var/www/test/releases/1234567890.info"',
            $display
        );
        $this->assertStringContainsString('Dry run: no command was executed', $display);
        $this->assertMatchesRegularExpression(
            '/Running \[Composer\] Install \.\.\.\n +\[dry-run\] composer install --optimize-autoloader\n +\.\.\. OK/',
            $display
        );
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testDryRunDoesNotLock(): void
    {
        [$tester] = $this->hermod('deploy', ['--dry-run' => true]);

        $this->assertStringNotContainsString('.mage.lock', $tester->getDisplay());
    }

    public function testDryRunRollbackNeedsAReleaseId(): void
    {
        [$tester, $commands] = $this->hermod('releases:rollback', ['--dry-run' => true]);

        $this->assertSame([], $commands);
        $this->assertStringContainsString('A release ID is required with --dry-run', $tester->getDisplay());
        $this->assertNotSame(0, $tester->getStatusCode());
    }

    public function testDryRunRollbackPrintsTheSwitch(): void
    {
        [$tester, $commands] = $this->hermod('releases:rollback', ['release' => '20170101015115', '--dry-run' => true]);

        $this->assertSame([], $commands);
        $this->assertStringContainsString(
            '[dry-run] ' . self::SSH . '"sh -c \'cd /var/www/test && { [ -L current ] || [ ! -d current ]; } && ln -sfn releases/20170101015115 current.tmp',
            $tester->getDisplay()
        );
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testVerboseShowsEachCommandAndItsOutput(): void
    {
        [$tester, $commands] = $this->hermod('deploy', [], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]);

        $display = $tester->getDisplay();
        $this->assertNotSame([], $commands);
        $this->assertStringContainsString('$ composer install --optimize-autoloader', $display);
        $this->assertStringContainsString('$ ' . self::SSH . '"ls -1 /var/www/test/releases"', $display);
        $this->assertStringContainsString('> 20170101015117', $display);
        $this->assertMatchesRegularExpression('/Running \[Composer\] Install \.\.\.\n +\$ composer install --optimize-autoloader\n +\.\.\. OK/', $display);
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testDefaultVerbosityHidesCommands(): void
    {
        [$tester] = $this->hermod('deploy', []);

        $this->assertStringNotContainsString('$ composer install', $tester->getDisplay());
        $this->assertStringContainsString('Running [Composer] Install ... OK', $tester->getDisplay());
    }

    public function testTasksCanTellADryRun(): void
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../../Resources/testhost.yml');
        $this->assertFalse($application->getRuntime()->isDryRun());

        $tester = new CommandTester($application->find('deploy'));
        $tester->execute(['command' => 'deploy', 'environment' => 'test', '--dry-run' => true]);

        $this->assertTrue($application->getRuntime()->isDryRun());
    }
}
