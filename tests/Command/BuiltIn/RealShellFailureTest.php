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
declare(strict_types=1);

namespace Hermod\Tests\Command\BuiltIn;

use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Console\Output\OutputInterface;
use Hermod\HermodApplication;
use Hermod\ExitCode;

/**
 * Hosts that answer something unexpected or fail halfway: no data is lost and no broken release goes live
 */
class RealShellFailureTest extends RealShellTestCase
{
    private const OLD = '20260101000000';

    /**
     * The shell of the host prints some text when it starts, without a line break
     */
    private function printBanner(): void
    {
        $this->script('ssh', <<<'SH'
            #!/bin/sh
            for cmd; do :; done
            printf Welcome
            exec sh -c "$cmd"
            SH);
    }

    /**
     * Replaces a program of the host by a script, "real" being the one it hides
     */
    private function fake(string $program, string $script): void
    {
        $this->script($program, "#!/bin/sh\nreal() { PATH=\${PATH#*:} command $program \"\$@\"; }\n" . $script);
    }

    public function testSharedDataIsKeptWhenTheShellOfTheHostPrintsText(): void
    {
        $this->printBanner();
        $this->filesystem->dumpFile($this->host . '/shared/var/log/prod.log', 'log');
        symlink('../../shared/var', $this->root . '/project/var');

        $tester = $this->hermod('deploy', ['shared' => ['dirs' => ['var/log']]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertStringContainsString('"var/log" is a symbolic link', $tester->getDisplay());
        $this->assertSame('log', file_get_contents($this->host . '/shared/var/log/prod.log'));
    }

    public function testSharedDataIsKeptWhenEntriesAreNestedForTheHostOnly(): void
    {
        $this->filesystem->dumpFile($this->host . '/shared/var/Log/app/prod.log', 'log');
        if (!is_dir($this->host . '/shared/var/log')) {
            $this->markTestSkipped('Requires a file system ignoring the case');
        }

        $tester = $this->hermod('deploy', ['shared' => ['dirs' => ['var/Log', 'var/log/app']]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('log', file_get_contents($this->host . '/shared/var/Log/app/prod.log'));
    }

    public function testGoesBackToThePreviousReleaseWhenTheShellOfTheHostPrintsText(): void
    {
        $this->release(self::OLD);
        $this->goLive(self::OLD);
        $this->printBanner();

        $tester = $this->hermod('deploy', ['on-release' => [['exec' => ['cmd' => 'false']]]]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertSame('releases/' . self::OLD, readlink($this->host . '/current'));
        $this->assertSame([self::OLD], $this->releases());
    }

    public function testNeverGoesBackToAReleaseThatNoLongerExists(): void
    {
        $this->goLive(self::OLD);

        $tester = $this->hermod('deploy', ['on-release' => [['exec' => ['cmd' => 'false']]]]);

        $this->assertStringContainsString('FAILED to go back to', $tester->getDisplay());
        $this->assertFileExists($this->host . '/current/index.php');
    }

    public function testReleaseThatCouldNotBeRemovedIsRefusedByTheRollback(): void
    {
        // A command still running on the host writes in the release while it is removed
        $this->fake('rm', 'real "$@"; code=$?; case "$*" in *-rf*releases/*) '
            . 'for path; do case "$path" in */releases/[0-9]*[0-9]) mkdir -p "$path"; code=1;; esac; done;; esac; exit $code');
        $this->hermod('deploy', ['on-deploy' => [['exec' => ['cmd' => 'false']]]]);
        $this->filesystem->remove($this->root . '/bin/rm');
        $releases = array_values(array_filter($this->releases(), ctype_digit(...)));
        $this->assertCount(1, $releases);

        $tester = $this->hermod('releases:rollback', [], ['release' => $releases[0]]);

        $this->assertSame(ExitCode::RELEASE_NOT_AVAILABLE, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertFileDoesNotExist($this->host . '/current');
    }

    public function testOldReleaseThatCouldNotBeRemovedIsMarked(): void
    {
        $this->release(self::OLD);
        $this->release('20260102000000');
        $this->fake('rm', 'case "$*" in *-rf*releases/' . self::OLD . '*) exit 1;; esac; real "$@"');

        $this->hermod('deploy', ['releases' => 1]);

        $this->assertFileExists($this->host . '/releases/' . self::OLD . '.incomplete');
    }

    public function testMarkersOfRemovedReleasesAreCleanedUp(): void
    {
        $this->release('20260102000000');
        $this->filesystem->touch($this->host . '/releases/' . self::OLD . '.incomplete');

        $this->assertSame(0, $this->hermod('deploy', ['releases' => 1])->getStatusCode());

        $this->assertSame([], glob($this->host . '/releases/*.incomplete'));
        $this->assertDirectoryDoesNotExist($this->host . '/releases/20260102000000');
    }

    public function testSwitchFailsWhenMvOnlyPrintsItsHelp(): void
    {
        $this->release(self::OLD);
        $this->goLive(self::OLD);
        // The "mv" written in Rust, on a host where the first try fails
        $this->fake('mv', 'case "$1" in -fT) exit 1;; -fh) echo Usage; exit 0;; esac; real "$@"');

        $tester = $this->hermod('deploy');
        $check = $this->hermod('check');

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('releases/' . self::OLD, readlink($this->host . '/current'));
        $this->assertStringContainsString('"mv" supports neither', $check->getDisplay());
    }

    public function testFolderInPlaceOfTheLinkIsRefusedWithoutAtomicSwitch(): void
    {
        $this->filesystem->dumpFile($this->host . '/current/index.php', 'live');

        $tester = $this->hermod('deploy', ['symlink_atomic' => false]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertSame(['index.php'], array_map(basename(...), glob($this->host . '/current/*') ?: []));
    }

    public function testLockThatCannotBeRemovedIsReported(): void
    {
        $this->fake('rm', 'case "$*" in *.mage.lock*) exit 1;; esac; real "$@"');

        $tester = $this->hermod('deploy');

        $this->assertStringContainsString('Unable to unlock host(s): web1', $tester->getDisplay());
        $this->assertStringContainsString('hermod deploy:unlock test', $tester->getDisplay());
    }

    public function testMisspelledTaskIsFoundBeforeAnythingRuns(): void
    {
        $tester = $this->hermod('deploy', [
            'on-deploy' => ['App\\InstalledLater'],
            'post-release' => ['exce', ['fs/copi' => ['from' => 'a']]],
        ]);

        $this->assertSame(ExitCode::DEPLOY_FAILED, $tester->getStatusCode());
        $this->assertStringContainsString('Invalid task name "exce", "fs/copi"', $tester->getDisplay());
        $this->assertStringNotContainsString('Running', $tester->getDisplay());
        $this->assertSame([], $this->releases());
    }

    public function testBranchThatCannotBeRestoredIsReported(): void
    {
        $this->script('git', "#!/bin/sh\ncase \"$*\" in *symbolic-ref*) echo develop;; 'checkout develop') exit 1;; esac");

        $tester = $this->hermod('deploy', ['branch' => 'main', 'on-deploy' => [['exec' => ['cmd' => 'false']]]]);

        $this->assertStringContainsString('Unable to go back to "develop"', $tester->getDisplay());
        $this->assertStringContainsString('git checkout develop', $tester->getDisplay());
    }

    /**
     * "mv" of BSD, which knows -h but not -T
     */
    private function bsdMv(string $replace): void
    {
        $this->script('mv', <<<SH
            #!/bin/sh
            case "\$1" in
                -fT) echo "mv: illegal option -- T" >&2; exit 64;;
                -fh) $replace;;
                *) exec /bin/mv "\$@";;
            esac
            SH);
    }

    private function verboseDeploy(): CommandTester
    {
        $application = new HermodApplication($this->configure([]));
        $application->configure();
        $tester = new CommandTester($application->find('deploy'));
        $tester->execute(
            ['command' => 'deploy', 'environment' => 'test'],
            ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]
        );

        return $tester;
    }

    public function testTheOptionOfMvUnknownToTheHostIsNotShown(): void
    {
        $this->release('20200101000000');
        $this->goLive('20200101000000');
        $this->bsdMv('rm "$3" && exec /bin/mv "$2" "$3"');

        $tester = $this->verboseDeploy();

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame('new', file_get_contents($this->host . '/current/index.php'));
        $this->assertStringNotContainsString('> mv:', $tester->getDisplay());
    }

    public function testBothErrorsOfMvAreShownWhenTheSwitchFails(): void
    {
        $this->release('20200101000000');
        $this->goLive('20200101000000');
        $this->bsdMv('echo "mv: Permission denied" >&2; exit 1');

        $tester = $this->verboseDeploy();

        $this->assertSame(7, $tester->getStatusCode());
        $this->assertStringContainsString('> mv: Permission denied', $tester->getDisplay());
        $this->assertStringContainsString('> mv: illegal option -- T', $tester->getDisplay());
        $this->assertSame('releases/20200101000000', readlink($this->host . '/current'));
    }
}
