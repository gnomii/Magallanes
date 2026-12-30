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
 * Tar Task - Delete temporal Tar
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class CleanupTask extends AbstractTask
{
    public function getName(): string
    {
        return 'deploy/tar/cleanup';
    }

    public function getDescription(): string
    {
        return '[Deploy] Cleanup Tar file';
    }

    public function execute(): bool
    {
        if (!$this->runtime->getEnvOption('releases', false)) {
            throw new ErrorException(
                'This task is only available with releases enabled',
                ExitCode::TASK_REQUIRES_RELEASES
            );
        }

        $tarLocal = $this->runtime->getVar('tar_local');

        $cmdDeleteTar = sprintf('rm %s', Shell::arg(strval($tarLocal)));

        /** @var Process $process */
        $process = $this->runtime->runLocalCommand($cmdDeleteTar);
        return $process->isSuccessful();
    }
}
