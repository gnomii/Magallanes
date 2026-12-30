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

namespace Hermod\Tests\Task\Custom;

use Hermod\Task\AbstractTask;
use Symfony\Component\Process\Process;

/**
 * Custom PreRegistered Task for Testing
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class ValidTask extends AbstractTask
{
    /**
     * @return string
     */
    public function getName(): string
    {
        return 'custom-valid';
    }

    /**
     * @return string
     */
    public function getDescription(): string
    {
        return '[Custom] Valid*';
    }

    /**
     * @return bool
     */
    public function execute(): bool
    {
        /** @var Process $process */
        $process = $this->runtime->runCommand('echo "custom-valid"');
        return $process->isSuccessful();
    }
}
