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

namespace Hermod\Task\Exception;

/**
 * The Task Failed, and it has a Custom Message
 *
 * @author Andrés Montañez <andresmontanez@gmail.com>
 */
class ErrorException extends \Exception
{
    public function getTrimmedMessage(int $maxLength = 60): string
    {
        $message = $this->getMessage();

        if (strlen($message) > $maxLength) {
            $message = substr($message, 0, $maxLength) . '...';
        }

        return $message;
    }
}
