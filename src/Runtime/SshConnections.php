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

namespace Hermod\Runtime;

/**
 * Connections shared by the ssh, scp and rsync commands of one run: the first command to a host opens it, the next
 * ones go through its socket. The sockets are in a folder of this run only, so closing them never cuts another
 * deployment to the same host.
 */
final class SshConnections
{
    /**
     * Seconds an unused connection stays open. Its only end when hermod is killed
     */
    private const PERSIST = 60;

    /**
     * A socket path is limited to 104 bytes on macOS and FreeBSD, and ssh adds 17 while creating it
     */
    private const MAX_PATH_LENGTH = 86;

    private ?string $folder = null;
    private bool $unavailable = false;

    public function __construct(private ?string $parentFolder = null)
    {
    }

    /**
     * The options sharing the connection to a host, empty when it cannot be shared.
     * They come after the flags of the user: ssh keeps the first value given to an option.
     */
    public function getFlags(string $destination): string
    {
        $folder = $this->getFolder();
        if ($folder === null) {
            return '';
        }

        return sprintf(
            ' -o ControlMaster=auto -o ControlPath=%s/%s -o ControlPersist=%d -o ServerAliveInterval=15',
            $folder,
            hash('crc32b', $destination),
            self::PERSIST
        );
    }

    /**
     * Closes the connections still open
     *
     * @param callable(string): mixed $run Runs a local command
     */
    public function close(callable $run): void
    {
        if ($this->folder === null) {
            return;
        }

        foreach (glob($this->folder . '/*') ?: [] as $socket) {
            // The host is required but not used: the socket tells which connection to close
            $run(sprintf('ssh -q -o ControlPath=%s -O exit hermod', $socket));
            // Already removed by ssh, unless it did not answer
            @unlink($socket);
        }

        @rmdir($this->folder);
        $this->folder = null;
    }

    private function getFolder(): ?string
    {
        if ($this->folder !== null || $this->unavailable) {
            return $this->folder;
        }

        $parent = rtrim($this->parentFolder ?? sys_get_temp_dir(), '/');
        $folder = sprintf('%s/hermod-%s', $parent, bin2hex(random_bytes(4)));
        // Written as is in the commands, and even inside the quotes of rsync -e
        $usable = preg_match('#^/[A-Za-z0-9_\-./+]+$#D', $folder) === 1
            && strlen($folder) + strlen('/12345678') <= self::MAX_PATH_LENGTH;
        if (!$usable || !@mkdir($folder, 0700)) {
            $this->unavailable = true;
            return null;
        }

        return $this->folder = $folder;
    }
}
