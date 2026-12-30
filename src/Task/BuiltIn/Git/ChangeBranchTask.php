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

use Hermod\Runtime\Shell;
use Hermod\Task\Exception\SkipException;
use Symfony\Component\Process\Process;
use Hermod\Task\AbstractTask;

/**
 * Git Task - Checkout Branch
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class ChangeBranchTask extends AbstractTask
{
    public function getName(): string
    {
        return 'git/change-branch';
    }

    public function getDescription(): string
    {
        $options = $this->getOptions();
        $tag = $options['tag'];
        $branch = $options['branch'];

        if ($this->runtime->getVar('git_revert_branch', null)) {
            $branch = $this->runtime->getVar('git_revert_branch');
        }

        if ($tag) {
            return sprintf('[Git] Checkout Tag (%s)', $tag);
        }

        return sprintf('[Git] Change Branch (%s)', $branch);
    }

    public function getRequiredLocalTools(): array
    {
        return [$this->getOptions()['path']];
    }

    public function execute(): bool
    {
        $options = $this->getOptions();
        $branch = $this->runtime->getVar('git_revert_branch', null);

        if (!$branch) {
            // Current branch name, or the commit hash when HEAD is detached
            $cmdGetCurrent = sprintf('%1$s symbolic-ref --short -q HEAD || %1$s rev-parse HEAD', $options['path']);

            /** @var Process $process */
            $process = $this->runtime->runLocalCommand($cmdGetCurrent);
            if (!$process->isSuccessful()) {
                return false;
            }

            $currentBranch = trim($process->getOutput());
            if (!$options['tag'] && $currentBranch === $options['branch']) {
                throw new SkipException();
            }

            $branch = $options['tag'] ? $options['tag'] : $options['branch'];
            $this->runtime->setVar('git_revert_branch', $currentBranch);
            $this->runtime->setVar('git_path', strval($options['path']));
        }

        $cmdChange = sprintf('%s checkout %s', $options['path'], Shell::arg(strval($branch)));

        /** @var Process $process */
        $process = $this->runtime->runLocalCommand($cmdChange);
        return $process->isSuccessful();
    }

    /**
     * @return array<string, string>
     */
    protected function getOptions(): array
    {
        $tag = $this->runtime->getEnvOption('tag', false);
        $branch = $this->runtime->getEnvOption('branch', 'master');
        $options = array_merge(
            ['path' => 'git', 'branch' => $branch, 'tag' => $tag],
            $this->options
        );

        return self::stringOptions($options);
    }
}
