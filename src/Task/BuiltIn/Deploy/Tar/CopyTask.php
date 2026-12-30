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

namespace Hermod\Task\BuiltIn\Deploy\Tar;

use Hermod\ExitCode;
use Hermod\Runtime\Shell;
use Hermod\Task\Exception\ErrorException;
use Symfony\Component\Process\Process;
use Hermod\Task\AbstractTask;

/**
 * Tar Task - Copy Tar
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class CopyTask extends AbstractTask
{
    public function getName(): string
    {
        return 'deploy/tar/copy';
    }

    public function getDescription(): string
    {
        return '[Deploy] Copying files with Tar';
    }

    public function getRequiredTools(): array
    {
        return [$this->runtime->getEnvString('tar_extract_path', 'tar')];
    }

    public function getRequiredLocalTools(): array
    {
        return ['scp'];
    }

    public function execute(): bool
    {
        if (!$this->runtime->getEnvOption('releases', false)) {
            throw new ErrorException(
                'This task is only available with releases enabled',
                ExitCode::TASK_REQUIRES_RELEASES
            );
        }

        $user = $this->runtime->getEnvString('user', $this->runtime->getCurrentUser());
        $host = strval($this->runtime->getHostName());
        $sshConfig = $this->runtime->getSSHConfig();
        $hostPath = $this->runtime->getHostPath();
        $currentReleaseId = $this->runtime->getReleaseId();

        $tarPath = $this->runtime->getEnvString('tar_extract_path', 'tar');
        $flags = $this->runtime->getEnvString('tar_extract', 'xfzop');
        $targetDir = sprintf('%s/releases/%s', $hostPath, $currentReleaseId);

        $tarLocal = $this->runtime->getVar('tar_local');
        if ($tarLocal === null) {
            throw new ErrorException(
                'The archive was not prepared, run "deploy/tar/prepare" first',
                ExitCode::TASK_ARCHIVE_MISSING
            );
        }
        $tarRemote = basename($tarLocal);

        $cmdCopy = sprintf(
            'scp -P %d %s %s %s',
            $sshConfig['port'],
            $sshConfig['scp_flags'] . $this->runtime->getSharedConnectionFlags(),
            Shell::arg($tarLocal),
            Shell::arg(sprintf('%s@%s:%s/%s', $user, $host, $targetDir, $tarRemote))
        );

        /** @var Process $process */
        $process = $this->runtime->runLocalCommand($cmdCopy, $sshConfig['timeout']);
        if ($process->isSuccessful()) {
            $cmdUnTar = sprintf('cd %s && %s %s %s', Shell::arg($targetDir), $tarPath, $flags, Shell::arg($tarRemote));
            $process = $this->runtime->runRemoteCommand($cmdUnTar, false, $this->runtime->getTimeout('extract'));
            if ($process->isSuccessful()) {
                $cmdDelete = sprintf('rm %s', Shell::arg($targetDir . '/' . $tarRemote));
                $process = $this->runtime->runRemoteCommand($cmdDelete, false);
                return $process->isSuccessful();
            }
        }

        return false;
    }
}
