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

namespace Hermod\Command;

use Hermod\ExitCode;
use Hermod\HermodApplication;
use Hermod\Utils;
use Hermod\Runtime\Runtime;
use Hermod\Runtime\Exception\RuntimeException;
use Psr\Log\LogLevel;
use Hermod\Runtime\CommandRunner\VerboseCommandRunner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Abstract base class for Hermod Commands
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
abstract class AbstractCommand extends Command
{
    protected int $statusCode = ExitCode::SUCCESS;
    protected Runtime $runtime;

    /**
     * Set the Runtime configuration
     */
    public function setRuntime(Runtime $runtime): self
    {
        $this->runtime = $runtime;
        return $this;
    }

    /**
     * Whatever the command does, the SSH connections it shared are closed after it
     */
    public function run(InputInterface $input, OutputInterface $output): int
    {
        try {
            return parent::run($input, $output);
        } finally {
            $this->runtime->closeConnections();
        }
    }

    /**
     * Logs a message
     */
    public function log(string $message, string $level = LogLevel::DEBUG): void
    {
        $this->runtime->log($message, $level);
    }

    /**
     * Get the Human friendly Stage name
     */
    protected function getStageName(): string
    {
        $utils = new Utils();
        return $utils->getStageName(strval($this->runtime->getStage()));
    }

    /**
     * With -v, every command is printed before it runs, followed by its output
     */
    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        $runner = $this->runtime->getCommandRunner();
        if ($output->isVerbose() && !$runner instanceof VerboseCommandRunner) {
            $this->runtime->setCommandRunner(new VerboseCommandRunner($runner, $output));
        }
    }

    /**
     * Ensures "host_path" is defined when the environment has hosts
     *
     * @throws RuntimeException
     */
    protected function checkHostPath(): void
    {
        if (count($this->runtime->getHosts()) > 0) {
            $this->runtime->getHostPath();
        }
    }

    /**
     * Returns the exit code for an exception, never 0
     */
    protected function getExitCode(\Throwable $exception): int
    {
        $code = intval($exception->getCode());
        return $code !== ExitCode::SUCCESS ? $code : ExitCode::DEPLOY_FAILED;
    }

    /**
     * Requires the configuration to be loaded
     */
    protected function requireConfig(): void
    {
        $app = $this->getApplication();
        if ($app instanceof HermodApplication) {
            $app->configure();
        }
    }
}
