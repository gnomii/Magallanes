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

namespace Hermod\Deploy;

use Hermod\Runtime\Exception\RuntimeException;
use Hermod\Runtime\Runtime;
use Hermod\Runtime\Shell;
use Hermod\Task\TaskFactory;

/**
 * Looks for what would make a deployment fail, on this machine and on the hosts, without changing anything
 */
final class Preflight
{
    private const REMOTE_STAGES = [Runtime::ON_DEPLOY, Runtime::ON_RELEASE, Runtime::POST_RELEASE];

    private const TIMEOUT = 30;

    /** @var string[] */
    private array $localTools = [];

    /** @var string[] */
    private array $hostTools = [];

    public function __construct(private Runtime $runtime)
    {
    }

    /**
     * Checks the tasks and the programs of this machine. To be called before checking the hosts
     *
     * @return string[] The problems found
     */
    public function checkLocal(): array
    {
        $problems = $this->loadTasks();
        foreach ($this->localTools as $tool) {
            $command = $this->runtime->isWindows() ? 'where ' : 'command -v ';
            if (!$this->runtime->runLocalCommand($command . Shell::arg($tool), self::TIMEOUT)->isSuccessful()) {
                $problems[] = sprintf('"%s" is not installed', $tool);
            }
        }

        return $problems;
    }

    /**
     * @return string[] The problems found
     */
    public function checkHost(string $host): array
    {
        $this->runtime->setWorkingHost($host);
        try {
            return $this->checkConnection() ?? [...$this->checkCopy(), ...$this->checkContent()];
        } finally {
            $this->runtime->setWorkingHost(null);
        }
    }

    /**
     * Lists the programs used by the tasks of a deployment
     *
     * @return string[] The tasks that do not exist
     */
    private function loadTasks(): array
    {
        try {
            $factory = new TaskFactory($this->runtime);
        } catch (RuntimeException $exception) {
            return [$exception->getMessage()];
        }

        $problems = [];
        $strategy = $this->runtime->guessStrategy();
        $stages = [
            Runtime::PRE_DEPLOY => $strategy->getPreDeployTasks(...),
            Runtime::ON_DEPLOY => $strategy->getOnDeployTasks(...),
            Runtime::ON_RELEASE => $strategy->getOnReleaseTasks(...),
            Runtime::POST_RELEASE => $strategy->getPostReleaseTasks(...),
            Runtime::POST_DEPLOY => $strategy->getPostDeployTasks(...),
        ];
        $local = $this->runtime->getHosts() === [] ? [] : ['ssh'];
        $remote = [];
        foreach ($stages as $stage => $getTasks) {
            $this->runtime->setStage($stage);
            $onHosts = in_array($stage, self::REMOTE_STAGES, true);
            if ($onHosts && $this->runtime->getHosts() === []) {
                // These stages will not run
                continue;
            }

            foreach ($getTasks() as $name) {
                try {
                    $task = $factory->get($name);
                } catch (RuntimeException $exception) {
                    $problems[] = $exception->getMessage();
                    continue;
                }

                $local = array_merge($local, $task->getRequiredLocalTools());
                $onHosts
                    ? $remote = array_merge($remote, $task->getRequiredTools())
                    : $local = array_merge($local, $task->getRequiredTools());
            }
        }

        $this->localTools = $this->getPrograms($local);
        $this->hostTools = $this->getPrograms($remote);

        return array_values(array_unique($problems));
    }

    /**
     * The programs of commands such as "php8.4 -d memory_limit=-1 composer". Those given by a relative path are
     * left out: they come with the project
     *
     * @param string[] $commands
     * @return string[]
     */
    private function getPrograms(array $commands): array
    {
        $programs = array_map(Shell::program(...), $commands);

        return array_values(array_unique(array_filter(
            $programs,
            fn (string $program): bool => $program !== '' && preg_match('#^[^/~]+/#', $program) !== 1
        )));
    }

    /**
     * @return string[]|null The problems that prevent from checking anything else, null when there is none
     */
    private function checkConnection(): ?array
    {
        $process = $this->runtime->runRemoteCommand('echo hermod-check', false, self::TIMEOUT);
        $lines = array_values(array_filter(array_map('trim', explode("\n", $process->getOutput()))));
        $text = $this->firstLine($process->getErrorOutput());
        $reason = $text === '' ? '' : sprintf(' (%s)', $text);
        $timedOut = str_contains($process->getErrorOutput(), 'exceeded the timeout');
        if ($timedOut || $process->getExitCode() === 255) {
            $config = $this->runtime->getSSHConfig();

            return [sprintf(
                '%s, try: ssh -p %d %s@%s%s',
                $timedOut ? sprintf('No answer over SSH after %d seconds', self::TIMEOUT) : 'SSH connection failed',
                $config['port'],
                $this->runtime->getEnvString('user', $this->runtime->getCurrentUser()),
                strval($this->runtime->getHostName()),
                $timedOut ? '' : $reason
            )];
        }

        if (!$process->isSuccessful() || !in_array('hermod-check', $lines, true)) {
            $sudo = $this->runtime->getEnvOption('sudo', false) === true ? ', "sudo" may ask for a password' : '';

            return [sprintf('The host did not run the commands sent over SSH%s%s', $sudo, $reason)];
        }

        if ($lines[0] !== 'hermod-check') {
            // The answers of the host could not be read, such as its current release
            return [sprintf(
                'The shell of the host prints text when it starts ("%s"), remove it for non-interactive sessions',
                $this->firstLine($lines[0])
            )];
        }

        return null;
    }

