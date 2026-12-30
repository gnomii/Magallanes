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

/**
 * Sleep task. Sleeps for a given number of seconds so you can delay task
 * execution.
 *
 * @author Yanick Witschi <https://github.com/Toflar>
 */
class SleepTask extends AbstractTask
{
    public function getName(): string
    {
        return 'sleep';
    }

    public function getDescription(): string
    {
        $options = $this->getOptions();

        return sprintf('[Sleep] Sleeping for %d second(s)', $options['seconds']);
    }

    /**
     * @throws ErrorException
     */
    public function execute(): bool
    {
        $options = $this->getOptions();

        if (!$this->runtime->isDryRun()) {
            sleep(intval($options['seconds']));
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    protected function getOptions(): array
    {
        $options = array_merge(
            ['seconds' => 1],
            $this->options
        );

        return self::stringOptions($options);
    }
}
