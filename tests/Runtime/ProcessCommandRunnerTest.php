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
declare(strict_types=1);

namespace Mage\Tests\Runtime;

use Mage\Runtime\CommandRunner\ProcessCommandRunner;
use PHPUnit\Framework\TestCase;

class ProcessCommandRunnerTest extends TestCase
{
    public function testTimeoutStopsTheProcessesStartedByTheCommand(): void
    {
        if (DIRECTORY_SEPARATOR === '\\' || !function_exists('posix_kill')) {
            $this->markTestSkipped('Requires the posix extension');
        }

        $file = sys_get_temp_dir() . '/mage-pid-' . bin2hex(random_bytes(6));
        $process = (new ProcessCommandRunner())->run(
            sprintf("sh -c 'echo \$\$ > %s; exec sleep 20'; true", $file),
            1
        );
        $pid = intval(file_get_contents($file));
        unlink($file);

        $this->assertFalse($process->isSuccessful());
        $this->assertGreaterThan(1, $pid);
        $this->assertFalse(posix_kill($pid, 0));
    }
}
