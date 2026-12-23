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

namespace Mage;

/**
 * Exit codes of the mage commands, also used as the code of the exceptions that cause them.
 * "deploy" exits with DEPLOY_FAILED whatever the cause; the other commands exit with the code of their error.
 */
final class ExitCode
{
    public const SUCCESS = 0;
    /** "deploy" failed, whatever the cause (task, lock, environment, host_path...) */
    public const DEPLOY_FAILED = 7;
    /** The configuration is missing, unreadable or invalid */
    public const STARTUP_FAILED = 9;

    /** Codes of task errors: reported in the deployment output and log, "deploy" exits with DEPLOY_FAILED */
    public const TASK_REQUIRES_RELEASES = 40;
    public const TASK_ARCHIVE_MISSING = 41;

    public const RELEASES_DISABLED = 70;
    public const RELEASE_NOT_AVAILABLE = 72;
    /** No hosts, or the hosts do not agree on the previous release */
    public const NO_COMMON_PREVIOUS_RELEASE = 73;
    public const NO_PREVIOUS_RELEASE = 75;
    public const RELEASE_ID_REQUIRED = 76;
    public const RELEASES_UNREADABLE = 80;
    public const CURRENT_RELEASE_UNREADABLE = 85;

    public const UNKNOWN_ENVIRONMENT = 100;
    public const HOST_PATH_MISSING = 110;
    public const HOST_LOCKED = 120;
    public const UNLOCK_FAILED = 121;
    /** "releases:rollback" was stopped by Ctrl-C or a signal */
    public const INTERRUPTED = 122;
    /** "check" found something that would make a deployment fail */
    public const CHECK_FAILED = 123;
    public const TEMPORARY_FILE_FAILED = 130;
}
