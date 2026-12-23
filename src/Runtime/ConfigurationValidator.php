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

namespace Mage\Runtime;

/**
 * Validates the "magephp" section of the configuration before anything runs,
 * and reports every problem at once
 */
class ConfigurationValidator
{
    public const STAGES = [
        Runtime::PRE_DEPLOY,
        Runtime::ON_DEPLOY,
        Runtime::ON_RELEASE,
        Runtime::POST_RELEASE,
        Runtime::POST_DEPLOY,
    ];

    private const GLOBAL_OPTIONS = [
        'log_dir' => 'string',
        'log_limit' => 'positive-int',
        'custom_tasks' => 'string-list',
        'environments' => 'environments',
        'exclude' => 'exclude',
        'composer' => 'map',
        'symfony' => 'map',
    ];

    private const ENVIRONMENT_OPTIONS = [
        'user' => 'string',
        'hosts' => 'hosts',
        'host_path' => 'host-path',
        'branch' => 'string-or-false',
        'tag' => 'string-or-false',
        'releases' => 'releases',
        'symlink' => 'string',
        'symlink_atomic' => 'bool',
        'from' => 'string',
        'copyDirectory' => 'bool',
        'exclude' => 'exclude',
        'rsync' => 'string',
        'tar_create' => 'string',
        'tar_create_path' => 'string',
        'tar_extract' => 'string',
        'tar_extract_path' => 'string',
        'sudo' => 'bool',
        'lock' => 'bool',
        'ssh' => 'ssh',
        'timeouts' => 'timeouts',
        'shared' => 'shared',
        'composer' => 'map',
        'symfony' => 'map',
    ];

    private const SSH_OPTIONS = [
        'port' => 'port',
        'flags' => 'string',
        'scp_flags' => 'string',
        'multiplex' => 'bool',
        'timeout' => 'positive-int',
    ];

    private const SHARED_OPTIONS = [
        'dirs' => 'relative-paths',
        'files' => 'relative-paths',
    ];

    private const TIMEOUT_OPTIONS = [
        'rsync' => 'timeout',
        'extract' => 'timeout',
        'release' => 'timeout',
    ];

    /** @var string[] */
    private array $errors = [];

    /**
     * @param array<mixed> $config The content of the "magephp" section
     * @return string[] The errors found, empty when the configuration is valid
     */
    public function validate(array $config): array
    {
        $this->errors = [];

        if (!array_key_exists('environments', $config)) {
            $this->errors[] = '"environments" is required';
        }

        $this->validateOptions($config, self::GLOBAL_OPTIONS, '');

        return $this->errors;
    }

    /**
     * @param array<mixed> $values
     * @param array<string, string> $schema
     */
    private function validateOptions(array $values, array $schema, string $prefix): void
    {
        foreach ($values as $key => $value) {
            $path = $prefix . $key;
            if (!array_key_exists($key, $schema)) {
                $this->errors[] = sprintf('Unknown option "%s"', $path);
                continue;
            }

            $this->validateValue($schema[$key], $value, $path);
        }
    }

    private function validateValue(string $type, mixed $value, string $path): void
    {
        switch ($type) {
            case 'string':
                $this->check(is_string($value), $path, 'must be a string');
                break;
            case 'host-path':
                // It is quoted for the shell: a variable would name a folder, or be expanded to nothing on the host
                if ($this->check(is_string($value), $path, 'must be a string')) {
                    /** @var string $value */
                    $this->check(
                        strpbrk($value, '$`') === false,
                        $path,
                        'must be a path without "$" nor "`": variables are not expanded'
                    );
                }
                break;
            case 'string-or-false':
                $this->check(is_string($value) || $value === false, $path, 'must be a string');
                break;
            case 'bool':
                $this->check(is_bool($value), $path, 'must be a boolean');
                break;
            case 'positive-int':
                $this->check(is_int($value) && $value > 0, $path, 'must be a positive integer');
                break;
            case 'timeout':
                $this->check(is_int($value) && $value >= 0, $path, 'must be a positive integer or 0');
                break;
            case 'shared':
                if ($this->check($this->isMap($value), $path, 'must be a map')) {
                    /** @var array<mixed> $value */
                    $this->validateOptions($value, self::SHARED_OPTIONS, $path . '.');
                    $this->validateSharedNesting($value, $path);
                }
                break;
            case 'relative-paths':
                if ($this->check($this->isList($value, false), $path, 'must be a list of strings')) {
                    /** @var string[] $value */
                    foreach ($value as $relativePath) {
                        if (!self::isReleasePath($relativePath)) {
                            $this->errors[] = sprintf(
                                'Invalid path "%s" in "%s": it must be relative to the release',
                                $relativePath,
                                $path
                            );
                        }
                    }
                }
                break;
            case 'timeouts':
                if ($this->check($this->isMap($value), $path, 'must be a map')) {
                    /** @var array<mixed> $value */
                    $this->validateOptions($value, self::TIMEOUT_OPTIONS, $path . '.');
                }
                break;
            case 'port':
                $isPort = (is_int($value) || (is_string($value) && ctype_digit($value)))
                    && intval($value) >= 1 && intval($value) <= 65535;
                $this->check($isPort, $path, 'must be a port number');
                break;
            case 'releases':
                $valid = is_bool($value) || (is_int($value) && $value > 0);
                $this->check($valid, $path, 'must be a positive integer or a boolean');
                break;
            case 'map':
                $this->check($this->isMap($value), $path, 'must be a map');
                break;
            case 'string-list':
                $this->check($this->isList($value, false), $path, 'must be a list of strings');
                break;
            case 'exclude':
                $this->check($value === null || $this->isList($value, true), $path, 'must be a list of strings');
                break;
            case 'hosts':
                $this->validateHosts($value, $path);
                break;
            case 'ssh':
                if ($this->check($this->isMap($value), $path, 'must be a map')) {
                    /** @var array<mixed> $value */
                    $this->validateOptions($value, self::SSH_OPTIONS, $path . '.');
                }
                break;
            case 'environments':
                $this->validateEnvironments($value);
                break;
        }
    }