    /**
     * Rsync copies as the SSH user, even when the commands use sudo
     *
     * @return string[]
     */
    private function checkCopy(): array
    {
        if ($this->runtime->getEnvOption('sudo', false) !== true || $this->runtime->getEnvOption('releases', false)) {
            return [];
        }

        $script = sprintf(
            'd=%s; while [ ! -e "$d" ] && [ "$d" != / ] && [ "$d" != . ]; do d=$(dirname "$d"); done;'
                . ' if [ -d "$d" ] && { [ ! -w "$d" ] || [ ! -x "$d" ]; }; then echo "hermod-write:$d"; fi',
            Shell::arg($this->runtime->getHostPath())
        );
        $process = $this->runtime->runRemoteCommand(Shell::script($script), false, self::TIMEOUT, false);
        if (preg_match('/hermod-write:(.*)$/m', $process->getOutput(), $match) !== 1) {
            return [];
        }

        return [sprintf(
            '"%s" is not writable by "%s", rsync copies the files without sudo',
            $this->firstLine($match[1]),
            $this->runtime->getEnvString('user', $this->runtime->getCurrentUser())
        )];
    }

    /**
     * @return string[]
     */
    private function checkContent(): array
    {
        $process = $this->runtime->runRemoteCommand(Shell::script($this->buildScript()), false, self::TIMEOUT);
        $lines = explode("\n", trim($process->getOutput()));
        if (!$process->isSuccessful() || array_pop($lines) !== 'done') {
            $reason = $this->firstLine($process->getErrorOutput());

            return ['The checks did not finish' . ($reason === '' ? '' : sprintf(' (%s)', $reason))];
        }

        $problems = [];
        foreach ($lines as $line) {
            [$problem, $detail] = explode(' ', trim($line), 2) + ['', ''];
            $detail = $this->firstLine($detail);
            $problems[] = match ($problem) {
                'folder' => sprintf('"%s" is not a folder', $detail),
                'write' => sprintf('"%s" is not writable', $detail),
                'link' => sprintf('"%s" is not a symbolic link, the release could not go live', $detail),
                'mv' => '"mv" supports neither -T nor -h, set "symlink_atomic: false"',
                'lock' => sprintf(
                    'locked by %s, a deployment is running or was killed',
                    preg_replace('/ run-\w+$/D', '', $detail)
                ),
                'tool' => sprintf('"%s" is not installed', $detail),
                default => trim($line),
            };
        }

        return $problems;
    }

    /**
     * Prints a line for each problem, then "done"
     */
    private function buildScript(): string
    {
        $releases = (bool) $this->runtime->getEnvOption('releases', false);
        $hostPath = $this->runtime->getHostPath();

        // Folders not created yet need a parent where to create them
        $folders = [$hostPath];
        if ($releases) {
            $folders[] = $hostPath . '/releases';
            if ($this->runtime->getEnvOption('shared', false)) {
                $folders[] = $hostPath . '/shared';
            }
        }
        $script = [sprintf(
            'for d in %s; do while [ ! -e "$d" ] && [ "$d" != / ] && [ "$d" != . ]; do d=$(dirname "$d"); done;'
                . ' if [ ! -d "$d" ]; then echo "folder $d"; elif [ ! -w "$d" ] || [ ! -x "$d" ]; then'
                . ' echo "write $d"; fi; done | sort -u',
            implode(' ', array_map(Shell::arg(...), $folders))
        )];

        if ($releases) {
            $symlink = $this->runtime->getEnvString('symlink', 'current');
            $script[] = sprintf(
                'if [ -e %1$s ] && [ ! -L %1$s ]; then echo %2$s; fi',
                Shell::arg($hostPath . '/' . $symlink),
                Shell::arg('link ' . $symlink)
            );
            if ($this->runtime->getEnvOption('symlink_atomic', true) !== false) {
                // Tried in a temporary folder, "mv" has no other way to tell
                $script[] = 'if t=$(mktemp -d); then ln -s old "$t/a"; ln -s new "$t/b";'
                    . ' mv -fT "$t/a" "$t/b" >/dev/null 2>&1 || mv -fh "$t/a" "$t/b" >/dev/null 2>&1;'
                    // Not its exit code: the "mv" written in Rust takes -h for a request of help
                    . ' if [ -L "$t/a" ]; then echo mv; fi;'
                    . ' rm -rf "$t"; fi';
            }
        }

        if ((new HostLock($this->runtime))->isEnabled()) {
            $lock = $hostPath . '/' . HostLock::DIRECTORY;
            $script[] = sprintf(
                'if [ -e %s ]; then echo "lock $(cat %s 2>/dev/null || echo unknown)"; fi',
                Shell::arg($lock),
                Shell::arg($lock . '/info')
            );
        }

        foreach ($this->hostTools as $tool) {
            $script[] = sprintf(
                'command -v %s >/dev/null 2>&1 || echo %s',
                Shell::arg($tool),
                Shell::arg('tool ' . $tool)
            );
        }

        return implode('; ', $script) . '; echo done';
    }

    /**
     * Text coming from a host, safe to print
     */
    private function firstLine(string $text): string
    {
        $line = strval(preg_replace('/[\x00-\x1F\x7F]/', '', explode("\n", trim($text))[0]));

        return substr($line, 0, 200);
    }
}
