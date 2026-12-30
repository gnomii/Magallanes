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

namespace Hermod\Tests\Runtime;

use Hermod\Runtime\Runtime;
use Hermod\Runtime\SshConnections;
use PHPUnit\Framework\TestCase;

class SshConnectionsTest extends TestCase
{
    protected function setUp(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Not available on Windows');
        }
    }

    public function testCommandsToAHostShareASocketOfThisRunOnly(): void
    {
        $connections = new SshConnections('/tmp');
        $flags = $connections->getFlags('me@web1:22');
        $folder = dirname($this->getSocket($flags));

        $this->assertSame($flags, $connections->getFlags('me@web1:22'));
        $this->assertNotSame($flags, $connections->getFlags('me@web2:22'));
        $this->assertSame(0700, fileperms($folder) & 0777);
        $other = new SshConnections('/tmp');
        $this->assertNotSame($flags, $other->getFlags('me@web1:22'));

        $connections->close($this->fail(...));
        $other->close($this->fail(...));
        $this->assertDirectoryDoesNotExist($folder);
    }

    public function testOpenConnectionsAreClosed(): void
    {
        $connections = new SshConnections('/tmp');
        $socket = $this->getSocket($connections->getFlags('me@web1:22'));
        touch($socket);
        $commands = [];
        $run = function (string $command) use (&$commands): void {
            $commands[] = $command;
        };

        $connections->close($run);
        $connections->close($run);

        $this->assertSame(['ssh -q -o ControlPath=' . $socket . ' -O exit hermod'], $commands);
        $this->assertDirectoryDoesNotExist(dirname($socket));
    }

    public function testNothingIsSharedWhenTheSocketCannotBeCreated(): void
    {
        $folders = [
            '/tmp/' . str_repeat('a', 80),
            '/tmp/with space',
            '/tmp/%h',
            '/tmp/missing-' . bin2hex(random_bytes(4)),
        ];
        foreach ($folders as $folder) {
            $this->assertSame('', (new SshConnections($folder))->getFlags('me@web1:22'), $folder);
        }
    }

    public function testSharedConnectionIsNotGivenToCustomTasks(): void
    {
        $runtime = $this->getRuntime(['multiplex' => true, 'flags' => '-A']);
        $config = $runtime->getSSHConfig();
        $flags = $runtime->getSharedConnectionFlags();
        $runtime->closeConnections();

        // They may use these flags to reach another machine
        $this->assertSame('-A', $config['flags']);
        $this->assertStringStartsWith(' -o ControlMaster=auto ', $flags);
    }

    public function testNothingIsSharedDuringTheCleanup(): void
    {
        $runtime = $this->getRuntime(['multiplex' => true]);
        $runtime->getInterruption()->beginCleanup();

        $this->assertSame('', $runtime->getSharedConnectionFlags());
    }

    public function testNothingIsSharedByDefaultNorInDryRun(): void
    {
        $this->assertSame('', $this->getRuntime([])->getSharedConnectionFlags());
        $this->assertSame('', $this->getRuntime(['multiplex' => true])->setDryRun(true)->getSharedConnectionFlags());
    }

    /**
     * @param array<string, mixed> $ssh
     */
    private function getRuntime(array $ssh): Runtime
    {
        $runtime = new Runtime();
        $runtime->setConfiguration(['environments' => ['test' => ['user' => 'me', 'ssh' => $ssh]]]);

        return $runtime->setEnvironment('test')->setWorkingHost('web1');
    }

    private function getSocket(string $flags): string
    {
        $this->assertSame(1, preg_match('/ControlPath=(\S+)/', $flags, $match));

        return $match[1] ?? '';
    }
}
