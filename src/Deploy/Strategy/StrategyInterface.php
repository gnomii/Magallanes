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

namespace Hermod\Deploy\Strategy;

use Hermod\Runtime\Runtime;

/**
 * Interface for Deploy Strategies
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
interface StrategyInterface
{
    public function getName(): string;

    public function setRuntime(Runtime $runtime): void;

    /**
     * @return list<string|array<mixed>> A task name, or a map of a task name to its options
     */
    public function getPreDeployTasks(): array;

    /**
     * @return list<string|array<mixed>> A task name, or a map of a task name to its options
     */
    public function getOnDeployTasks(): array;

    /**
     * @return list<string|array<mixed>> A task name, or a map of a task name to its options
     */
    public function getOnReleaseTasks(): array;

    /**
     * @return list<string|array<mixed>> A task name, or a map of a task name to its options
     */
    public function getPostReleaseTasks(): array;

    /**
     * @return list<string|array<mixed>> A task name, or a map of a task name to its options
     */
    public function getPostDeployTasks(): array;
}
