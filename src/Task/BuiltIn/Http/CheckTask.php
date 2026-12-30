<?php

/*
 * This file is part of the Hermod package.
 *
 * (c) Andrés Montañez <andres@andresmontanez.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Hermod\Task\BuiltIn\Http;

use Hermod\Runtime\Shell;
use Hermod\Task\AbstractTask;
use Hermod\Task\Exception\ErrorException;

/**
 * Checks that a URL answers with the expected status, trying several times. In "on-release" the request is sent
 * by each host once switched, and a failure puts every host back on its previous release.
 *
 * Not run during a rollback: its failure would put back online the release being left.
 */
class CheckTask extends AbstractTask
{
    public function getName(): string
    {
        return 'http/check';
    }

    public function getDescription(): string
    {
        return sprintf('[Http] Checking %s', $this->getUrl());
    }

    public function getRequiredTools(): array
    {
        return ['curl'];
    }

    /**
     * @throws ErrorException
     */
    public function execute(): bool
    {
        $options = $this->getOptions();
        $url = $this->getUrl();
        if ($url === '') {
            throw new ErrorException('Parameter "url" is not defined');
        }

        $timeout = max(1, intval($options['timeout']));
        $command = implode(' ', array_filter([
            "curl -sS -o /dev/null -w '%{http_code}' --max-time " . $timeout,
            $options['flags'],
            Shell::arg($url),
        ]));

        $attempts = max(1, intval($options['attempts']));
        $status = '';
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            if ($attempt > 1) {
                sleep(max(0, intval($options['delay'])));
            }

            // Some more time for the connection to the host
            $status = trim($this->runtime->runCommand($command, $timeout + 30)->getOutput());
            if ($status === $options['status'] || $this->runtime->isDryRun()) {
                return true;
            }

            if ($this->runtime->getInterruption()->isRequested()) {
                return false;
            }
        }

        // "000" is the status given by curl when nothing answered
        throw new ErrorException(sprintf(
            '%s, attempts: %d',
            in_array($status, ['', '000'], true)
                ? 'No answer'
                : sprintf('Got status %s instead of %s', $status, $options['status']),
            $attempts
        ));
    }

    private function getUrl(): string
    {
        return strtr($this->getOptions()['url'], [
            '%environment%' => strval($this->runtime->getEnvironment()),
            '%host%' => strval($this->runtime->getHostName()),
            '%release%' => strval($this->runtime->getReleaseId()),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function getOptions(): array
    {
        return self::stringOptions(array_merge(
            ['url' => '', 'status' => 200, 'attempts' => 5, 'delay' => 2, 'timeout' => 5, 'flags' => ''],
            $this->options
        ));
    }
}
