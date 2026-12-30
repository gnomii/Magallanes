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

namespace Hermod\Command\BuiltIn;

use Symfony\Component\Console\Attribute\AsCommand;
use Hermod\ExitCode;
use Hermod\Hermod;
use Hermod\Utils;
use Hermod\Runtime\Value;
use Hermod\Runtime\Shell;
use Hermod\Deploy\HostLock;
use Hermod\Runtime\CommandRunner\DryRunCommandRunner;
use Hermod\Deploy\Strategy\StrategyInterface;
use Hermod\Runtime\Exception\RuntimeException;
use Hermod\Runtime\Runtime;
use Hermod\Task\ExecuteOnRollbackInterface;
use Hermod\Task\AbstractTask;
use Hermod\Task\Exception\ErrorException;
use Hermod\Task\Exception\SkipException;
use Hermod\Task\TaskFactory;
use Hermod\Task\BuiltIn\Deploy\ReleaseTask;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\SignalRegistry\SignalRegistry;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Hermod\Command\AbstractCommand;

/**
 * The Deployment Command
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
#[AsCommand(name: 'deploy', description: 'Deploy code to hosts')]
class DeployCommand extends AbstractCommand implements SignalableCommandInterface
{
    private ?OutputInterface $output = null;

    protected TaskFactory $taskFactory;

    protected ?HostLock $hostLock = null;

    protected bool $dryRun = false;

    /** @var array<string, string> Target of the release symlink of each host before the switch */
    protected array $previousReleases = [];

    /** @var array<string, string[]> Hosts on which each stage started */
    protected array $startedHosts = [];

    /**
     * Configure the Command
     */
    protected function configure(): void
    {
        $this
            ->addArgument('environment', InputArgument::REQUIRED, 'Name of the environment to deploy to.')
            ->addOption(
                'branch',
                null,
                InputOption::VALUE_REQUIRED,
                'Force to switch to a branch other than the one defined.',
                false
            )
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print the commands without running them.')
            ->addOption(
                'tag',
                null,
                InputOption::VALUE_REQUIRED,
                'Deploys a specific tag.',
                false
            );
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

        $deployed = false;
        $this->enableDryRun($input, $output);
        try {
            $this->runtime->setEnvironment(Value::string($input->getArgument('environment')));
            $this->checkHostPath();

            $strategy = $this->runtime->guessStrategy();
            $this->taskFactory = new TaskFactory($this->runtime);

            $output->writeln(sprintf('    Environment: <fg=green>%s</>', $this->runtime->getEnvironment()));
            $this->log(sprintf('Environment: %s', $this->runtime->getEnvironment()));

            if ($this->runtime->getEnvOption('releases', false)) {
                $this->runtime->generateReleaseId();
                $output->writeln(sprintf('    Release ID: <fg=green>%s</>', $this->runtime->getReleaseId()));
                $this->log(sprintf('Release ID: %s', $this->runtime->getReleaseId()));
            }

            if ($this->runtime->getConfigOption('log_file', false)) {
                $output->writeln(sprintf('    Logfile: <fg=green>%s</>', $this->runtime->getConfigString('log_file')));
            }

            $output->writeln(sprintf('    Strategy: <fg=green>%s</>', $strategy->getName()));

            if (($input->getOption('branch') !== false) && ($input->getOption('tag') !== false)) {
                throw new RuntimeException('Branch and Tag options are mutually exclusive.');
            }

            if ($input->getOption('branch') !== false) {
                $this->runtime->setEnvOption('branch', $this->getReference($input, 'branch'));
                // The option typed wins over the configured tag
                $this->runtime->setEnvOption('tag', false);
            }

            if ($input->getOption('tag') !== false) {
                $this->runtime->setEnvOption('branch', false);
                $this->runtime->setEnvOption('tag', $this->getReference($input, 'tag'));
                $output->writeln(sprintf('    Tag: <fg=green>%s</>', $this->runtime->getEnvString('tag')));
            }

            if ($this->runtime->getEnvOption('branch', false)) {
                $output->writeln(sprintf('    Branch: <fg=green>%s</>', $this->runtime->getEnvString('branch')));
            }


            $output->writeln('');
            $this->checkTasks($strategy);
            $this->preloadClasses();
            $this->acquireLock();
            $this->runDeployment($output, $strategy);
            $deployed = true;
        } catch (RuntimeException $exception) {
            $output->writeln('');
            $output->writeln(sprintf('<error>%s</error>', $this->getFailureMessage($exception)));
            $output->writeln('');
            $this->statusCode = ExitCode::DEPLOY_FAILED;
        } finally {
            $this->runtime->getInterruption()->beginCleanup();
            try {
                if (!$deployed && !$this->dryRun) {
                    try {
                        $this->recoverHosts($output);
                    } finally {
                        $this->restoreLocalState($output);
                    }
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
     * The last line, with the time the command took. A dry run did nothing worth measuring
     */
    protected function writeFinished(OutputInterface $output, int|float $startedAt): void
    {
        if ($this->dryRun) {
            $output->writeln('Finished <fg=blue>Hermod</>');
            return;
        }

        $duration = (new Utils())->getDuration((hrtime(true) - $startedAt) / 1e9);
        $output->writeln(sprintf('Finished <fg=blue>Hermod</> in <fg=green>%s</>', $duration));
        $this->log(sprintf('Finished in %s', $duration));
    }

    /**
     * @return list<int>
     */
    public function getSubscribedSignals(): array
    {
        // Without the pcntl extension (Windows), Ctrl-C stops hermod at once and leaves the hosts locked
        return SignalRegistry::isSupported() ? [SIGINT, SIGTERM, SIGHUP] : [];
    }

    /**
     * Never exits by itself: the command goes on until its own cleanup is done
     */
    public function handleSignal(int $signal, int|false $previousExitCode = 0): false
    {
        $this->log(sprintf('Signal %d received', $signal));
        $message = $this->runtime->getInterruption()->request($signal !== SIGINT);
        $this->output?->writeln(['', sprintf('    <fg=yellow>%s</>', $message)]);

        return false;
    }

    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        parent::initialize($input, $output);

        $this->output = $output;
        if (SignalRegistry::isSupported() && pcntl_signal_get_handler(SIGINT) !== SIG_DFL) {
            $this->runtime->getInterruption()->watch();
        }
    }

    protected function getFailureMessage(RuntimeException $exception): string
    {
        return $this->runtime->getInterruption()->isRequested()
            ? 'Interrupted before the end.'
            : $exception->getMessage();
    }

    /**
     * The branch or tag typed. An empty one, such as an unset variable of a CI, would deploy the current checkout
     *
     * @throws RuntimeException
     */
    private function getReference(InputInterface $input, string $option): string
    {
        $reference = trim(Value::string($input->getOption($option)));
        if ($reference === '') {
            throw new RuntimeException(sprintf('The option "--%s" is empty.', $option));
        }

        return $reference;
    }

    /**
     * A misspelled task must not be found out halfway, maybe with the release already live
     *
     * @throws RuntimeException
     */
    protected function checkTasks(StrategyInterface $strategy): void
    {
        $stages = [
            Runtime::PRE_DEPLOY => $strategy->getPreDeployTasks(...),
            Runtime::ON_DEPLOY => $strategy->getOnDeployTasks(...),
            Runtime::ON_RELEASE => $strategy->getOnReleaseTasks(...),
            Runtime::POST_RELEASE => $strategy->getPostReleaseTasks(...),
            Runtime::POST_DEPLOY => $strategy->getPostDeployTasks(...),
        ];
        if ($this->runtime->getHosts() === []) {
            // These stages will not run
            unset($stages[Runtime::ON_DEPLOY], $stages[Runtime::ON_RELEASE], $stages[Runtime::POST_RELEASE]);
        }

        $unknown = [];
        foreach ($stages as $stage => $getTasks) {
            $this->runtime->setStage($stage);
            foreach (array_filter($getTasks(), $this->taskFactory->isUnknown(...)) as $task) {
                $unknown[] = sprintf('"%s"', is_array($task) ? strval(array_key_first($task)) : $task);
            }
        }
        $this->runtime->setStage(Runtime::PRE_DEPLOY);

        if ($unknown !== []) {
            throw new RuntimeException(sprintf('Invalid task name %s', implode(', ', array_unique($unknown))));
        }
    }

    /**
     * Loads now the classes used later on: "composer install --no-dev" in the project may remove Hermod itself
     */
    private function preloadClasses(): void
    {
        $source = dirname(__DIR__, 2);
        foreach ((new Finder())->files()->in($source)->name('*.php') as $file) {
            // Loads interfaces and traits as well
            class_exists('Hermod\\' . str_replace('/', '\\', substr($file->getRelativePathname(), 0, -4)));
        }

        class_exists(ConsoleTerminateEvent::class);
        class_exists(ProcessTimedOutException::class);
        class_exists(ProcessSignaledException::class);
    }

    /**
     * Run the Deployment Process
     *
     * @throws RuntimeException
     */
    protected function runDeployment(OutputInterface $output, StrategyInterface $strategy): void
    {
        // Run "Pre Deploy" Tasks
        $this->runtime->setStage(Runtime::PRE_DEPLOY);
        if (!$this->runTasks($output, $strategy->getPreDeployTasks())) {
            throw $this->getException();
        }

        // Run "On Deploy" Tasks
        $this->runtime->setStage(Runtime::ON_DEPLOY);
        $this->runOnHosts($output, $strategy->getOnDeployTasks());

        // Run "On Release" Tasks
        $this->runtime->setStage(Runtime::ON_RELEASE);
        $this->recordPreviousReleases();
        $this->runOnHosts($output, $strategy->getOnReleaseTasks());

        // Run "Post Release" Tasks
        $this->runtime->setStage(Runtime::POST_RELEASE);
        $this->runOnHosts($output, $strategy->getPostReleaseTasks());

        // Run "Post Deploy" Tasks
        $this->runtime->setStage(Runtime::POST_DEPLOY);
        if (!$this->runTasks($output, $strategy->getPostDeployTasks())) {
            throw $this->getException();
        }
    }

    /**
     * @param list<string|array<mixed>> $tasks
     */
    protected function runOnHosts(OutputInterface $output, array $tasks): void
    {
        $hosts = $this->runtime->getHosts();
        if (count($hosts) === 0) {
            $output->writeln(sprintf('    No hosts defined, skipping %s tasks', $this->getStageName()));
            $output->writeln('');
            return;
        }

        foreach ($hosts as $host) {
            $this->startedHosts[strval($this->runtime->getStage())][] = $host;
            $this->runtime->setWorkingHost($host);
            if (!$this->runTasks($output, $tasks)) {
                $this->runtime->setWorkingHost(null);
                throw $this->getException();
            }
            $this->runtime->setWorkingHost(null);
        }
    }

    /**
     * Runs all the tasks
     *
     * @param list<string|array<mixed>> $tasks
     * @throws RuntimeException
     */
    protected function runTasks(OutputInterface $output, array $tasks): bool
    {
        if (count($tasks) == 0) {
            $output->writeln(
                sprintf('    No tasks defined for <fg=black;options=bold>%s</> stage', $this->getStageName())
            );
            $output->writeln('');
            return true;
        }

        if ($this->runtime->getHostName() !== null) {
            $output->writeln(
                sprintf(
                    '    Starting <fg=black;options=bold>%s</> tasks on host <fg=black;options=bold>%s</>:',
                    $this->getStageName(),
                    $this->runtime->getHostName()
                )
            );
        } else {
            $output->writeln(sprintf('    Starting <fg=black;options=bold>%s</> tasks:', $this->getStageName()));
        }

        $totalTasks = count($tasks);
        $succeededTasks = 0;
        $failed = false;

        foreach ($tasks as $taskName) {
            if ($this->runtime->getInterruption()->isRequested()) {
                break;
            }

            $task = $this->taskFactory->get($taskName);
            // With -v or --dry-run the commands are printed under the task, its status goes on a line of its own
            $listsCommands = $this->dryRun || $output->isVerbose();
            $status = $listsCommands ? '        ... ' : '';
            $running = sprintf('        Running <fg=magenta>%s</> ... ', $task->getDescription());
            $listsCommands ? $output->writeln(rtrim($running)) : $output->write($running);
            $this->log(sprintf('Running task %s (%s)', $task->getDescription(), $task->getName()));

            if ($this->runtime->inRollback() && !$task instanceof ExecuteOnRollbackInterface) {
                $succeededTasks++;
                $output->writeln($status . '<fg=yellow>SKIPPED</>');
                $this->log(
                    sprintf(
                        'Task %s (%s) finished with SKIPPED, it was in a Rollback',
                        $task->getDescription(),
                        $task->getName()
                    )
                );
            } else {
                try {
                    if ($this->executeTask($task)) {
                        $succeededTasks++;
                        $output->writeln($status . '<fg=green>OK</>');
                        $this->log(
                            sprintf('Task %s (%s) finished with OK', $task->getDescription(), $task->getName())
                        );
                    } else {
                        $output->writeln($status . '<fg=red>FAIL</>');
                        $failed = true;
                        $this->log(
                            sprintf('Task %s (%s) finished with FAIL', $task->getDescription(), $task->getName())
                        );
                    }
                } catch (SkipException $exception) {
                    $succeededTasks++;
                    $output->writeln($status . '<fg=yellow>SKIPPED</>');
                    $this->log(
                        sprintf(
                            'Task %s (%s) finished with SKIPPED, thrown SkipException',
                            $task->getDescription(),
                            $task->getName()
                        )
                    );
                } catch (ErrorException $exception) {
                    $output->writeln($status . sprintf('<fg=red>ERROR</> [%s]', $exception->getTrimmedMessage()));
                    $failed = true;
                    $this->log(
                        sprintf(
                            'Task %s (%s) finished with FAIL, with Error "%s"',
                            $task->getDescription(),
                            $task->getName(),
                            $exception->getMessage()
                        )
                    );
                }
            }

            // The first failing task stops the stage
            if ($failed) {
                break;
            }
        }

        $alertColor = 'red';
        if ($succeededTasks == $totalTasks) {
            $alertColor = 'green';
        }

        $output->writeln(
            sprintf(
                '    Finished <fg=%s>%d/%d</> tasks for <fg=black;options=bold>%s</>.',
                $alertColor,
                $succeededTasks,
                $totalTasks,
                $this->getStageName()
            )
        );
        $output->writeln('');

        return ($succeededTasks == $totalTasks);
    }

    private function executeTask(AbstractTask $task): bool
    {
        $this->runtime->getInterruption()->setInTask(true);
        try {
            return $task->execute();
        } finally {
            $this->runtime->getInterruption()->setInTask(false);
        }
    }

    /**
     * Reads where the release symlink of each host points to, before switching it.
     * A host without symlink is a first deployment; a host that cannot answer stops the deployment,
     * since there would be no way back.
     *
     * @throws RuntimeException
     */
    protected function recordPreviousReleases(): void
    {
        $this->previousReleases = [];
        if ($this->dryRun || !$this->runtime->getEnvOption('releases', false)) {
            return;
        }

        foreach ($this->runtime->getHosts() as $host) {
            $this->runtime->setWorkingHost($host);
            $symlink = $this->runtime->getEnvString('symlink', 'current');
            $process = $this->runtime->runRemoteCommand(
                Shell::script(sprintf(
                    'if [ -L %1$s ]; then echo "hermod-current:$(readlink %1$s)"; else echo hermod-current:; fi',
                    Shell::arg($this->runtime->getHostPath() . '/' . $symlink)
                )),
                false
            );
            $this->runtime->setWorkingHost(null);
            // The shell of the host may print some text before it, even on the same line
            $answered = preg_match('/hermod-current:(.*)$/m', $process->getOutput(), $match) === 1;
            if (!$process->isSuccessful() || !$answered) {
                throw new RuntimeException(
                    sprintf('Unable to read the current release on host "%s"', $host),
                    ExitCode::CURRENT_RELEASE_UNREADABLE
                );
            }

            $target = trim($match[1]);
            if ($target !== '') {
                $this->previousReleases[$host] = $target;
            }
        }
    }

    /**
     * After a failure, puts back the previous release on the hosts already switched
     * and removes the incomplete release from the hosts it was copied to
     */
    protected function recoverHosts(OutputInterface $output): void
    {
        if (!$this->runtime->getEnvOption('releases', false)) {
            return;
        }

        $stage = $this->runtime->getStage();
        $switchedHosts = $stage === Runtime::ON_RELEASE ? $this->startedHosts[Runtime::ON_RELEASE] ?? [] : [];
        // A rollback targets an existing release: it is never removed
        $releaseIncomplete = in_array($stage, [Runtime::ON_DEPLOY, Runtime::ON_RELEASE], true);
        $copiedHosts = $releaseIncomplete && !$this->runtime->inRollback()
            ? $this->startedHosts[Runtime::ON_DEPLOY] ?? []
            : [];

        if (count($switchedHosts) === 0 && count($copiedHosts) === 0) {
            return;
        }

        $output->writeln('    Recovering hosts after the failure:');
        foreach ($switchedHosts as $host) {
            if (!array_key_exists($host, $this->previousReleases)) {
                $output->writeln(sprintf('        %s: no previous release to go back to', $host));
                continue;
            }

            $this->runtime->setWorkingHost($host);
            // Better the new release than a link to nowhere
            $cmdSwitch = Shell::script(
                ReleaseTask::buildSwitchCommand($this->runtime, $this->previousReleases[$host], true)
            );
            $switched = $this->runtime->runRemoteCommand($cmdSwitch, false, $this->runtime->getTimeout('release'))
                ->isSuccessful();
            $output->writeln(sprintf(
                '        %s: %s %s',
                $host,
                $switched ? 'back to' : '<fg=red>FAILED to go back to</>',
                $this->previousReleases[$host]
            ));
        }

        foreach ($copiedHosts as $host) {
            $this->runtime->setWorkingHost($host);
            $releaseId = strval($this->runtime->getReleaseId());
            $hostPath = $this->runtime->getHostPath();
            $releaseDir = Shell::arg($hostPath . '/releases/' . $releaseId);
            // Checked by the host itself: going back may have failed, a live release must stay
            // The marker stays: a command that is still running there may create the folder again
            $removed = $this->runtime->runRemoteCommand(Shell::script(sprintf(
                '[ ! %s -ef %s ] && { touch %s; rm -rf %s %s; }',
                Shell::arg($hostPath . '/' . $this->runtime->getEnvString('symlink', 'current')),
                $releaseDir,
                Shell::arg($hostPath . '/' . $this->runtime->getIncompleteMarker($releaseId)),
                $releaseDir,
                Shell::arg($hostPath . '/' . $this->runtime->getReleaseInfoFile($releaseId))
            )), false)->isSuccessful();
            if (!$removed) {
                $output->writeln(sprintf(
                    '        %s: the new release was left in place, it is still live or could not be removed',
                    $host
                ));
            }
        }

        $this->runtime->setWorkingHost(null);
        $output->writeln('');
    }

    /**
     * With --dry-run, commands are printed instead of being run
     */
    protected function enableDryRun(InputInterface $input, OutputInterface $output): void
    {
        $this->dryRun = (bool) $input->getOption('dry-run');
        $this->runtime->setDryRun($this->dryRun);
        if ($this->dryRun) {
            $this->runtime->setCommandRunner(new DryRunCommandRunner($output));
        }
    }

    protected function finishDryRun(OutputInterface $output): void
    {
        if (!$this->dryRun) {
            return;
        }

        // The archive name was reserved as a real temporary file, nothing was written to it
        $tarLocal = $this->runtime->getVar('tar_local');
        if ($tarLocal !== null && is_file($tarLocal) && filesize($tarLocal) === 0) {
            unlink($tarLocal);
        }

        $output->writeln('    <fg=cyan>Dry run: no command was executed.</>');
        $output->writeln('');
    }

    /**
     * Locks the hosts of the environment for the duration of the command
     *
     * @throws RuntimeException if a host is already locked
     */
    protected function acquireLock(): void
    {
        if ($this->dryRun) {
            return;
        }

        $this->hostLock = new HostLock($this->runtime);
        $this->hostLock->acquire();
    }

    protected function releaseLock(): void
    {
        $failed = $this->hostLock?->release() ?? [];
        $this->hostLock = null;
        if ($failed !== []) {
            $this->output?->writeln([sprintf(
                '    <fg=red>Unable to unlock host(s): %s.</>'
                    . ' Run "hermod deploy:unlock %s" before the next deployment.',
                implode(', ', $failed),
                $this->runtime->getEnvironment()
            ), '']);
        }
    }

    /**
     * After a failed deployment, undo what the Post Deploy stage would have undone:
     * remove the local tarball and checkout the branch the working copy was on
     */
    protected function restoreLocalState(OutputInterface $output): void
    {
        $tarLocal = $this->runtime->getVar('tar_local');
        $revertBranch = $this->runtime->getVar('git_revert_branch');
        if (!$tarLocal && !$revertBranch) {
            return;
        }

        $output->writeln('    Restoring local state after the failure');
        if ($tarLocal) {
            $this->runtime->runLocalCommand(sprintf('rm -f %s', Shell::arg($tarLocal)));
        }

        if ($revertBranch) {
            $gitPath = $this->runtime->getVar('git_path', 'git');
            $cmdCheckout = sprintf('%s checkout %s', $gitPath, Shell::arg($revertBranch));
            if (!$this->runtime->runLocalCommand($cmdCheckout)->isSuccessful()) {
                $output->writeln([
                    sprintf(
                        '    <fg=red>Unable to go back to "%s".</> The next deployment may send the wrong code,',
                        OutputFormatter::escape($revertBranch)
                    ),
                    sprintf('    run this command before it: %s', OutputFormatter::escape($cmdCheckout)),
                ]);
            }
        }
        $output->writeln('');
    }

    /**
     * Exception for halting the the current process
     */
    protected function getException(): RuntimeException
    {
        return new RuntimeException(
            sprintf('Stage "%s" did not finished successfully, halting command.', $this->getStageName()),
            50
        );
    }
}
