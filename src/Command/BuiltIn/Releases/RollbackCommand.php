<?php

/*
 * This file is part of the Hermod package, formerly Magallanes.
 *
 * (c) 2011 - 2022 Andrés Montañez <andres@andresmontanez.com>
 * (c) 2026 gnomii <https://github.com/gnomii>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Hermod\Command\BuiltIn\Releases;

use Symfony\Component\Console\Attribute\AsCommand;
use Hermod\ExitCode;
use Hermod\Hermod;
use Hermod\Runtime\Runtime;
use Hermod\Runtime\Value;
use Hermod\Runtime\Shell;
use Hermod\Task\TaskFactory;
use Hermod\Runtime\Exception\RuntimeException;
use Symfony\Component\Process\Process;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Hermod\Command\BuiltIn\DeployCommand;

/**
 * Command for Rolling Back a Releases
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
#[AsCommand(name: 'releases:rollback', description: 'Rollback to a release on an environment')]
class RollbackCommand extends DeployCommand
{
    /**
     * Configure the Command
     */
    protected function configure(): void
    {
        $this
            ->addArgument('environment', InputArgument::REQUIRED, 'Name of the environment to deploy to')
            ->addArgument(
                'release',
                InputArgument::OPTIONAL,
                'The ID of the release to rollback to, the release before the current one when omitted'
            )
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print the commands without running them.');
    }

    /**
     * Execute the Command
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $startedAt = hrtime(true);
        $this->requireConfig();
        $this->log(sprintf('Hermod v%s [%s]', Hermod::VERSION, Hermod::CODENAME));

        $output->writeln('Starting <fg=blue>Hermod</>');
        $output->writeln('');

        $rolledBack = false;
        $this->enableDryRun($input, $output);
        try {
            $this->runtime->setEnvironment(Value::string($input->getArgument('environment')));

            $strategy = $this->runtime->guessStrategy();
            $this->taskFactory = new TaskFactory($this->runtime);

            if (!$this->runtime->getEnvOption('releases', false)) {
                throw new RuntimeException('Releases are not enabled', ExitCode::RELEASES_DISABLED);
            }

            $this->checkTasks($strategy);
            $this->acquireLock();

            $releaseToRollback = Value::nullableString($input->getArgument('release'));
            $releaseToRollback = $releaseToRollback === null ? null : trim($releaseToRollback);
            if ($releaseToRollback !== null && !ctype_digit($releaseToRollback)) {
                throw new RuntimeException(
                    sprintf('"%s" is not a release ID', $releaseToRollback),
                    ExitCode::RELEASE_NOT_AVAILABLE
                );
            }

            if ($this->dryRun && $releaseToRollback === null) {
                throw new RuntimeException('A release ID is required with --dry-run', ExitCode::RELEASE_ID_REQUIRED);
            }

            $releaseToRollback ??= $this->findPreviousRelease();
            if (!$this->dryRun && $this->checkReleaseAvailability($releaseToRollback) === false) {
                throw new RuntimeException(
                    sprintf(
                        'Release "%s" is not available on all hosts, or never went live on one of them',
                        $releaseToRollback
                    ),
                    ExitCode::RELEASE_NOT_AVAILABLE
                );
            }

            $this->runtime->setReleaseId($releaseToRollback)->setRollback(true);

            $output->writeln(sprintf('    Environment: <fg=green>%s</>', $this->runtime->getEnvironment()));
            $this->log(sprintf('Environment: %s', $this->runtime->getEnvironment()));

            $output->writeln(sprintf('    Rollback to Release Id: <fg=green>%s</>', $this->runtime->getReleaseId()));
            $this->log(sprintf('Release ID: %s', $this->runtime->getReleaseId()));

            if ($this->runtime->getConfigOption('log_file', false)) {
                $output->writeln(sprintf('    Logfile: <fg=green>%s</>', $this->runtime->getConfigString('log_file')));
            }

            $output->writeln(sprintf('    Strategy: <fg=green>%s</>', $strategy->getName()));

            $output->writeln('');
            $this->runDeployment($output, $strategy);
            $rolledBack = true;
        } catch (RuntimeException $exception) {
            $output->writeln(sprintf('<error>%s</error>', $this->getFailureMessage($exception)));
            $this->statusCode = $this->runtime->getInterruption()->isRequested()
                ? ExitCode::INTERRUPTED
                : $this->getExitCode($exception);
        } finally {
            $this->runtime->getInterruption()->beginCleanup();
            try {
                if (!$rolledBack && !$this->dryRun) {
                    $this->recoverHosts($output);
                }
            } finally {
                $this->releaseLock();
                $this->finishDryRun($output);
            }
        }

        $this->writeFinished($output, $startedAt);

        return intval($this->statusCode);
    }

    /**
     * The release just before the current one, which must be the same on every host
     *
     * @throws RuntimeException
     */
    protected function findPreviousRelease(): string
    {
        $previousReleases = [];
        foreach ($this->runtime->getHosts() as $host) {
            $this->runtime->setWorkingHost($host);
            try {
                $previousReleases[$host] = $this->findPreviousReleaseOnHost($host);
            } finally {
                $this->runtime->setWorkingHost(null);
            }
        }

        if (count($previousReleases) === 0) {
            throw new RuntimeException('No hosts defined', ExitCode::NO_COMMON_PREVIOUS_RELEASE);
        }

        if (count(array_unique($previousReleases)) > 1) {
            $details = array_map(
                fn (string $host, string $release): string => sprintf('%s: %s', $host, $release),
                array_keys($previousReleases),
                $previousReleases
            );
            throw new RuntimeException(sprintf(
                'The previous release is not the same on all hosts (%s), give the release ID to rollback to',
                implode(', ', $details)
            ), ExitCode::NO_COMMON_PREVIOUS_RELEASE);
        }

        return strval(reset($previousReleases));
    }

    /**
     * @throws RuntimeException
     */
    private function findPreviousReleaseOnHost(string $host): string
    {
        $hostPath = $this->runtime->getHostPath();
        $symlink = $this->runtime->getEnvString('symlink', 'current');

        $cmdCurrent = sprintf('readlink -f %s', Shell::arg($hostPath . '/' . $symlink));
        $process = $this->runtime->runRemoteCommand($cmdCurrent, false);
        $current = basename(trim($process->getOutput()));
        // The symlink may be missing or point elsewhere (maintenance page...): nothing is "previous" then
        if (!$process->isSuccessful() || preg_match('/^\d{14}$/', $current) !== 1) {
            throw new RuntimeException(
                sprintf('Unable to read the current release on host "%s"', $host),
                ExitCode::CURRENT_RELEASE_UNREADABLE
            );
        }

        $process = $this->runtime->runRemoteCommand(sprintf('ls -1 %s', Shell::arg($hostPath . '/releases')), false);
        if (!$process->isSuccessful()) {
            throw new RuntimeException(
                sprintf('Unable to retrieve releases from host "%s"', $host),
                ExitCode::RELEASES_UNREADABLE
            );
        }

        $entries = explode("\n", trim($process->getOutput()));
        $older = array_filter(
            $entries,
            fn (string $release): bool => preg_match('/^\d{14}$/', $release) === 1
                && $release < $current
                && !in_array($release . Runtime::INCOMPLETE_SUFFIX, $entries, true)
        );
        if (count($older) === 0) {
            throw new RuntimeException(
                sprintf('No release before the current one on host "%s"', $host),
                ExitCode::NO_PREVIOUS_RELEASE
            );
        }

        return max($older);
    }

    /**
     * Check if the provided Release ID is available, and was live once, in all hosts
     */
    protected function checkReleaseAvailability(string $releaseToRollback): bool
    {
        $hosts = $this->runtime->getHosts();
        $hostPath = $this->runtime->getHostPath();

        $availableInHosts = 0;
        foreach ($hosts as $host) {
            $releases = [];
            $this->runtime->setWorkingHost($host);

            // Get List of Releases
            $cmdListReleases = sprintf('ls -1 %s', Shell::arg($hostPath . '/releases'));

            /** @var Process $process */
            $process = $this->runtime->runRemoteCommand($cmdListReleases, false);
            if ($process->isSuccessful()) {
                $releases = explode("\n", trim($process->getOutput()));
                rsort($releases);
            }

            if (
                in_array($releaseToRollback, $releases, true)
                && !in_array($releaseToRollback . Runtime::INCOMPLETE_SUFFIX, $releases, true)
            ) {
                $availableInHosts++;
            }

            $this->runtime->setWorkingHost(null);
        }

        if ($availableInHosts === count($hosts)) {
            return (bool) $releaseToRollback;
        }

        return false;
    }
}
