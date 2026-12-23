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

namespace Mage\Task;

use Mage\Runtime\Value;
use Mage\Runtime\Runtime;

/**
 * Abstract base class for Magallanes Tasks
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
abstract class AbstractTask
{
    /** @var array<string, mixed> */
    protected array $options = [];

    protected Runtime $runtime;

    /**
     * Get the Name/Code of the Task
     */
    abstract public function getName(): string;

    /**
     * Get a short Description of the Task
     */
    abstract public function getDescription(): string;

    /**
     * Executes the Command
     */
    abstract public function execute(): bool;

    /**
     * Set additional Options for the Task
     *
     * @param array<string, mixed> $options
     */
    public function setOptions(array $options = []): self
    {
        $this->options = array_merge($this->getDefaults(), $options);
        return $this;
    }

    /**
     * Set the Runtime instance
     */
    public function setRuntime(Runtime $runtime): self
    {
        $this->runtime = $runtime;
        return $this;
    }

    /**
     * Return Default options
     *
     * @return array<string, mixed>
     */
    public function getDefaults(): array
    {
        return [];
    }

    /**
     * Programs, or commands starting with them, run by runCommand(): "mage check" looks for them on this machine
     * or on the hosts, depending on the stage
     *
     * @return string[]
     */
    public function getRequiredTools(): array
    {
        return [];
    }

    /**
     * Same as getRequiredTools(), for runLocalCommand(): always on this machine
     *
     * @return string[]
     */
    public function getRequiredLocalTools(): array
    {
        return [];
    }

    /**
     * Options read as strings: built-in tasks only use scalar options
     *
     * @param array<string, mixed> $options
     * @return array<string, string>
     */
    protected static function stringOptions(array $options): array
    {
        return array_map(fn (mixed $value): string => Value::string($value), $options);
    }

    /**
     * An option of the task as a string, empty when missing
     */
    protected function getStringOption(string $key): string
    {
        return Value::string($this->options[$key] ?? null);
    }
}
