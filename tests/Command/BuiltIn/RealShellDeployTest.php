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
use Symfony\Component\Process\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\PhpProcess;

/**
 * Deployments and rollbacks run in a real shell
 */
class RealShellDeployTest extends RealShellTestCase
{
    public function testFirstDeploymentGoesLiveWithoutLeavingAnyMarker(): void
    {
        $tester = $this->hermod('deploy');

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('new', file_get_contents($this->host . '/current/index.php'));
        $id = basename((string) readlink($this->host . '/current'));
        $this->assertSame([$id, $id . '.info'], $this->releases());
        $this->assertDirectoryDoesNotExist($this->host . '/.mage.lock');
    }

    public function testSwitchReplacesTheLinkWithoutEnteringThePreviousRelease(): void
    {
        foreach ([true, false] as $atomic) {
            $this->release('20260101000000');
            $this->goLive('20260101000000');

            $tester = $this->hermod('deploy', ['symlink_atomic' => $atomic]);

            $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
            $this->assertSame('new', file_get_contents($this->host . '/current/index.php'));
            $this->assertSame(['index.php'], array_map(basename(...), glob($this->host . '/releases/2026010*/*') ?: []));
        }
    }

    public function testFolderInPlaceOfTheLinkIsRefused(): void
    {
        $this->filesystem->mkdir($this->host . '/current');

        $tester = $this->hermod('deploy');

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertSame([], glob($this->host . '/current/*'));
    }

