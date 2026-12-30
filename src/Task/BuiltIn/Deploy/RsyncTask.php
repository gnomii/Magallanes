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

namespace Hermod\Task\BuiltIn\Deploy;

use Hermod\Deploy\HostLock;
use Hermod\Runtime\Value;
use Hermod\Runtime\Shell;
use Hermod\Task\Exception\ErrorException;
use Symfony\Component\Process\Process;
use Hermod\Task\AbstractTask;

/**
 * Rsync Task - Copy files with Rsync
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class RsyncTask extends AbstractTask
{
    public function getName(): string
    {
        return 'deploy/rsync';
    }

    public function getDescription(): string
    {
        return '[Deploy] Copying files with Rsync';
    }

    public function getRequiredTools(): array
    {
        return ['rsync'];
    }

    public function getRequiredLocalTools(): array
    {
        return ['rsync'];
    }

    public function execute(): bool
    {
        $flags = $this->runtime->getEnvString('rsync', '-avz');
        $sshConfig = $this->runtime->getSSHConfig();
        $user = $this->runtime->getEnvString('user', $this->runtime->getCurrentUser());
        $host = strval($this->runtime->getHostName());
        $targetDir = $this->runtime->getHostPath();

        if ($this->runtime->getEnvOption('releases', false)) {
            throw new ErrorException('Can\'t be used with Releases, use "deploy/tar/copy"');
        }

        $excludes = $this->getExcludes();
        $from = $this->runtime->getEnvString('from', './');
        $cmdRsync = sprintf(
            'rsync -e "ssh -p %d %s" %s %s %s %s',
            $sshConfig['port'],
            $sshConfig['flags'] . $this->runtime->getSharedConnectionFlags(),
            $flags,
            $excludes,
            Shell::arg($from),
            Shell::arg(sprintf('%s@%s:%s', $user, $host, $targetDir))
        );

        /** @var Process $process */
        $process = $this->runtime->runLocalCommand($cmdRsync, $this->runtime->getTimeout('rsync'));
        return $process->isSuccessful();
    }

    /**
     * "./file" is the one at the root of "from". Tar understands it, rsync would never match it and wants "/file"
     */
    private function anchor(string $exclude): string
    {
        if (!str_starts_with($exclude, './') || $exclude === './') {
            return $exclude;
        }

        // Without a trailing slash, the folder itself is copied and the paths start with its name
        $folder = basename($this->runtime->getEnvString('from', './'));
        $prefix = preg_match('#(/|^\.{1,2}|/\.{1,2})$#D', $this->runtime->getEnvString('from', './')) === 1
            ? '/'
            : '/' . $folder . '/';

        return $prefix . substr($exclude, 2);
    }

    protected function getExcludes(): string
    {
        $excludes = Value::stringList($this->runtime->getMergedOption('exclude'));
        // The lock of this deployment is in the target: "--delete" must not remove it
        $excludes = array_merge(
            ['.git', '/' . HostLock::DIRECTORY],
            array_map($this->anchor(...), array_filter($excludes, fn (string $exclude): bool => $exclude !== ''))
        );

        return implode(' ', array_map(fn (string $exclude): string => '--exclude=' . Shell::arg($exclude), $excludes));
    }
}
