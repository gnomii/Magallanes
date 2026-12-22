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

namespace Mage\Runtime\CommandRunner;

use Symfony\Component\Process\Process;

/**
 * A process that can be marked as interrupted, by its timeout or by a signal
 */
class CommandProcess extends Process
{
    private ?string $interruption = null;

    /**
     * Records why the process was stopped: it is a failure even if the command then exited with 0
     */
    public function markInterrupted(string $reason): void
    {
        $this->interruption = $reason;
    }

    public function isSuccessful(): bool
    {
        return $this->interruption === null && parent::isSuccessful();
    }

    /**
     * Empty when the command was refused, never started
     */
    public function getOutput(): string
    {
        return $this->isStarted() ? parent::getOutput() : '';
    }

    public function getErrorOutput(): string
    {
        return ($this->isStarted() ? parent::getErrorOutput() : '') . $this->interruption;
    }
}
