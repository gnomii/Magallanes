<?php

/*
 * This file is part of the Magallanes package.
 *
 * (c) Andrés Montañez <andres@andresmontanez.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Mage\Tests;

use Mage\ExitCode;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Runs bin/mage in a temporary project
 */
class ConfigurationFileTest extends TestCase
{
    private const DEPRECATION = '".mage.yml" is deprecated, rename it to ".mage.yaml"';

    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/mage-config-' . bin2hex(random_bytes(6));
        mkdir($this->project);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->project);
    }

    /**
     * @param array<string, string> $files File name => name of the environment it defines
     */
    private function mage(array $files): Process
    {
        foreach ($files as $file => $environment) {
            file_put_contents(
                $this->project . '/' . $file,
                sprintf("magephp:\n    environments:\n        %s: { branch: main }\n", $environment)
            );
        }

        $process = new Process([PHP_BINARY, dirname(__DIR__) . '/bin/mage', 'config:environments'], $this->project);
        $process->run();

        return $process;
    }

    public function testYamlIsRead(): void
    {
        $process = $this->mage(['.mage.yaml' => 'production']);

        $this->assertSame(0, $process->getExitCode());
        $this->assertStringContainsString('production', $process->getOutput());
        $this->assertStringNotContainsString('deprecated', $process->getErrorOutput());
    }

    public function testYmlIsStillReadButDeprecated(): void
    {
        $process = $this->mage(['.mage.yml' => 'legacy']);

        $this->assertSame(0, $process->getExitCode());
        $this->assertStringContainsString('legacy', $process->getOutput());
        $this->assertStringNotContainsString('deprecated', $process->getOutput());
        $this->assertStringContainsString(self::DEPRECATION, $process->getErrorOutput());
    }

    public function testYamlWinsOverYml(): void
    {
        $process = $this->mage(['.mage.yml' => 'legacy', '.mage.yaml' => 'production']);

        $this->assertStringContainsString('production', $process->getOutput());
        $this->assertStringNotContainsString('legacy', $process->getOutput());
        $this->assertStringContainsString('".mage.yml" is ignored', $process->getErrorOutput());
    }

    public function testMissingFileIsReportedAsYaml(): void
    {
        $process = $this->mage([]);

        $this->assertSame(ExitCode::STARTUP_FAILED, $process->getExitCode());
        // The console wraps the message
        $this->assertStringContainsString('.mage.yaml"', $process->getErrorOutput());
    }
}
