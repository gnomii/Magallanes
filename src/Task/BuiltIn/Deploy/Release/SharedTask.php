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

namespace Mage\Task\BuiltIn\Deploy\Release;

use Mage\ExitCode;
use Mage\Runtime\Value;
use Mage\Runtime\Shell;
use Mage\Task\AbstractTask;
use Mage\Task\Exception\ErrorException;
use Mage\Task\Exception\SkipException;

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

        foreach ($entries as [$path, $isDirectory]) {
            $process = $this->runtime->runRemoteCommand(Shell::script($this->buildSymlinkCheck($path)), false);
            if (!$process->isSuccessful()) {
                return false;
            }
            if (trim($process->getOutput()) !== '') {
                throw new ErrorException(sprintf('"%s" is a symbolic link, or inside one, in the release', $path));
            }

            // The first use may move the data to another disk
            $process = $this->runtime->runRemoteCommand(
                Shell::script($this->buildLinkCommand($path, $isDirectory)),
                false,
                $this->runtime->getTimeout('extract')
            );
            if (!$process->isSuccessful()) {
                return false;
            }
        }

        return true;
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
     * Command printing something when a level of the path is a symbolic link in the release.
     * The entry itself may already be linked to the shared one, by another host with the same path.
     */
    private function buildSymlinkCheck(string $path): string
    {
        $level = $this->runtime->getHostPath() . '/releases/' . $this->runtime->getReleaseId();
        $entry = Shell::arg($level . '/' . $path);
        $shared = Shell::arg($this->runtime->getHostPath() . '/shared/' . $path);

        // "&&" and "||" have the same precedence in a shell: the entry has to come first
        $test = sprintf('[ -L %1$s ] && [ ! %1$s -ef %2$s ]', $entry, $shared);
        foreach (array_slice(explode('/', $path), 0, -1) as $segment) {
            $level .= '/' . $segment;
            $test .= sprintf(' || [ -L %s ]', Shell::arg($level));
        }

        return sprintf('if %s; then echo symlink; fi', $test);
    }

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
            'cd %1$s'
                . ' && if [ ! -e %2$s ]; then mkdir -p %3$s'
                . ' && if [ -e %4$s ]; then rm -rf %8$s && mv %4$s %8$s && mv %8$s %2$s; else %5$s %2$s; fi; fi'
                . ' && rm -rf %4$s && mkdir -p %6$s && ln -s %7$s %4$s'
                // "releases" may itself be a link to another disk, where "../" leads elsewhere
                . ' && { [ %4$s -ef %2$s ] || ln -sfn "$(pwd -P)"/%2$s %4$s; }',
            Shell::arg($this->runtime->getHostPath()),
            Shell::arg($sharedPath),
            Shell::arg('shared' . $parent),
            Shell::arg($releasePath),
            $isDirectory ? 'mkdir -p' : 'touch',
            Shell::arg($release . $parent),
            Shell::arg($target),
            Shell::arg($sharedPath . '.mage.tmp')
        );
    }
}
