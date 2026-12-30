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

use Hermod\Runtime\Exception\RuntimeException;
use Hermod\Runtime\Runtime;

/**
 * Strategy for Deployment with Releases, using Tar and SCP
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class ReleasesStrategy implements StrategyInterface
{
    use TaskPositionTrait;

    protected Runtime $runtime;

    public function getName(): string
    {
        return 'Releases';
    }

    public function setRuntime(Runtime $runtime): void
    {
        $this->runtime = $runtime;
    }

    public function getPreDeployTasks(): array
    {
        $this->checkStage(Runtime::PRE_DEPLOY);
        $tasks = $this->runtime->getTasks();

        if (
            ($this->runtime->getBranch() || $this->runtime->getTag()) &&
            !$this->runtime->inRollback() &&
            $this->positionOf('git/change-branch', $tasks) === null
        ) {
            array_unshift($tasks, 'git/change-branch');
        }

        if (!$this->runtime->inRollback() && $this->positionOf('deploy/tar/prepare', $tasks) === null) {
            array_push($tasks, 'deploy/tar/prepare');
        }

        return $tasks;
    }

    public function getOnDeployTasks(): array
    {
        $this->checkStage(Runtime::ON_DEPLOY);
        $tasks = $this->runtime->getTasks();

        if (!$this->runtime->inRollback() && $this->positionOf('deploy/tar/copy', $tasks) === null) {
            array_unshift($tasks, 'deploy/tar/copy');
        }

        if (!$this->runtime->inRollback() && $this->positionOf('deploy/release/prepare', $tasks) === null) {
            array_unshift($tasks, 'deploy/release/prepare');
        }

        if (
            !$this->runtime->inRollback() &&
            $this->runtime->getEnvOption('shared', false) &&
            $this->positionOf('deploy/release/shared', $tasks) === null
        ) {
            // Right after the copy, before any task that may use the shared paths
            $position = intval($this->positionOf('deploy/tar/copy', $tasks)) + 1;
            array_splice($tasks, $position, 0, ['deploy/release/shared']);
        }

        return $tasks;
    }

    public function getOnReleaseTasks(): array
    {
        $this->checkStage(Runtime::ON_RELEASE);
        $tasks = $this->runtime->getTasks();

        if ($this->positionOf('deploy/release', $tasks) === null) {
            array_unshift($tasks, 'deploy/release');
        }

        return $tasks;
    }

    public function getPostReleaseTasks(): array
    {
        $this->checkStage(Runtime::POST_RELEASE);
        $tasks = $this->runtime->getTasks();

        if ($this->positionOf('deploy/release/cleanup', $tasks) === null) {
            array_unshift($tasks, 'deploy/release/cleanup');
        }

        return $tasks;
    }

    public function getPostDeployTasks(): array
    {
        $this->checkStage(Runtime::POST_DEPLOY);
        $tasks = $this->runtime->getTasks();

        if (
            ($this->runtime->getBranch() || $this->runtime->getTag()) &&
            !$this->runtime->inRollback() &&
            $this->positionOf('git/change-branch', $tasks) === null
        ) {
            array_unshift($tasks, 'git/change-branch');
        }

        if (!$this->runtime->inRollback() && $this->positionOf('deploy/tar/cleanup', $tasks) === null) {
            array_unshift($tasks, 'deploy/tar/cleanup');
        }

        return $tasks;
    }

    /**
     * Check the runtime stage is correct
     *
     * @throws RuntimeException
     */
    private function checkStage(string $stage): void
    {
        if ($this->runtime->getStage() !== $stage) {
            throw new RuntimeException(
                sprintf('Invalid stage, got "%s" but expected "%s"', $this->runtime->getStage(), $stage)
            );
        }
    }
}