    public function testReleaseStillLiveIsNotRemovedWhenGoingBackFails(): void
    {
        $this->release('20260101000000');
        $this->goLive('20260101000000');
        file_put_contents($this->root . '/fail-ssh', 'ln -sfn releases/20260101000000');

        $tester = $this->hermod('deploy', ['on-release' => [['exec' => ['cmd' => 'false']]]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertSame('new', file_get_contents($this->host . '/current/index.php'));
        $this->assertStringContainsString('web1: the new release was left in place', $tester->getDisplay());
    }

    public function testFailureAfterTheSwitchGoesBackAndRemovesTheRelease(): void
    {
        $this->release('20260101000000');
        $this->goLive('20260101000000');

        $tester = $this->hermod('deploy', ['on-release' => [['exec' => ['cmd' => 'false']]]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertSame('20260101000000', file_get_contents($this->host . '/current/index.php'));
        $this->assertSame(['20260101000000'], $this->releases());
    }

    public function testNothingIsSwitchedWhenTheCurrentReleaseCannotBeRead(): void
    {
        $this->release('20260101000000');
        $this->goLive('20260101000000');
        file_put_contents($this->root . '/fail-ssh', 'readlink');

        $tester = $this->hermod('deploy');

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

        $tester = $this->hermod('releases:rollback');

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('releases/20260101000000', readlink($this->host . '/current'));
    }

    public function testRollbackToAnIncompleteReleaseIsRefused(): void
    {
        $this->release('20260102000000', true);
        $this->release('20260103000000');
        $this->goLive('20260103000000');

        $tester = $this->hermod('releases:rollback', [], ['release' => '20260102000000']);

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

        $tester = $this->hermod('deploy', ['releases' => 2]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $releases = $this->releases();
        $this->assertSame(
            ['20260103000000', '20260104000000', '20260104000000.incomplete'],
            array_slice($releases, 0, 3)
        );
        $id = basename((string) readlink($this->host . '/current'));
        $this->assertSame([$id, $id . '.info'], array_slice($releases, 3));
    }

    public function testRollbackIsRefusedWhenCurrentIsNotARelease(): void
    {
        $this->release('20260101000000');
        $this->release('20260102000000');
        $this->filesystem->mkdir($this->host . '/maintenance');
        symlink('maintenance', $this->host . '/current');

        $tester = $this->hermod('releases:rollback');

        $this->assertSame(ExitCode::CURRENT_RELEASE_UNREADABLE, $tester->getStatusCode());
        $this->assertSame('maintenance', readlink($this->host . '/current'));
    }

    public function testReleaseIdIsTrimmed(): void
    {
        $this->release('20260101000000');
        $this->release('20260102000000');
        $this->goLive('20260102000000');

        $tester = $this->hermod('releases:rollback', [], ['release' => '20260101000000 ']);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('releases/20260101000000', readlink($this->host . '/current'));
    }

    public function testBlankReleaseIdIsRefused(): void
    {
        $this->release('20260101000000');
        $this->release('20260102000000');
        $this->goLive('20260102000000');

        $tester = $this->hermod('releases:rollback', [], ['release' => ' ']);

        $this->assertSame(ExitCode::RELEASE_NOT_AVAILABLE, $tester->getStatusCode());
        $this->assertSame('releases/20260102000000', readlink($this->host . '/current'));
    }

    public function testMarkerOfAnIncompleteReleaseIsNotAReleaseId(): void
    {
        $this->release('20260102000000', true);
        $this->release('20260103000000');
        $this->goLive('20260103000000');

        $tester = $this->hermod('releases:rollback', [], ['release' => '20260102000000.incomplete']);

        $this->assertSame(ExitCode::RELEASE_NOT_AVAILABLE, $tester->getStatusCode());
        $this->assertSame('releases/20260103000000', readlink($this->host . '/current'));
    }

    public function testBlankReleaseIdIsRefusedInDryRun(): void
    {
        $tester = $this->hermod('releases:rollback', [], ['release' => ' ', '--dry-run' => true]);

        $this->assertSame(ExitCode::RELEASE_NOT_AVAILABLE, $tester->getStatusCode());
        $this->assertStringNotContainsString('ln -s', $tester->getDisplay());
    }

    public function testSharedDirectoryIsInitializedFromTheReleaseThenKept(): void
    {
        $this->filesystem->dumpFile($this->root . '/project/var/data/a', 'first');
        // Left by a first copy that was interrupted
        $this->filesystem->dumpFile($this->host . '/shared/var/data.mage.tmp/broken', 'x');

        $tester = $this->hermod('deploy', ['shared' => ['dirs' => ['var/data'], 'files' => ['.env.local']]]);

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

        $this->assertSame(ExitCode::DEPLOY_FAILED, $this->hermod('deploy', $options)->getStatusCode());
        $this->filesystem->remove([$this->root . '/bin/cp', $this->root . '/bin/mv']);
        $tester = $this->hermod('deploy', $options);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('complete', file_get_contents($this->host . '/current/var/data/a'));
    }

    public function testSharedEntryThatIsASymlinkInTheReleaseIsRefused(): void
    {
        $this->filesystem->dumpFile($this->host . '/shared/uploads/photo', 'photo');
        $this->filesystem->mkdir($this->root . '/project/public');
        symlink('../../../shared/uploads', $this->root . '/project/public/uploads');

        $tester = $this->hermod('deploy', ['shared' => ['dirs' => ['public/uploads']]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertStringContainsString('"public/uploads" is a symbolic link', $tester->getDisplay());
        $this->assertSame('photo', file_get_contents($this->host . '/shared/uploads/photo'));
    }

    public function testSharedEntryInsideASymlinkOfTheReleaseIsRefused(): void
    {
        $this->filesystem->dumpFile($this->host . '/shared/var/log/prod.log', 'log');
        symlink('../../shared/var', $this->root . '/project/var');

        $tester = $this->hermod('deploy', ['shared' => ['dirs' => ['var/log']]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertSame('log', file_get_contents($this->host . '/shared/var/log/prod.log'));
    }

    public function testNoSharedEntryIsLinkedWhenAnotherOneIsRefused(): void
    {
        $this->filesystem->dumpFile($this->root . '/project/var/data/a', 'first');
        symlink('../elsewhere', $this->root . '/project/uploads');

        $tester = $this->hermod('deploy', ['shared' => ['dirs' => ['var/data', 'uploads']]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertStringContainsString('"uploads" is a symbolic link', $tester->getDisplay());
        $this->assertDirectoryDoesNotExist($this->host . '/shared');
    }

    public function testFailingSharedEntryStopsTheNextOnes(): void
    {
        // Its parent folder cannot be created
        $this->filesystem->dumpFile($this->host . '/shared/var', 'a file');

        $tester = $this->hermod('deploy', ['shared' => ['dirs' => ['var/data', 'zone']]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertDirectoryDoesNotExist($this->host . '/shared/zone');
        $this->assertFileDoesNotExist($this->host . '/current');
    }

    public function testHostThatHangsDoesNotPreventTheCleanup(): void
    {
        $this->release('20260101000000');
        $this->goLive('20260101000000');

        $tester = $this->hermod('deploy', ['on-release' => [['exec' => ['cmd' => 'sleep 5', 'timeout' => 1]]]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertSame('releases/20260101000000', readlink($this->host . '/current'));
        $this->assertDirectoryDoesNotExist($this->host . '/.mage.lock');
        $this->assertSame(['20260101000000'], $this->releases());
    }

    public function testHostsSharingTheSamePathAreDeployed(): void
    {
        $options = ['hosts' => ['web1', 'web2'], 'shared' => ['dirs' => ['var/log'], 'files' => ['.env.local']]];

        $first = $this->hermod('deploy', $options);

        $this->assertSame(0, $first->getStatusCode(), $first->getDisplay());
        $this->assertSame('new', file_get_contents($this->host . '/current/index.php'));
        $this->assertDirectoryExists($this->host . '/current/var/log');
        $this->assertDirectoryDoesNotExist($this->host . '/.mage.lock');
    }

    public function testLockHeldByAnotherRunStopsTheDeployment(): void
    {
        $this->filesystem->dumpFile($this->host . '/.mage.lock/info', "alice 2026-12-22T10:00:00Z run-abc\n");

        $tester = $this->hermod('deploy');

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertStringContainsString('is locked by alice 2026-12-22T10:00:00Z.', $tester->getDisplay());
        $this->assertFileExists($this->host . '/.mage.lock/info');
    }

    public function testCauseOfALockFailureIsShown(): void
    {
        $this->script('mkdir', "#!/bin/sh\necho 'mkdir: permission denied' >&2\nexit 1");

        $tester = $this->hermod('deploy');

        $this->assertStringContainsString('mkdir: permission denied', $tester->getDisplay());
    }

    public function testSharedEntriesWorkWhenReleasesIsOnAnotherDisk(): void
    {
        $this->filesystem->remove($this->host . '/releases');
        $this->filesystem->mkdir($this->root . '/disk/deep/releases');
        symlink($this->root . '/disk/deep/releases', $this->host . '/releases');
        $this->filesystem->dumpFile($this->root . '/project/var/data/a', 'data');

        $tester = $this->hermod('deploy', ['shared' => ['dirs' => ['var/data'], 'files' => ['.env.local']]]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('data', file_get_contents($this->host . '/current/var/data/a'));
        $this->assertFileExists($this->host . '/current/.env.local');
    }

    public function testLockInTheHomeIsRemovedWithSudo(): void
    {
        // Runs the command with the home of root, like sudo
        $this->filesystem->mkdir([$this->root . '/root', $this->root . '/user/app/releases']);
        $this->script('sudo', "#!/bin/sh\nHOME='" . $this->root . "/root' exec \"$@\"");
        $this->script('ssh', "#!/bin/sh\nfor cmd; do :; done\nHOME='" . $this->root . "/user' exec sh -c \"\$cmd\"");

        $options = ['sudo' => true, 'host_path' => '~/app', 'releases' => false, 'lock' => true];
        $this->script('rsync', "#!/bin/sh\nls -d '" . $this->root . "/user/app/.mage.lock'");
        $tester = $this->hermod('deploy', $options);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertDirectoryDoesNotExist($this->root . '/user/app/.mage.lock');
        $this->assertDirectoryDoesNotExist($this->root . '/root/app');
    }

    /**
     * @return array<string, array{array<string, mixed>, int}>
     */
    public static function deploymentsRemovingHermod(): array
    {
        return [
            'success' => [[], 0],
            'task that times out' => [
                ['on-release' => [['exec' => ['cmd' => 'sleep 5', 'timeout' => 1]]]],
                ExitCode::DEPLOY_FAILED,
            ],
        ];
    }

    /**
     * "composer install --no-dev" removes the files of Hermod when it is a development dependency:
     * here, the classes can no longer be loaded
     *
     * @param array<string, mixed> $options
     */
    #[DataProvider('deploymentsRemovingHermod')]
    public function testHermodCanBeRemovedDuringTheDeployment(array $options, int $exitCode): void
    {
        $this->configure(array_merge(['releases' => true, 'pre-deploy' => ['App\Forget']], $options));
        $process = new PhpProcess(sprintf(
            '<?php namespace App;
            require %s;
            class Forget extends \Hermod\Task\AbstractTask {
                public function getName(): string { return "forget"; }
                public function getDescription(): string { return "Forget"; }
                public function execute(): bool {
                    array_map(spl_autoload_unregister(...), spl_autoload_functions());
                    return true;
                }
            }
            $application = new \Hermod\HermodApplication(%s);
            $application->configure();
            $application->run(new \Symfony\Component\Console\Input\ArrayInput(["deploy", "environment" => "test", "--no-ansi" => true]));',
            var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true),
            var_export($this->root . '/hermod.yml', true)
        ));
        $process->run();

        $this->assertSame($exitCode, $process->getExitCode(), $process->getOutput());
        $this->assertStringContainsString('Finished Hermod', $process->getOutput());
        $this->assertDirectoryDoesNotExist($this->host . '/.mage.lock');
    }

    /**
     * A site answering these statuses in turn, then the last one
     */
    private function site(int ...$statuses): void
    {
        file_put_contents($this->root . '/statuses', implode("\n", $statuses) . "\n");
        $this->script('curl', sprintf(<<<'SH'
            #!/bin/sh
            cd '%s' || exit 1
            echo x >> requests
            line=$(wc -l < requests)
            status=$(sed -n "$((line))p" statuses)
            printf '%%s' "${status:-$(tail -n 1 statuses)}"
            SH, $this->root));
    }

    public function testHttpCheckWaitsForTheSite(): void
    {
        $this->site(503, 503, 200);

        $tester = $this->hermod('deploy', [
            'on-release' => [['http/check' => ['url' => 'http://localhost/', 'delay' => 0]]],
        ]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('new', file_get_contents($this->host . '/current/index.php'));
        $this->assertSame(3, substr_count(strval(file_get_contents($this->root . '/requests')), 'x'));
    }

    public function testFailedHttpCheckGoesBackToThePreviousRelease(): void
    {
        $this->release('20260101000000');
        $this->goLive('20260101000000');
        $this->site(500);

        $tester = $this->hermod('deploy', [
            'on-release' => [['http/check' => ['url' => 'http://localhost/', 'delay' => 0, 'attempts' => 2]]],
        ]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertStringContainsString('Got status 500 instead of 200, attempts: 2', $tester->getDisplay());
        $this->assertSame('releases/20260101000000', readlink($this->host . '/current'));
        $this->assertSame(['20260101000000'], $this->releases());
    }

    public function testHttpCheckIsSkippedDuringARollback(): void
    {
        $this->release('20260101000000');
        $this->release('20260102000000');
        $this->goLive('20260102000000');
        $this->site(500);

        $tester = $this->hermod('releases:rollback', ['on-release' => [['http/check' => ['url' => 'http://localhost/']]]]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('releases/20260101000000', readlink($this->host . '/current'));
    }

    private function git(string ...$arguments): string
    {
        $process = new Process(
            ['git', '-c', 'user.name=t', '-c', 'user.email=t@example.com', '-c', 'commit.gpgsign=false', ...$arguments],
            $this->root . '/project'
        );

        return trim($process->mustRun()->getOutput());
    }

    public function testReleasesListShowsWhereTheReleasesComeFrom(): void
    {
        $branch = "feat/it's-\$x-<error>-`id`";
        $this->git('init', '-q');
        $this->git('checkout', '-q', '-b', $branch);
        $this->git('add', '.');
        $this->git('commit', '-q', '-m', 'First');
        $commit = $this->git('rev-parse', '--short', 'HEAD');
        file_put_contents($this->root . '/project/index.php', 'modified');
        $this->release('20260101000000');

        $deployment = $this->hermod('deploy');
        $this->assertSame(0, $deployment->getStatusCode(), $deployment->getDisplay());
        $tester = $this->hermod('releases:list');

        $this->assertSame(0, $tester->getStatusCode());
        $display = $tester->getDisplay();
        $this->assertStringContainsString(sprintf(' - %s@%s-dirty by ', $branch, $commit), $display);
        $this->assertMatchesRegularExpression('/20260101000000 - Date: [^\n]*\]\n/', $display);
        $this->assertFileDoesNotExist($this->host . '/current/' . basename((string) readlink($this->host . '/current')) . '.info');
    }

    public function testReleaseInfoIsRemovedWithItsRelease(): void
    {
        foreach (['20260101000000', '20260102000000'] as $id) {
            $this->release($id);
            file_put_contents($this->host . '/releases/' . $id . '.info', $id . " abc main bob\n");
        }
        $this->goLive('20260102000000');

        $tester = $this->hermod('deploy', ['releases' => 2]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $new = basename((string) readlink($this->host . '/current'));
        $this->assertSame(['20260102000000', '20260102000000.info', $new, $new . '.info'], $this->releases());
    }
}
