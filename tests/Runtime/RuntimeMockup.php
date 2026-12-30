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

namespace Hermod\Tests\Runtime;

use Hermod\Runtime\Runtime;
use Symfony\Component\Process\Process;

class RuntimeMockup extends Runtime
{
    protected $ranCommands = [];
    protected $ranCommandTimeouts = [];
    protected $forceFail = [];
    protected $forceOutput = [];

    public function getRanCommands()
    {
        return $this->ranCommands;
    }

    public function getRanCommandTimeoutFor($cmd)
    {
        return isset($this->ranCommandTimeouts[$cmd]) ? $this->ranCommandTimeouts[$cmd] : null;
    }

    /**
     * Generate the Release ID
     */
    public function generateReleaseId(): Runtime
    {
        $this->setReleaseId('1234567890');
        return $this;
    }

    public function __construct()
    {
        $this->setCommandRunner(new MockCommandRunner($this));
    }

    /**
     * Records a command instead of running it, called by MockCommandRunner
     */
    public function recordCommand(string $cmd, int $timeout = 120): Process
    {
        $this->ranCommands[] = $cmd;
        $this->ranCommandTimeouts[$cmd] = $timeout;

        $process = new ProcessMockup($cmd);
        $process->forceFail = $this->forceFail;
        $process->forceOutput = $this->forceOutput;
        $process->setTimeout($timeout);
        $process->run();

        return $process;
    }

    /**
     * Gets a Temporal File name
     */
    public function getTempFile(): string
    {
        return '/tmp/hermodXYZ';
    }

    /**
     * Allows to set an invalid environments
     *
     * @param string $environment
     * @return Runtime
     */
    public function setInvalidEnvironment($environment): Runtime
    {
        $this->environment = $environment;
        return $this;
    }

    public function getCurrentUser(): string
    {
        return 'deployer';
    }

    public function getLockSignature(): string
    {
        return 'deployer 2026-12-22T10:00:00Z run-test';
    }

    public function forceFail($cmd): void
    {
        $this->forceFail[] = $cmd;
    }

    public function forceOutput(string $cmd, string $output): void
    {
        $this->forceOutput[$cmd] = $output;
    }
}
