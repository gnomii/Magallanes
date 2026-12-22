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

namespace Mage\Deploy\Strategy;

trait TaskPositionTrait
{
    /**
     * Position of a task in a stage, null when missing. A task is its name, or a map of its name to its options
     *
     * @param list<string|array<mixed>> $tasks
     */
    private function positionOf(string $name, array $tasks): ?int
    {
        foreach ($tasks as $position => $task) {
            if ((is_array($task) ? array_key_first($task) : $task) === $name) {
                return $position;
            }
        }

        return null;
    }
}
