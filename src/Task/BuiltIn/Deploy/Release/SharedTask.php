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

namespace Hermod\Task\BuiltIn\Deploy\Release;

use Hermod\ExitCode;
use Hermod\Runtime\Value;
use Hermod\Runtime\Shell;
use Hermod\Task\AbstractTask;
use Hermod\Task\Exception\ErrorException;
use Hermod\Task\Exception\SkipException;

/**
 * Links the shared directories and files of the "shared" option into the new release.
 * On first use, a shared entry is initialized with what the release contains (or created empty);
 * after that, the version in "shared/" always wins.
 * An entry that is, or is inside, a symbolic link of the release is refused: it would be read and deleted
 * through that link.
 */
class SharedTask extends AbstractTask
{
    public function getName(): string
    {
        return 'deploy/release/shared';
    }

    public function getDescription(): string
    {
        return '[Release] Linking shared files and directories';
    }

    public function execute(): bool
    {
        if (!$this->runtime->getEnvOption('releases', false)) {
            throw new ErrorException(
                'This task is only available with releases enabled',
                ExitCode::TASK_REQUIRES_RELEASES
            );
        }

        $entries = $this->getEntries();
        if (count($entries) === 0) {
            throw new SkipException();
        }

        $checks = [];
        $links = [];
        foreach ($entries as $index => [$path, $isDirectory]) {
            $check = $this->buildSymlinkCheck($path, $index);
            $checks[] = $check;
            // Checked again right before it is linked: for a host ignoring the case, "var/log/app" is inside a
            // "var/Log" that was just linked, and its data would be deleted through that link
            $links[] = $check . ' && ' . $this->buildLinkCommand($path, $isDirectory);
        }

        // One command for all: a connection per entry would be slow.
        // The first use may move the data to another disk: each entry has the time of an extraction
        $process = $this->runtime->runRemoteCommand(
            Shell::script(sprintf(
                'cd %s && %s',
                Shell::arg($this->runtime->getHostPath()),
                implode(' && ', [...$checks, ...$links])
            )),
            false,
            $this->runtime->getTimeout('extract') * count($entries)
        );
        if ($process->isSuccessful()) {
            return true;
        }

        // The shell of the host may print some text before it, even on the same line
        if (preg_match('/symlink (\d+)\s*$/m', $process->getOutput(), $match) === 1) {
            throw new ErrorException(sprintf(
                '"%s" is a symbolic link, or inside one, in the release',
                $entries[intval($match[1])][0] ?? ''
            ));
        }

        return false;
    }

    /**
     * @return array<int, array{string, bool}> Paths relative to the release, and whether each one is a directory
     */
    private function getEntries(): array
    {
        $shared = Value::map($this->runtime->getEnvOption('shared'));

        $entries = [];
        foreach (['dirs' => true, 'files' => false] as $key => $isDirectory) {
            foreach (Value::stringList($shared[$key] ?? null) as $path) {
                // Listed twice, an entry would be found already linked
                $entries[rtrim($path, '/')] ??= [rtrim($path, '/'), $isDirectory];
            }
        }

        return array_values($entries);
    }

    /**
     * Command ending the script, after printing the index of the entry, when a level of the path is a symbolic
     * link in the release. Run from the host path.
     * The entry itself may already be linked to the shared one, by another host with the same path.
     */
    private function buildSymlinkCheck(string $path, int $index): string
    {
        $level = 'releases/' . $this->runtime->getReleaseId();
        $entry = Shell::arg($level . '/' . $path);
        $shared = Shell::arg('shared/' . $path);

        // "&&" and "||" have the same precedence in a shell: the entry has to come first
        $test = sprintf('[ -L %1$s ] && [ ! %1$s -ef %2$s ]', $entry, $shared);
        foreach (array_slice(explode('/', $path), 0, -1) as $segment) {
            $level .= '/' . $segment;
            $test .= sprintf(' || [ -L %s ]', Shell::arg($level));
        }

        return sprintf('if %s; then echo symlink %d; exit 1; fi', $test, $index);
    }

    /**
     * Command linking an entry, run from the host path
     */
    private function buildLinkCommand(string $path, bool $isDirectory): string
    {
        $release = 'releases/' . $this->runtime->getReleaseId();
        $parent = dirname($path) === '.' ? '' : '/' . dirname($path);
        $sharedPath = 'shared/' . $path;
        $releasePath = $release . '/' . $path;

        // The link sits in the release: go up to the host path, then down to shared/
        $target = str_repeat('../', substr_count($path, '/') + 2) . $sharedPath;

        // Moved aside then renamed: an interrupted first copy never passes for the shared data
        return sprintf(
            'if [ ! -e %1$s ]; then mkdir -p %2$s'
                . ' && if [ -e %3$s ]; then rm -rf %7$s && mv %3$s %7$s && mv %7$s %1$s; else %4$s %1$s; fi; fi'
                . ' && rm -rf %3$s && mkdir -p %5$s && ln -s %6$s %3$s'
                // "releases" may itself be a link to another disk, where "../" leads elsewhere
                . ' && { [ %3$s -ef %1$s ] || ln -sfn "$(pwd -P)"/%1$s %3$s; }',
            Shell::arg($sharedPath),
            Shell::arg('shared' . $parent),
            Shell::arg($releasePath),
            $isDirectory ? 'mkdir -p' : 'touch',
            Shell::arg($release . $parent),
            Shell::arg($target),
            // Former name of Hermod, kept to clean up what an older version left
            Shell::arg($sharedPath . '.mage.tmp')
        );
    }
}
