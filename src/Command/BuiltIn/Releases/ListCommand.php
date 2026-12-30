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
use Hermod\Deploy\ReleaseInfo;
use Hermod\ExitCode;
use Hermod\Runtime\Runtime;
use Hermod\Runtime\Value;
use Hermod\Runtime\Shell;
use Hermod\Utils;
use Hermod\Runtime\Exception\RuntimeException;
use Symfony\Component\Process\Process;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Output\OutputInterface;
use Hermod\Command\AbstractCommand;

/**
 * Command for Listing all Releases
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
#[AsCommand(name: 'releases:list', description: 'List the releases on an environment')]
class ListCommand extends AbstractCommand
{
    /**
     * Configure the Command
     */
    protected function configure(): void
    {
        $this
            ->addArgument('environment', InputArgument::REQUIRED, 'Name of the environment to deploy to');
    }

    /**
     * Execute the Command
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->requireConfig();

        $utils = new Utils();
        $output->writeln('Starting <fg=blue>Hermod</>');
        $output->writeln('');

        try {
            $this->runtime->setEnvironment(Value::string($input->getArgument('environment')));

            if (!$this->runtime->getEnvOption('releases', false)) {
                throw new RuntimeException('Releases are not enabled', ExitCode::RELEASES_DISABLED);
            }

            $output->writeln(sprintf('    Environment: <fg=green>%s</>', $this->runtime->getEnvironment()));
            $this->log(sprintf('Environment: %s', $this->runtime->getEnvironment()));

            if ($this->runtime->getConfigOption('log_file', false)) {
                $output->writeln(sprintf('    Logfile: <fg=green>%s</>', $this->runtime->getConfigString('log_file')));
            }

            $output->writeln('');

            $hosts = $this->runtime->getHosts();
            if (count($hosts) === 0) {
                $output->writeln('No hosts defined');
                $output->writeln('');
            } else {
                $hostPath = $this->runtime->getHostPath();

                foreach ($hosts as $host) {
                    $this->runtime->setWorkingHost($host);

                    // Get List of Releases
                    $cmdListReleases = sprintf('ls -1 %s', Shell::arg($hostPath . '/releases'));

                    /** @var Process $process */
                    $process = $this->runtime->runRemoteCommand($cmdListReleases, false);
                    if (!$process->isSuccessful()) {
                        throw new RuntimeException(
                            sprintf('Unable to retrieve releases from host "%s"', $host),
                            ExitCode::RELEASES_UNREADABLE
                        );
                    }

                    $releases = [];
                    $entries = explode("\n", trim($process->getOutput()));
                    if (trim($process->getOutput()) != '') {
                        // Only release folders (YmdHis) are listed, anything else is ignored
                        $releases = array_filter(
                            $entries,
                            fn (string $release): bool => preg_match('/^\d{14}$/', $release) === 1
                        );
                        rsort($releases);
                    }

                    if (count($releases) == 0) {
                        $output->writeln(
                            sprintf('    No releases available on host <fg=black;options=bold>%s</>:', $host)
                        );
                    } else {
                        // Get Current Release
                        $cmdCurrentRelease = sprintf(
                            'readlink -f %s',
                            Shell::arg($hostPath . '/' . $this->runtime->getEnvString('symlink', 'current'))
                        );

                        /** @var Process $process */
                        $process = $this->runtime->runRemoteCommand($cmdCurrentRelease, false);
                        if (!$process->isSuccessful()) {
                            throw new RuntimeException(
                                sprintf('Unable to retrieve current release from host "%s"', $host),
                                ExitCode::CURRENT_RELEASE_UNREADABLE
                            );
                        }

                        $currentReleaseId = explode('/', trim($process->getOutput()));
                        $currentReleaseId = $currentReleaseId[count($currentReleaseId) - 1];

                        $details = $this->getDetails($hostPath, $releases, $entries);

                        $output->writeln(sprintf('    Releases on host <fg=black;options=bold>%s</>:', $host));

                        foreach ($releases as $releaseId) {
                            $releaseDate = $utils->getReleaseDate($releaseId)
                                ->setTimezone($utils->getLocalTimezone());

                            $output->write(sprintf(
                                '        Release ID: <fg=magenta>%s</> - Date: <fg=black;options=bold>%s</> [%s]',
                                $releaseId,
                                $releaseDate->format('Y-m-d H:i:s'),
                                $utils->getTimeDiff($releaseDate)
                            ));

                            if (($details[$releaseId] ?? '') !== '') {
                                $output->write(' - ' . OutputFormatter::escape($details[$releaseId]));
                            }

                            if ($releaseId == $currentReleaseId) {
                                $output->writeln(' <fg=red;options=bold>[current]</>');
                            } elseif (in_array($releaseId . Runtime::INCOMPLETE_SUFFIX, $entries, true)) {
                                $output->writeln(' <fg=yellow>[incomplete]</>');
                            } else {
                                $output->writeln('');
                            }
                        }
                    }

                    $this->runtime->setWorkingHost(null);
                    $output->writeln('');
                }
            }
        } catch (RuntimeException $exception) {
            $output->writeln(sprintf('<error>%s</error>', $exception->getMessage()));
            $this->statusCode = $this->getExitCode($exception);
        }

        $output->writeln('Finished <fg=blue>Hermod</>');

        return intval($this->statusCode);
    }

    /**
     * Where the releases of the working host come from, by release ID. Those deployed by an older version
     * have no such file, and a file that cannot be read does not prevent from listing the releases
     *
     * @param string[] $releases
     * @param string[] $entries
     * @return array<array-key, string>
     */
    private function getDetails(string $hostPath, array $releases, array $entries): array
    {
        $files = [];
        foreach ($releases as $releaseId) {
            if (in_array($releaseId . Runtime::INFO_SUFFIX, $entries, true)) {
                $files[] = Shell::arg($hostPath . '/' . $this->runtime->getReleaseInfoFile($releaseId));
            }
        }

        if ($files === []) {
            return [];
        }

        $process = $this->runtime->runRemoteCommand('cat ' . implode(' ', $files), false);

        return array_map(
            fn (ReleaseInfo $info): string => $info->describe(),
            ReleaseInfo::parse($process->getOutput())
        );
    }
}
