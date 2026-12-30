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
use Hermod\Runtime\Value;
use Hermod\Runtime\Shell;
use Hermod\Task\Exception\ErrorException;
use Symfony\Component\Process\Process;
use Hermod\Task\AbstractTask;

/**
 * Tar Task - Create temporal Tar
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class PrepareTask extends AbstractTask
{
    public function getName(): string
    {
        return 'deploy/tar/prepare';
    }

    public function getDescription(): string
    {
        return '[Deploy] Preparing Tar file';
    }

    public function getRequiredLocalTools(): array
    {
        return [$this->runtime->getEnvString('tar_create_path', 'tar')];
    }

    public function execute(): bool
    {
        if (!$this->runtime->getEnvOption('releases', false)) {
            throw new ErrorException(
                'This task is only available with releases enabled',
                ExitCode::TASK_REQUIRES_RELEASES
            );
        }

        $tarLocal = $this->runtime->getTempFile();
        $this->runtime->setVar('tar_local', $tarLocal);

        $excludes = $this->getExcludes();
        $tarPath = $this->runtime->getEnvString('tar_create_path', 'tar');
        $flags = $this->runtime->getEnvString(
            'tar_create',
            $this->runtime->isWindows() ? '--force-local -c -z -p -f' : 'cfzp'
        );
        $from = $this->runtime->getEnvString('from', './');

        if ($this->runtime->getEnvOption('copyDirectory', false)) {
            $from = sprintf('-C %s ./', Shell::arg($from));
        } else {
            $from = Shell::arg($from);
        }

        $cmdTar = sprintf('%s %s %s %s %s', $tarPath, $flags, Shell::arg($tarLocal), $excludes, $from);

        /** @var Process $process */
        $process = $this->runtime->runLocalCommand($cmdTar, 300);
        return $process->isSuccessful();
    }

    protected function getExcludes(): string
    {
        $excludes = Value::stringList($this->runtime->getMergedOption('exclude'));
        $excludes = array_merge(['.git'], array_filter($excludes, fn (string $exclude): bool => $exclude !== ''));

        return implode(' ', array_map(fn (string $exclude): string => '--exclude=' . Shell::arg($exclude), $excludes));
    }
}
