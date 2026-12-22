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

use Mage\ExitCode;
use Mage\MageApplication;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

/**
 * Runs the generated commands in a real shell: "ssh" and "scp" are replaced by scripts
 * working on a temporary directory, no network and no real host involved
 */
class RealShellDeployTest extends TestCase
{
    private string $root;
    private string $host;
    private string $path;
    private Filesystem $filesystem;

    protected function setUp(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Requires a POSIX shell');
        }

        $this->filesystem = new Filesystem();
        $this->root = sys_get_temp_dir() . '/mage-shell-' . bin2hex(random_bytes(6));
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

    private function script(string $name, string $content): void
    {
        $this->filesystem->dumpFile($this->root . '/bin/' . $name, $content . "\n");
        $this->filesystem->chmod($this->root . '/bin/' . $name, 0755);
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, string> $input
     */
    private function mage(string $command, array $options = [], array $input = []): CommandTester
    {
        $file = $this->root . '/mage.yml';
        file_put_contents($file, Yaml::dump(['magephp' => ['environments' => ['test' => array_merge([
            'user' => 'tester',
            'host_path' => $this->host,
            'hosts' => ['web1'],
            'from' => $this->root . '/project',
            'copyDirectory' => true,
            'releases' => 4,
            // "mv -T" is GNU only, these tests also run on macOS
            'symlink_atomic' => false,
        ], $options)]]], 8));

        $application = new MageApplication($file);
        $application->configure();
        $tester = new CommandTester($application->find($command));
        $tester->execute(array_merge(['command' => $command, 'environment' => 'test'], $input));

        return $tester;
    }

    private function release(string $id, bool $incomplete = false): void
    {
        $this->filesystem->dumpFile($this->host . '/releases/' . $id . '/index.php', $id);
        if ($incomplete) {
            $this->filesystem->touch($this->host . '/releases/' . $id . '.incomplete');
        }
    }

    private function goLive(string $id): void
    {
        $this->filesystem->remove($this->host . '/current');
        symlink('releases/' . $id, $this->host . '/current');
    }

    /**
     * @return string[]
     */
    private function releases(): array
    {
        return array_map(basename(...), glob($this->host . '/releases/*') ?: []);
    }

    public function testFirstDeploymentGoesLiveWithoutLeavingAnyMarker(): void
    {
        $tester = $this->mage('deploy');

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('new', file_get_contents($this->host . '/current/index.php'));
        $this->assertCount(1, $this->releases());
        $this->assertDirectoryDoesNotExist($this->host . '/.mage.lock');
    }

    public function testReleaseStillLiveIsNotRemovedWhenGoingBackFails(): void
    {
        $this->release('20260101000000');
        $this->goLive('20260101000000');
        file_put_contents($this->root . '/fail-ssh', 'ln -snf releases/20260101000000');

        $tester = $this->mage('deploy', ['on-release' => [['exec' => ['cmd' => 'false']]]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertSame('new', file_get_contents($this->host . '/current/index.php'));
        $this->assertStringContainsString('web1: the new release was left in place', $tester->getDisplay());
    }

    public function testFailureAfterTheSwitchGoesBackAndRemovesTheRelease(): void
    {
        $this->release('20260101000000');
        $this->goLive('20260101000000');

        $tester = $this->mage('deploy', ['on-release' => [['exec' => ['cmd' => 'false']]]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertSame('20260101000000', file_get_contents($this->host . '/current/index.php'));
        $this->assertSame(['20260101000000'], $this->releases());
    }

    public function testNothingIsSwitchedWhenTheCurrentReleaseCannotBeRead(): void
    {
        $this->release('20260101000000');
        $this->goLive('20260101000000');
        file_put_contents($this->root . '/fail-ssh', 'readlink');

        $tester = $this->mage('deploy');

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertStringContainsString('Unable to read the current release on host "web1"', $tester->getDisplay());
        $this->assertSame('releases/20260101000000', readlink($this->host . '/current'));
        $this->assertSame(['20260101000000'], $this->releases());
    }

    public function testRollbackSkipsTheReleaseOfAKilledDeployment(): void
    {
        $this->release('20260101000000');
        $this->release('20260102000000', true);
        $this->release('20260103000000');
        $this->goLive('20260103000000');

        $tester = $this->mage('releases:rollback');

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('releases/20260101000000', readlink($this->host . '/current'));
    }

    public function testRollbackToAnIncompleteReleaseIsRefused(): void
    {
        $this->release('20260102000000', true);
        $this->release('20260103000000');
        $this->goLive('20260103000000');

        $tester = $this->mage('releases:rollback', [], ['release' => '20260102000000']);

        $this->assertSame(ExitCode::RELEASE_NOT_AVAILABLE, $tester->getStatusCode());
        $this->assertSame('releases/20260103000000', readlink($this->host . '/current'));
    }

    public function testCleanupDoesNotCountIncompleteReleases(): void
    {
        $this->release('20260101000000', true);
        $this->release('20260102000000');
        $this->release('20260103000000');
        $this->release('20260104000000', true);
        $this->goLive('20260103000000');

        $tester = $this->mage('deploy', ['releases' => 2]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $releases = $this->releases();
        $this->assertSame(
            ['20260103000000', '20260104000000', '20260104000000.incomplete'],
            array_slice($releases, 0, 3)
        );
        $this->assertCount(4, $releases);
    }

    public function testRollbackIsRefusedWhenCurrentIsNotARelease(): void
    {
        $this->release('20260101000000');
        $this->release('20260102000000');
        $this->filesystem->mkdir($this->host . '/maintenance');
        symlink('maintenance', $this->host . '/current');

        $tester = $this->mage('releases:rollback');

        $this->assertSame(ExitCode::CURRENT_RELEASE_UNREADABLE, $tester->getStatusCode());
        $this->assertSame('maintenance', readlink($this->host . '/current'));
    }

    public function testReleaseIdIsTrimmed(): void
    {
        $this->release('20260101000000');
        $this->release('20260102000000');
        $this->goLive('20260102000000');

        $tester = $this->mage('releases:rollback', [], ['release' => '20260101000000 ']);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('releases/20260101000000', readlink($this->host . '/current'));
    }

    public function testBlankReleaseIdIsRefused(): void
    {
        $this->release('20260101000000');
        $this->release('20260102000000');
        $this->goLive('20260102000000');

        $tester = $this->mage('releases:rollback', [], ['release' => ' ']);

        $this->assertSame(ExitCode::RELEASE_NOT_AVAILABLE, $tester->getStatusCode());
        $this->assertSame('releases/20260102000000', readlink($this->host . '/current'));
    }

    public function testMarkerOfAnIncompleteReleaseIsNotAReleaseId(): void
    {
        $this->release('20260102000000', true);
        $this->release('20260103000000');
        $this->goLive('20260103000000');

        $tester = $this->mage('releases:rollback', [], ['release' => '20260102000000.incomplete']);

        $this->assertSame(ExitCode::RELEASE_NOT_AVAILABLE, $tester->getStatusCode());
        $this->assertSame('releases/20260103000000', readlink($this->host . '/current'));
    }

    public function testBlankReleaseIdIsRefusedInDryRun(): void
    {
        $tester = $this->mage('releases:rollback', [], ['release' => ' ', '--dry-run' => true]);

        $this->assertSame(ExitCode::RELEASE_NOT_AVAILABLE, $tester->getStatusCode());
        $this->assertStringNotContainsString('ln -s', $tester->getDisplay());
    }

    public function testSharedDirectoryIsInitializedFromTheReleaseThenKept(): void
    {
        $this->filesystem->dumpFile($this->root . '/project/var/data/a', 'first');
        // Left by a first copy that was interrupted
        $this->filesystem->dumpFile($this->host . '/shared/var/data.mage.tmp/broken', 'x');

        $tester = $this->mage('deploy', ['shared' => ['dirs' => ['var/data'], 'files' => ['.env.local']]]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('first', file_get_contents($this->host . '/shared/var/data/a'));
        $this->assertSame('first', file_get_contents($this->host . '/current/var/data/a'));
        $this->assertFileExists($this->host . '/current/.env.local');
        $this->assertFileDoesNotExist($this->host . '/shared/var/data/broken');
        $this->assertFileDoesNotExist($this->host . '/shared/var/data.mage.tmp');
    }

    public function testInterruptedFirstCopyIsNotTakenForTheSharedData(): void
    {
        $this->filesystem->dumpFile($this->root . '/project/var/data/a', 'complete');
        // Copies part of the data then fails, like a full disk
        foreach (['cp', 'mv'] as $command) {
            $this->script($command, <<<'SH'
                #!/bin/sh
                for target; do :; done
                case "$target" in shared/*) mkdir -p "$target"; echo partial > "$target/a"; exit 1;; esac
                PATH=${PATH#*:} exec "$(basename "$0")" "$@"
                SH);
        }
        $options = ['shared' => ['dirs' => ['var/data']]];

        $this->assertSame(ExitCode::DEPLOY_FAILED, $this->mage('deploy', $options)->getStatusCode());
        $this->filesystem->remove([$this->root . '/bin/cp', $this->root . '/bin/mv']);
        $tester = $this->mage('deploy', $options);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('complete', file_get_contents($this->host . '/current/var/data/a'));
    }

    public function testSharedEntryThatIsASymlinkInTheReleaseIsRefused(): void
    {
        $this->filesystem->dumpFile($this->host . '/shared/uploads/photo', 'photo');
        $this->filesystem->mkdir($this->root . '/project/public');
        symlink('../../../shared/uploads', $this->root . '/project/public/uploads');

        $tester = $this->mage('deploy', ['shared' => ['dirs' => ['public/uploads']]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertStringContainsString('"public/uploads" is a symbolic link', $tester->getDisplay());
        $this->assertSame('photo', file_get_contents($this->host . '/shared/uploads/photo'));
    }

    public function testSharedEntryInsideASymlinkOfTheReleaseIsRefused(): void
    {
        $this->filesystem->dumpFile($this->host . '/shared/var/log/prod.log', 'log');
        symlink('../../shared/var', $this->root . '/project/var');

        $tester = $this->mage('deploy', ['shared' => ['dirs' => ['var/log']]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertSame('log', file_get_contents($this->host . '/shared/var/log/prod.log'));
    }

    public function testHostThatHangsDoesNotPreventTheCleanup(): void
    {
        $this->release('20260101000000');
        $this->goLive('20260101000000');

        $tester = $this->mage('deploy', ['on-release' => [['exec' => ['cmd' => 'sleep 5', 'timeout' => 1]]]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertSame('releases/20260101000000', readlink($this->host . '/current'));
        $this->assertDirectoryDoesNotExist($this->host . '/.mage.lock');
        $this->assertSame(['20260101000000'], $this->releases());
    }
}
