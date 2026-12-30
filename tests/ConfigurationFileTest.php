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

use Hermod\ExitCode;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Runs bin/hermod in a temporary project
 */
class ConfigurationFileTest extends TestCase
{
    private const DEPRECATION = 'is deprecated, rename it to ".hermod.yaml" and its "magephp" key to "hermod"';

    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/hermod-config-' . bin2hex(random_bytes(6));
        mkdir($this->project);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->project);
    }

    /**
     * @param array<string, string> $files File name => name of the environment it defines
     */
    private function hermod(array $files, string $section = 'hermod'): Process
    {
        foreach ($files as $file => $environment) {
            file_put_contents(
                $this->project . '/' . $file,
                sprintf("%s:\n    environments:\n        %s: { branch: main }\n", $section, $environment)
            );
        }

        $process = new Process([PHP_BINARY, dirname(__DIR__) . '/bin/hermod', 'config:environments'], $this->project);
        $process->run();

        return $process;
    }

    public function testYamlIsRead(): void
    {
        $process = $this->hermod(['.hermod.yaml' => 'production']);

        $this->assertSame(0, $process->getExitCode());
        $this->assertStringContainsString('production', $process->getOutput());
        $this->assertStringNotContainsString('deprecated', $process->getErrorOutput());
    }

    #[TestWith(['.mage.yaml'])]
    #[TestWith(['.mage.yml'])]
    public function testFormerNamesAreStillReadButDeprecated(string $name): void
    {
        $process = $this->hermod([$name => 'legacy'], 'magephp');

        $this->assertSame(0, $process->getExitCode());
        $this->assertStringContainsString('legacy', $process->getOutput());
        $this->assertStringNotContainsString('deprecated', $process->getOutput());
        $this->assertStringContainsString('"' . $name . '" ' . self::DEPRECATION, $process->getErrorOutput());
        $this->assertSame(1, substr_count($process->getErrorOutput(), 'Warning'));
    }

    public function testFormerKeyIsStillReadButDeprecated(): void
    {
        $process = $this->hermod(['.hermod.yaml' => 'production'], 'magephp');

        $this->assertSame(0, $process->getExitCode());
        $this->assertStringContainsString('production', $process->getOutput());
        $this->assertStringNotContainsString('deprecated', $process->getOutput());
        $this->assertStringContainsString('"magephp" key of ".hermod.yaml"', $process->getErrorOutput());
    }

    public function testNewNameWinsOverFormerNames(): void
    {
        $process = $this->hermod(
            ['.mage.yml' => 'oldest', '.mage.yaml' => 'legacy', '.hermod.yaml' => 'production']
        );

        $this->assertStringContainsString('production', $process->getOutput());
        $this->assertStringNotContainsString('legacy', $process->getOutput());
        $this->assertStringNotContainsString('oldest', $process->getOutput());
        $this->assertStringContainsString('".mage.yml" is ignored', $process->getErrorOutput());
        $this->assertStringContainsString('".mage.yaml" is ignored', $process->getErrorOutput());
    }

    public function testMageYamlWinsOverMageYml(): void
    {
        $process = $this->hermod(['.mage.yml' => 'oldest', '.mage.yaml' => 'legacy'], 'magephp');

        $this->assertStringContainsString('legacy', $process->getOutput());
        $this->assertStringNotContainsString('oldest', $process->getOutput());
    }

    public function testMissingFileIsReportedAsYaml(): void
    {
        $process = $this->hermod([]);

        $this->assertSame(ExitCode::STARTUP_FAILED, $process->getExitCode());
        // The console wraps the message
        $this->assertStringContainsString('.hermod.yaml"', $process->getErrorOutput());
    }
}
