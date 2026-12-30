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

namespace Hermod\Task\BuiltIn;

use Hermod\Task\Exception\ErrorException;
use Hermod\Task\AbstractTask;
use Symfony\Component\Process\Process;

/**
 * Exec task. Allows you to execute arbitrary commands.
 *
 * @author Yanick Witschi <https://github.com/Toflar>
 */
class ExecTask extends AbstractTask
{
    /**
     * @return string
     */
    public function getName(): string
    {
        return 'exec';
    }

    /**
     * @return string
     */
    public function getDescription(): string
    {
        $options = $this->getOptions();

        if ($options['desc']) {
            return '[Exec] ' . $options['desc'];
        }

        return '[Exec] Custom command';
    }

    /**
     * @return bool
     *
     * @throws ErrorException
     */
    public function execute(): bool
    {
        $options = $this->getOptions();

        if (!$options['cmd']) {
            throw new ErrorException('Parameter "cmd" is not defined');
        }

        $mapping = [
            '%environment%' => strval($this->runtime->getEnvironment()),
        ];

        $releaseId = $this->runtime->getReleaseId();
        if ($releaseId !== null) {
            $mapping['%release%'] = $releaseId;
        }

        $cmd = str_replace(
            array_keys($mapping),
            array_values($mapping),
            $options['cmd']
        );

        /** @var Process $process */
        $process = $this->runtime->runCommand($cmd, intval($options['timeout']));
        return $process->isSuccessful();
    }

    /**
     * @return array<string, string>
     */
    protected function getOptions(): array
    {
        $options = array_merge(
            ['cmd' => '', 'desc' => '', 'timeout' => 120],
            $this->options
        );

        return self::stringOptions($options);
    }
}
