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

namespace Mage;

use Mage\Command\AbstractCommand;
use Mage\ExitCode;
use Mage\Runtime\ConfigurationValidator;
use Mage\Runtime\Value;
use Mage\Runtime\Runtime;
use Symfony\Component\Finder\Finder;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Console\Event\ConsoleErrorEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Application;
use Symfony\Component\Yaml\Parser;
use Symfony\Component\Yaml\Exception\ParseException;
use Mage\Runtime\Exception\RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The Console Application for launching the Mage command in a standalone instance
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class MageApplication extends Application
{
    /**
     * @var list<class-string<AbstractCommand>>
     */
    private const BUILT_IN_COMMANDS = [
        Command\BuiltIn\DeployCommand::class,
        Command\BuiltIn\CheckCommand::class,
        Command\BuiltIn\UnlockCommand::class,
        Command\BuiltIn\Releases\ListCommand::class,
        Command\BuiltIn\Releases\RollbackCommand::class,
        Command\BuiltIn\Config\DumpCommand::class,
        Command\BuiltIn\Config\EnvironmentsCommand::class,
        Command\BuiltIn\VersionCommand::class,
    ];

    protected Runtime $runtime;
    protected string $file;

    /**
     * @param string $file The YAML file from which to read the configuration
     */
    public function __construct(string $file)
    {
        parent::__construct('Magallanes', Mage::VERSION);

        $this->file = $file;
        $dispatcher = new EventDispatcher();
        $this->setDispatcher($dispatcher);

        $dispatcher->addListener(ConsoleEvents::ERROR, function (ConsoleErrorEvent $event) {
            $output = $event->getOutput();
            $command = $event->getCommand();
            $output->writeln(
                sprintf('Oops, exception thrown while running command <info>%s</info>', $command?->getName())
            );
            $exitCode = $event->getExitCode();
            $event->setError(new \LogicException('Caught exception', $exitCode, $event->getError()));
        });

        $dispatcher->addListener(ConsoleEvents::TERMINATE, function (ConsoleTerminateEvent $event): void {
            // Before Symfony 8.2, a command stopped by Ctrl-C ends with 0: "check && deploy" would deploy
            $signal = $event->getInterruptingSignal();
            if ($signal !== null && $event->getExitCode() === 0) {
                $event->setExitCode(128 + $signal);
            }
            $this->runtime->closeConnections();
        });

        $this->runtime = $this->instantiateRuntime();
        $this->loadBuiltInCommands();
    }

    /**
     * Configure the Magallanes Application
     *
     * @throws RuntimeException
     */
    public function configure(): void
    {
        if (!file_exists($this->file) || !is_readable($this->file)) {
            throw new RuntimeException(
                sprintf('The file "%s" does not exists or is not readable.', $this->file),
                ExitCode::STARTUP_FAILED
            );
        }

        $content = file_get_contents($this->file);
        if ($content === false) {
            throw new RuntimeException(
                sprintf('The file "%s" does not exists or is not readable.', $this->file),
                ExitCode::STARTUP_FAILED
            );
        }

        try {
            $config = (new Parser())->parse($content);
        } catch (ParseException $exception) {
            throw new RuntimeException(sprintf('Error parsing the file "%s".', $this->file), ExitCode::STARTUP_FAILED);
        }

        if (is_array($config) && array_key_exists('magephp', $config) && is_array($config['magephp'])) {
            $magephp = Value::map($config['magephp']);
            $errors = (new ConfigurationValidator())->validate($magephp);
            if (count($errors) > 0) {
                throw new RuntimeException(sprintf(
                    "Invalid configuration in \"%s\":\n  - %s",
                    $this->file,
                    implode("\n  - ", $errors)
                ), ExitCode::STARTUP_FAILED);
            }

            $logger = null;
            if (array_key_exists('log_dir', $magephp)) {
                $logDir = Value::string($magephp['log_dir']);
                if (!is_dir($logDir)) {
                    throw new RuntimeException(
                        sprintf('The configured log_dir "%s" does not exists or is not a directory.', $logDir),
                        ExitCode::STARTUP_FAILED
                    );
                }

                $timezone = (new Utils())->getLocalTimezone();
                $logfile = sprintf('%s/%s.log', $logDir, (new \DateTime('now', $timezone))->format('Ymd_His'));
                $magephp['log_file'] = $logfile;

                $logger = new Logger('magephp', timezone: $timezone);
                $logger->pushHandler(new StreamHandler($logfile));

                $this->clearOldLogs($logDir, Value::int($magephp['log_limit'] ?? null, 30));
            }

            $this->runtime->setConfiguration($magephp);
            $this->runtime->setLogger($logger);
            return;
        }

        throw new RuntimeException(
            sprintf('The file "%s" does not have a valid Magallanes configuration.', $this->file),
            ExitCode::STARTUP_FAILED
        );
    }

    protected function clearOldLogs(string $logDir, int $logLimit): void
    {
        $filesystem = new Filesystem();
        $finder = new Finder();

        // The subfolders may hold the logs of other projects
        $finder
            ->files()
            ->depth(0)
            ->followLinks()
            ->in($logDir)
            ->name('*.log')
            ->sortByModifiedTime()
            ->reverseSorting();

        $logs = iterator_to_array($finder);
        $logsToRemove = array_slice($logs, $logLimit - 1);
        $filesystem->remove($logsToRemove);
    }

    /**
     * Loads the BuiltIn Commands
     */
    protected function loadBuiltInCommands(): void
    {
        foreach (self::BUILT_IN_COMMANDS as $class) {
            $command = new $class();
            $command->setRuntime($this->runtime);
            $this->addCommand($command);
        }
    }

    /**
     * Gets the Runtime instance to use
     */
    protected function instantiateRuntime(): Runtime
    {
        return new Runtime();
    }

    /**
     * Get the Runtime instance
     */
    public function getRuntime(): Runtime
    {
        return $this->runtime;
    }
}
