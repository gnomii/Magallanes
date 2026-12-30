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

namespace Hermod\Deploy;

use Hermod\Runtime\Runtime;
use Hermod\Runtime\Shell;

/**
 * Where a release comes from: the commit, the branch or tag, and who deployed it. It is kept on the hosts in a
 * line of text beside the release folder: inside, the web server could publish it.
 */
final class ReleaseInfo
{
    private const UNKNOWN = '-';

    private function __construct(
        private string $commit,
        private string $reference,
        private string $user
    ) {
    }

    /**
     * Reads the working copy being deployed. To be called once the branch is checked out;
     * without git the commit and the branch are unknown, that never stops a deployment
     */
    public static function collect(Runtime $runtime): self
    {
        $git = sprintf(
            '%s -C %s',
            $runtime->getVar('git_path', 'git'),
            Shell::arg($runtime->getEnvString('from', './'))
        );
        // "-dirty" is added to the commit when tracked files are modified
        $process = $runtime->runLocalCommand(
            sprintf('%1$s describe --always --dirty --exclude=* && %1$s rev-parse --abbrev-ref HEAD', $git)
        );
        $lines = $process->isSuccessful() ? explode("\n", trim($process->getOutput())) : [];

        $reference = trim($lines[1] ?? '');
        if ($reference === 'HEAD') {
            // Detached, as after the checkout of a tag: by "deploy", or by a task of the project
            $reference = strval($runtime->getTag() ?: self::getTagOfCommit($runtime, $git));
        }

        return new self(
            self::clean($lines[0] ?? ''),
            self::clean($reference),
            self::clean($runtime->getCurrentUser())
        );
    }

    /**
     * The latest tag of the commit checked out, empty when it has none
     */
    private static function getTagOfCommit(Runtime $runtime, string $git): string
    {
        $process = $runtime->runLocalCommand($git . ' tag --points-at HEAD --sort=-creatordate');

        return $process->isSuccessful() ? explode("\n", trim($process->getOutput()))[0] : '';
    }

    /**
     * Reads the lines found on a host, the ones that cannot be understood are ignored
     *
     * @return array<array-key, self> By release ID
     */
    public static function parse(string $content): array
    {
        $releases = [];
        foreach (explode("\n", $content) as $line) {
            if (preg_match('/^(\d+) (\S+) (\S+) (\S+)$/D', trim($line), $fields) === 1) {
                $releases[$fields[1]] = new self(
                    self::clean($fields[2]),
                    self::clean($fields[3]),
                    self::clean($fields[4])
                );
            }
        }

        return $releases;
    }

    public function toLine(string $releaseId): string
    {
        return implode(' ', [$releaseId, $this->commit, $this->reference, $this->user]);
    }

    /**
     * Such as "main@1a2b3c4 by john", without what is unknown
     */
    public function describe(): string
    {
        $known = fn (string $value): bool => $value !== self::UNKNOWN;
        $source = implode('@', array_filter([$this->reference, $this->commit], $known));

        return trim($source . ($known($this->user) ? ' by ' . $this->user : ''));
    }

    /**
     * A single word, without what a terminal or "echo" would interpret
     */
    private static function clean(string $value): string
    {
        $value = strval(preg_replace(['/[\x00-\x1F\x7F\\\\]/', '/\s+/'], ['', '_'], trim($value)));

        return $value === '' ? self::UNKNOWN : $value;
    }
}
