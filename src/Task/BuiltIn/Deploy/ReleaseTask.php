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

namespace Mage\Task\BuiltIn\Deploy;

use Mage\ExitCode;
use Mage\Runtime\Runtime;
use Mage\Runtime\Shell;
use Mage\Task\Exception\ErrorException;
use Mage\Task\ExecuteOnRollbackInterface;
use Symfony\Component\Process\Process;
use Mage\Task\AbstractTask;

/**
 * Release Task - Create the Symlink
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class ReleaseTask extends AbstractTask implements ExecuteOnRollbackInterface
{
    public function getName(): string
    {
        return 'deploy/release';
    }

    public function getDescription(): string
    {
        return '[Release] Creating Symlink';
    }

    public function execute(): bool
    {
        if (!$this->runtime->getEnvOption('releases', false)) {
            throw new ErrorException(
                'This task is only available with releases enabled',
                ExitCode::TASK_REQUIRES_RELEASES
            );
        }

        $releaseId = strval($this->runtime->getReleaseId());
        $cmdLinkRelease = self::buildSwitchCommand($this->runtime, 'releases/' . $releaseId);
        if (!$this->runtime->inRollback()) {
            $cmdLinkRelease .= sprintf(' && rm -f %s', Shell::arg($this->runtime->getIncompleteMarker($releaseId)));
        }

        /** @var Process $process */
        $process = $this->runtime->runRemoteCommand($cmdLinkRelease, false, $this->runtime->getTimeout('release'));
        return $process->isSuccessful();
    }

    /**
     * Command pointing the release symlink to $target, relative to the host path.
     * By default the link is created aside then renamed over the symlink, so it never disappears.
     * The option of "mv" that replaces a link to a folder, instead of moving into it, is -T on Linux and -h on BSD;
     * with the latter, a real folder has to be refused first. Parentheses suit both sh and csh.
     */
    public static function buildSwitchCommand(Runtime $runtime, string $target): string
    {
        $symlink = $runtime->getEnvString('symlink', 'current');

        if ($runtime->getEnvOption('symlink_atomic', true) === false) {
            return sprintf(
                'cd %s && ln -snf %s %s',
                Shell::arg($runtime->getHostPath()),
                Shell::arg($target),
                Shell::arg($symlink)
            );
        }

        return sprintf(
            'cd %1$s && ln -sfn %2$s %3$s'
                . ' && ( mv -fT %3$s %4$s || ( ( [ -L %4$s ] || [ ! -d %4$s ] ) && mv -fh %3$s %4$s ) )',
            Shell::arg($runtime->getHostPath()),
            Shell::arg($target),
            Shell::arg($symlink . '.tmp'),
            Shell::arg($symlink)
        );
    }
}
