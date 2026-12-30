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

use Hermod\ExitCode;
use Hermod\Runtime\Runtime;
use Hermod\Runtime\Shell;
use Hermod\Task\Exception\ErrorException;
use Hermod\Task\ExecuteOnRollbackInterface;
use Symfony\Component\Process\Process;
use Hermod\Task\AbstractTask;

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
        $process = $this->runtime->runRemoteCommand(
            Shell::script($cmdLinkRelease),
            false,
            $this->runtime->getTimeout('release')
        );
        return $process->isSuccessful();
    }

    /**
     * Script for sh pointing the release symlink to $target, relative to the host path, only if it exists when
     * $checkTarget is true.
     * A real folder in place of the symlink is refused: the new link would be created inside it.
     * By default the link is created aside then renamed over the symlink, so it never disappears.
     * The option of "mv" that replaces a link to a folder, instead of moving into it, is -T on Linux and -h on BSD.
     * The error of -T is only shown if -h fails too: on BSD it is expected.
     * The link aside must be gone: with the "mv" written in Rust, -h prints the help and succeeds.
     */
    public static function buildSwitchCommand(Runtime $runtime, string $target, bool $checkTarget = false): string
    {
        $symlink = $runtime->getEnvString('symlink', 'current');
        $switch = $runtime->getEnvOption('symlink_atomic', true) === false
            ? 'ln -snf %2$s %4$s'
            : 'ln -sfn %2$s %3$s && { e=$(mv -fT %3$s %4$s 2>&1) || mv -fh %3$s %4$s || { echo "$e" >&2; false; }; }'
                . ' && [ ! -L %3$s ]';

        return sprintf(
            'cd %1$s && ' . ($checkTarget ? '[ -e %2$s ] && ' : '') . '{ [ -L %4$s ] || [ ! -d %4$s ]; } && ' . $switch,
            Shell::arg($runtime->getHostPath()),
            Shell::arg($target),
            Shell::arg($symlink . '.tmp'),
            Shell::arg($symlink)
        );
    }
}
