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

use Hermod\Hermod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

class LocalTimeTest extends TestCase
{
    private string $root;

    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        $this->root = sys_get_temp_dir() . '/hermod-time-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/logs', 0700, true);
    }

    protected function tearDown(): void
    {
        ini_restore('date.timezone');
        date_default_timezone_set($this->timezone);
        (new Filesystem())->remove($this->root);
    }

    /**
     * With the real "bin/hermod", which works in UTC. Kolkata has the same offset all year long, and few use it by chance
     */
    #[DataProvider('timezones')]
    public function testTheLogFollowsPhpIniButNotTheReleaseId(string $timezone, string $offset): void
    {
        file_put_contents($this->root . '/.hermod.yaml', <<<YAML
            hermod:
              log_dir: logs
              environments:
                test: { releases: 5, host_path: /tmp, hosts: [] }
            YAML);
        $process = new Process(
            [PHP_BINARY, '-d', 'date.timezone=' . $timezone, dirname(__DIR__) . '/bin/hermod', 'deploy', 'test'],
            $this->root
        );
        $before = time();
        $process->run();
        $after = time();

        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        [$file] = glob($this->root . '/logs/*.log') ?: [''];
        $log = (string) file_get_contents($file);
        $this->assertSame(1, preg_match('/^\[([^]]+)\]/', $log, $written));
        $this->assertStringEndsWith($offset, $written[1]);

        $first = sprintf('hermod.DEBUG: Hermod v%s [%s] [] []', Hermod::VERSION, Hermod::CODENAME);
        $this->assertStringEndsWith($first, explode("\n", $log)[0]);

        $local = new \DateTimeZone($offset);
        $this->assertBetween($before, \DateTime::createFromFormat('Ymd_His', basename($file, '.log'), $local), $after);
        $this->assertSame(1, preg_match('/Release ID: (\d{14})/', $log, $release));
        $utc = new \DateTimeZone('UTC');
        $this->assertBetween($before, \DateTime::createFromFormat('YmdHis', $release[1], $utc), $after);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function timezones(): array
    {
        return ['defined' => ['Asia/Kolkata', '+05:30'], 'not defined' => ['', '+00:00']];
    }

    public function testReleasesAreListedWithTheLocalTime(): void
    {
        ini_set('date.timezone', 'Europe/Luxembourg');
        date_default_timezone_set('UTC');
        $application = new HermodApplicationMockup(__DIR__ . '/Resources/testhost.yml');
        $application->getRuntime()->forceOutput(
            'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost "ls -1 /var/www/test/releases"',
            "20260701120000\n20251231233000\n"
        );
        $tester = new CommandTester($application->find('releases:list'));
        $tester->execute(['command' => 'releases:list', 'environment' => 'test']);

        // Two hours ahead in summer, one in winter
        $display = $tester->getDisplay();
        $this->assertStringContainsString('20260701120000 - Date: 2026-07-01 14:00:00', $display);
        $this->assertStringContainsString('20251231233000 - Date: 2026-01-01 00:30:00', $display);
    }

    private function assertBetween(int $before, \DateTime|false $date, int $after): void
    {
        $this->assertNotFalse($date);
        $this->assertGreaterThanOrEqual($before, $date->getTimestamp());
        $this->assertLessThanOrEqual($after, $date->getTimestamp());
    }
}
