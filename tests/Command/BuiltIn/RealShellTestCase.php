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

use Hermod\HermodApplication;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

/**
 * Runs the generated commands in a real shell: "ssh" and "scp" are replaced by scripts
 * working on a temporary directory, no network and no real host involved
 */
abstract class RealShellTestCase extends TestCase
{
    protected string $root;
    protected string $host;
    protected string $path;
    protected Filesystem $filesystem;

    protected function setUp(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Requires a POSIX shell');
        }

        $this->filesystem = new Filesystem();
        $this->root = sys_get_temp_dir() . '/hermod-shell-' . bin2hex(random_bytes(6));
        $this->host = $this->root . '/host';
        $this->filesystem->mkdir([$this->root . '/bin', $this->root . '/project', $this->host . '/releases']);
        $this->filesystem->dumpFile($this->root . '/project/index.php', 'new');

        // Runs the last argument, the remote command. "fail-ssh" holds a pattern of commands ssh cannot send
        $this->script('ssh', <<<'SH'
            #!/bin/sh
            for cmd; do :; done
            pattern=$(cat "$(dirname "$0")/../fail-ssh" 2>/dev/null)
            if [ -n "$pattern" ] && printf '%s' "$cmd" | grep -q -- "$pattern"; then exit 255; fi
            exec sh -c "$cmd"
            SH);
        $this->script('scp', <<<'SH'
            #!/bin/sh
            for target; do source=$last; last=$target; done
            exec cp "$source" "${target#*:}"
            SH);

        $this->path = strval(getenv('PATH'));
        putenv('PATH=' . $this->root . '/bin:' . $this->path);
    }

    protected function tearDown(): void
    {
        if (isset($this->path)) {
            putenv('PATH=' . $this->path);
            $this->filesystem->remove($this->root);
        }
    }

    protected function script(string $name, string $content): void
    {
        $this->filesystem->dumpFile($this->root . '/bin/' . $name, $content . "\n");
        $this->filesystem->chmod($this->root . '/bin/' . $name, 0755);
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, string> $input
     */
    protected function hermod(string $command, array $options = [], array $input = []): CommandTester
    {
        $application = new HermodApplication($this->configure($options));
        $application->configure();
        $tester = new CommandTester($application->find($command));
        $tester->execute(array_merge(['command' => $command, 'environment' => 'test'], $input));

        return $tester;
    }

    /**
     * @param array<string, mixed> $options
     */
    protected function configure(array $options): string
    {
        $file = $this->root . '/hermod.yml';
        $this->filesystem->mkdir($this->root . '/logs');
        file_put_contents($file, Yaml::dump(['hermod' => ['log_dir' => $this->root . '/logs', 'environments' => ['test' => array_merge([
            'user' => 'tester',
            'host_path' => $this->host,
            'hosts' => ['web1'],
            'from' => $this->root . '/project',
            'copyDirectory' => true,
            'releases' => 4,
        ], $options)]]], 8));

        return $file;
    }

    protected function release(string $id, bool $incomplete = false): void
    {
        $this->filesystem->dumpFile($this->host . '/releases/' . $id . '/index.php', $id);
        if ($incomplete) {
            $this->filesystem->touch($this->host . '/releases/' . $id . '.incomplete');
        }
    }

    protected function goLive(string $id): void
    {
        $this->filesystem->remove($this->host . '/current');
        symlink('releases/' . $id, $this->host . '/current');
    }

    /**
     * The content of releases/, without the markers left by failed deployments
     *
     * @return string[]
     */
    protected function releases(): array
    {
        $entries = array_map(basename(...), glob($this->host . '/releases/*') ?: []);

        return array_values(array_filter($entries, fn (string $entry): bool => !str_ends_with($entry, '.incomplete')
            || in_array(basename($entry, '.incomplete'), $entries, true)));
    }
}
