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

namespace Hermod\Task\BuiltIn\Git;

use Symfony\Component\Process\Process;
use Hermod\Task\AbstractTask;
use Hermod\Task\Exception\SkipException;

/**
 * Git Task - Pull
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class UpdateTask extends AbstractTask
{
    public function getName(): string
    {
        return 'git/update';
    }

    public function getDescription(): string
    {
        return '[Git] Update';
    }

    public function getRequiredLocalTools(): array
    {
        return [$this->getOptions()['path']];
    }

    public function execute(): bool
    {
        $options = $this->getOptions();
        if ($options['tag']) {
            throw new SkipException();
        }

        $command = $options['path'] . ' pull';

        $process = $this->runtime->runLocalCommand($command);

        return $process->isSuccessful();
    }

    /**
     * @return array<string, string>
     */
    protected function getOptions(): array
    {
        $branch = $this->runtime->getEnvOption('branch', 'master');
        $tag = $this->runtime->getEnvOption('tag', false);

        $options = array_merge(
            ['path' => 'git', 'branch' => $branch, 'tag' => $tag],
            $this->options
        );

        return self::stringOptions($options);
    }
}