    private function validateEnvironments(mixed $environments): void
    {
        if (!$this->isMap($environments) || $environments === []) {
            $this->errors[] = '"environments" must be a map';
            return;
        }

        foreach ($environments as $name => $environment) {
            $path = sprintf('environments.%s', $name);
            if ($environment === null) {
                continue;
            }

            if (!$this->isMap($environment)) {
                $this->errors[] = sprintf('"%s" must be a map', $path);
                continue;
            }

            $options = array_diff_key($environment, array_flip(self::STAGES));
            $this->validateOptions($options, self::ENVIRONMENT_OPTIONS, $path . '.');

            foreach (self::STAGES as $stage) {
                if (array_key_exists($stage, $environment)) {
                    $this->validateTasks($environment[$stage], sprintf('%s.%s', $path, $stage));
                }
            }

            if (isset($environment['shared']) && empty($environment['releases'])) {
                $this->errors[] = sprintf('"%s.shared" requires "releases"', $path);
            }

            $hosts = $environment['hosts'] ?? [];
            if (is_array($hosts) && count($hosts) > 0 && !isset($environment['host_path'])) {
                $this->errors[] = sprintf('"%s.host_path" is required when hosts are defined', $path);
            }
        }
    }

    private function validateHosts(mixed $hosts, string $path): void
    {
        if (!$this->check($this->isList($hosts, false), $path, 'must be a list of strings')) {
            return;
        }

        /** @var string[] $hosts */
        foreach ($hosts as $host) {
            if (preg_match('/^[^\s:]+(:\d{1,5})?$/', $host) !== 1) {
                $this->errors[] = sprintf('Invalid host "%s" in "%s"', $host, $path);
            }
        }
    }

    private function validateTasks(mixed $tasks, string $path): void
    {
        if ($tasks === null) {
            return;
        }

        if (!is_array($tasks) || !array_is_list($tasks)) {
            $this->errors[] = sprintf('"%s" must be a list of tasks', $path);
            return;
        }

        foreach ($tasks as $index => $task) {
            $valid = is_string($task)
                || (is_array($task) && count($task) === 1 && is_string(array_key_first($task))
                    && is_array(reset($task)));

            if (!$valid) {
                $this->errors[] = sprintf('Invalid task #%d in "%s"', $index + 1, $path);
            }
        }
    }

    /**
     * A shared entry inside another one would be removed through the other's link, in shared/ itself
     *
     * @param array<mixed> $shared
     */
    private function validateSharedNesting(array $shared, string $path): void
    {
        $entries = [];
        foreach (['dirs', 'files'] as $key) {
            foreach (is_array($shared[$key] ?? null) ? $shared[$key] : [] as $entry) {
                if (is_string($entry) && self::isReleasePath($entry)) {
                    $entries[] = rtrim($entry, '/');
                }
            }
        }

        foreach ($entries as $entry) {
            foreach ($entries as $other) {
                if ($entry !== $other && str_starts_with($entry, $other . '/')) {
                    $this->errors[] = sprintf(
                        '"%s" is inside "%s" in "%s": shared entries cannot be nested',
                        $entry,
                        $other,
                        $path
                    );
                }
            }
        }
    }

    /**
     * A path inside the release: relative, without "..", not empty
     */
    public static function isReleasePath(string $path): bool
    {
        if (str_starts_with($path, '/')) {
            return false;
        }

        $path = rtrim($path, '/');

        foreach (explode('/', $path) as $segment) {
            if ($segment === '..' || $segment === '.' || $segment === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @phpstan-assert-if-true array<mixed> $value
     */
    private function isMap(mixed $value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }

    private function isList(mixed $value, bool $allowNull): bool
    {
        if (!is_array($value) || !array_is_list($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (!is_string($item) && !($allowNull && $item === null)) {
                return false;
            }
        }

        return true;
    }

    private function check(bool $valid, string $path, string $message): bool
    {
        if (!$valid) {
            $this->errors[] = sprintf('"%s" %s', $path, $message);
        }

        return $valid;
    }
}
