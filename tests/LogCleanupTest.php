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

use Hermod\HermodApplication;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class LogCleanupTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/hermod-logs-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/logs/other', 0700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testOldLogsAreRemovedButNotThoseOfTheSubfolders(): void
    {
        // The logs of another project are the oldest ones
        foreach (['other/a', 'other/b', 'other/c', 'old', 'recent', 'last'] as $age => $name) {
            touch($this->root . '/logs/' . $name . '.log', time() - 1000 + $age);
        }
        file_put_contents($this->root . '/.hermod.yaml', <<<YAML
            hermod:
              log_dir: {$this->root}/logs
              log_limit: 3
              environments: { test: {} }
            YAML);

        (new HermodApplication($this->root . '/.hermod.yaml'))->configure();

        // The log of this run, not written yet, is the third one
        $logs = static fn (string $folder): array => array_map(basename(...), glob($folder . '/*.log') ?: []);
        $this->assertSame(['last.log', 'recent.log'], $logs($this->root . '/logs'));
        $this->assertSame(['a.log', 'b.log', 'c.log'], $logs($this->root . '/logs/other'));
    }
}
