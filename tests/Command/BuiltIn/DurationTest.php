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

namespace Mage\Tests\Command\BuiltIn;

use Mage\Tests\MageApplicationMockup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class DurationTest extends TestCase
{
    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('runs')]
    public function testTheLastLineTellsHowLongItTook(string $command, string $resource, array $input, bool $ok): void
    {
        $tester = $this->mage($command, $resource, $input);

        $this->assertSame($ok, $tester->getStatusCode() === 0, $tester->getDisplay());
        $this->assertMatchesRegularExpression('/^Finished Magallanes in \d+\.\d s\n\z/m', $tester->getDisplay());
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>, bool}>
     */
    public static function runs(): array
    {
        return [
            'deployment' => ['deploy', 'testhost.yml', [], true],
            'failed deployment' => ['deploy', 'testhost-with-error.yml', [], false],
            'rollback' => ['releases:rollback', 'testhost.yml', ['release' => '20170101015115'], true],
            'failed rollback' => ['releases:rollback', 'testhost.yml', ['release' => '1'], false],
        ];
    }

    public function testADryRunHasNoDuration(): void
    {
        $tester = $this->mage('deploy', 'testhost.yml', ['--dry-run' => true]);

        $this->assertStringEndsWith("Finished Magallanes\n", $tester->getDisplay());
    }

    /**
     * @param array<string, mixed> $input
     */
    private function mage(string $command, string $resource, array $input): CommandTester
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/' . $resource);
        $tester = new CommandTester($application->find($command));
        $tester->execute(['command' => $command, 'environment' => 'test'] + $input);

        return $tester;
    }
}
