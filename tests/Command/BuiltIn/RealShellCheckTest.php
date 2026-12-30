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

use Hermod\ExitCode;

/**
 * "hermod check" run in a real shell
 */
class RealShellCheckTest extends RealShellTestCase
{
    /**
     * @param array<string, mixed> $options
     * @param string[] $problems
     */
    private function assertProblems(array $options, array $problems): void
    {
        $tester = $this->hermod('check', $options);
        $display = $tester->getDisplay();

        foreach ($problems as $problem) {
            $this->assertStringContainsString($problem, $display);
        }
        $this->assertSame(count($problems), substr_count($display, '        - '), $display);
        $this->assertSame($problems === [] ? 0 : ExitCode::CHECK_FAILED, $tester->getStatusCode(), $display);
    }

    public function testReadyHost(): void
    {
        $before = $this->tree();
        $this->assertProblems([], []);
        $this->assertSame($before, $this->tree(), 'Nothing is written on the host');
    }

    public function testHostPathMayNotExistYet(): void
    {
        $this->assertProblems(['host_path' => $this->host . '/new/my app'], []);
        $this->assertDirectoryDoesNotExist($this->host . '/new');
    }

    public function testEveryProblemOfTheHostIsListed(): void
    {
        $this->filesystem->mkdir([$this->host . '/current', $this->host . '/.mage.lock']);
        file_put_contents($this->host . '/.mage.lock/info', "bob 2026-12-22T10:00:00Z run-abc\n");

        $this->assertProblems(['on-deploy' => [['composer/install' => ['path' => 'no-such-composer --quiet']]]], [
            '"current" is not a symbolic link',
            'locked by bob 2026-12-22T10:00:00Z',
            '"no-such-composer" is not installed',
        ]);
    }

    public function testFolderThatCannotBeWritten(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can write everywhere');
        }

        chmod($this->host . '/releases', 0555);
        try {
            $this->assertProblems([], [sprintf('"%s/releases" is not writable', $this->host)]);
        } finally {
            chmod($this->host . '/releases', 0755);
        }
    }

    public function testParentOfTheHostPathMustBeAFolder(): void
    {
        touch($this->host . '/file');
        $this->assertProblems(
            ['host_path' => $this->host . '/file/app'],
            [sprintf('"%s/file" is not a folder', $this->host)]
        );
    }

    public function testUnreachableHostDoesNotHideTheOthers(): void
    {
        $this->script('ssh', <<<'SH'
            #!/bin/sh
            for cmd; do :; done
            case "$*" in *@web1*) exit 255;; esac
            exec sh -c "$cmd"
            SH);
        $this->filesystem->mkdir($this->host . '/current');

        $this->assertProblems(['hosts' => ['web1:2222', 'web2']], [
            'SSH connection failed, try: ssh -p 2222 tester@web1',
            '"current" is not a symbolic link',
        ]);
    }

    public function testShellPrintingTextIsReported(): void
    {
        $this->script('ssh', "#!/bin/sh\nfor cmd; do :; done\necho Welcome\nexec sh -c \"\$cmd\"");

        $this->assertProblems([], ['prints text when it starts ("Welcome")']);
    }

    public function testAtomicSwitchNeedsAnMvThatSupportsIt(): void
    {
        $this->script('mv', "#!/bin/sh\necho 'illegal option -- T' >&2\nexit 64");

        $this->assertProblems(['symlink_atomic' => true], ['set "symlink_atomic: false"']);
        $this->assertProblems(['symlink_atomic' => false], []);
    }

    public function testWithSudoAndSpacesInThePath(): void
    {
        $this->script('sudo', "#!/bin/sh\necho x >> '" . $this->root . "/sudo'\nexec \"\$@\"");
        $hostPath = $this->host . "/it's my app";
        $this->filesystem->mkdir([$hostPath . '/releases', $hostPath . '/current', $hostPath . '/.mage.lock']);

        $this->assertProblems(['sudo' => true, 'host_path' => $hostPath], [
            '"current" is not a symbolic link',
            'locked by unknown',
        ]);
        $this->assertFileExists($this->root . '/sudo');
    }

    public function testWithSudoTheUserMustStillBeAbleToCopy(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can write everywhere');
        }

        // Stands for root, who can write everywhere
        $this->script('sudo', "#!/bin/sh\nchmod 755 '" . $this->host . "'\n\"\$@\"\ncode=\$?\n"
            . "chmod 555 '" . $this->host . "'\nexit \$code");
        $this->script('rsync', "#!/bin/sh\nexit 0");
        $options = ['sudo' => true, 'releases' => false, 'host_path' => $this->host . '/app'];
        $problem = sprintf('"%s" is not writable by "tester"', $this->host);
        chmod($this->host, 0555);
        try {
            $this->assertProblems($options, [$problem]);
            chmod($this->host, 0755);
            $this->filesystem->mkdir($this->host . '/app');
            chmod($this->host, 0555);
            $this->assertProblems($options, []);
        } finally {
            chmod($this->host, 0755);
        }
    }

    public function testMissingLocalToolAndUnknownTask(): void
    {
        $this->assertProblems(['tar_create_path' => 'no-such-tar', 'post-deploy' => ['no/such-task']], [
            'Invalid task name "no/such-task"',
            '"no-such-tar" is not installed',
        ]);
    }

    /**
     * @return string[]
     */
    private function tree(): array
    {
        $files = [];
        $iterator = new \RecursiveDirectoryIterator($this->host, \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($iterator, \RecursiveIteratorIterator::SELF_FIRST) as $file) {
            $files[] = strval($file);
        }

        return $files;
    }
}
