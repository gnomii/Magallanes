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

namespace Hermod\Task\BuiltIn\FS;

use Hermod\Task\Exception\ErrorException;
use Hermod\Task\AbstractTask;

/**
 * File System Task - Abstract Base class for File Operations
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
abstract class AbstractFileTask extends AbstractTask
{
    /**
     * Returns the Task options
     *
     * @return array<string, string>
     * @throws ErrorException
     */
    protected function getOptions(): array
    {
        $mandatory = $this->getParameters();
        $defaults = array_keys($this->getDefaults());
        $missing = array_diff($mandatory, $defaults);

        foreach ($missing as $parameter) {
            if (!array_key_exists($parameter, $this->options)) {
                throw new ErrorException(sprintf('Parameter "%s" is not defined', $parameter));
            }
        }

        return self::stringOptions($this->options);
    }

    /**
     * Returns the mandatory parameters
     *
     * @return string[]
     */
    abstract protected function getParameters(): array;

    /**
     * Returns a file with the placeholders replaced
     *
     * @throws ErrorException
     */
    protected function getFile(string $file): string
    {
        $mapping = [
            '%environment%' => strval($this->runtime->getEnvironment()),
        ];

        $hostName = $this->runtime->getHostName();
        if ($hostName !== null) {
            $mapping['%host%'] = $hostName;
        }

        $releaseId = $this->runtime->getReleaseId();
        if ($releaseId !== null) {
            $mapping['%release%'] = $releaseId;
        }

        $options = $this->getOptions();
        return str_replace(
            array_keys($mapping),
            array_values($mapping),
            $options[$file] ?? ''
        );
    }
}
