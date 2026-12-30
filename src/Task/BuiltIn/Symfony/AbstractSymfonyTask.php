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

namespace Hermod\Task\BuiltIn\Symfony;

use Hermod\Runtime\Shell;
use Hermod\Task\AbstractTask;

/**
 * Abstract Symfony Task
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
abstract class AbstractSymfonyTask extends AbstractTask
{
    public function getRequiredTools(): array
    {
        // "bin/console" runs with the "php" of the PATH
        $console = Shell::program($this->getOptions()['console']);

        return [str_contains($console, '/') ? 'php' : $console];
    }

    /**
     * @return array<string, string>
     */
    protected function getOptions(): array
    {
        $options = array_merge(
            ['console' => 'bin/console', 'env' => 'dev', 'flags' => ''],
            $this->getSymfonyOptions(),
            $this->runtime->getMergedOption('symfony'),
            $this->options
        );

        return self::stringOptions($options);
    }

    /**
     * @return array<string, string|null>
     */
    protected function getSymfonyOptions(): array
    {
        return [];
    }
}
