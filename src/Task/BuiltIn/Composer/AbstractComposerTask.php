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

namespace Hermod\Task\BuiltIn\Composer;

use Hermod\Task\AbstractTask;

/**
 * Abstract Composer Task
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
abstract class AbstractComposerTask extends AbstractTask
{
    public function getRequiredTools(): array
    {
        return [$this->getOptions()['path']];
    }

    /**
     * @return string[]
     */
    protected function getOptions(): array
    {
        $options = array_merge(
            ['path' => 'composer'],
            $this->getComposerOptions(),
            $this->runtime->getMergedOption('composer'),
            $this->options
        );

        return self::stringOptions($options);
    }

    /**
     * @return array<string, string|int>
     */
    protected function getComposerOptions(): array
    {
        return [];
    }
}
