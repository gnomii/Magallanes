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
 * A process that is never started and reports a success with an empty output
 */
class DryRunProcess extends Process
{
    public function __construct(string $cmd)
    {
        parent::__construct([$cmd]);
    }

    public function isSuccessful(): bool
    {
        return true;
    }

    public function getExitCode(): ?int
    {
        return 0;
    }

    public function getOutput(): string
    {
        return '';
    }

    public function getErrorOutput(): string
    {
        return '';
    }
}
