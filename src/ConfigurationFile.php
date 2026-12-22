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
 * Finds the configuration file of the project: ".mage.yaml", or ".mage.yml", its deprecated name
 */
final class ConfigurationFile
{
    public const NAME = '.mage.yaml';
    public const DEPRECATED_NAME = '.mage.yml';

    /**
     * @param string $path The file to read, which may not exist
     * @param string|null $warning What to tell the user about the deprecated name
     */
    private function __construct(public readonly string $path, public readonly ?string $warning)
    {
    }

    public static function locate(string $directory): self
    {
        $file = $directory . '/' . self::NAME;
        $deprecatedFile = $directory . '/' . self::DEPRECATED_NAME;
        if (!file_exists($deprecatedFile)) {
            return new self($file, null);
        }

        if (file_exists($file)) {
            return new self(
                $file,
                sprintf('"%s" is ignored, since "%s" exists: remove it.', self::DEPRECATED_NAME, self::NAME)
            );
        }

        return new self(
            $deprecatedFile,
            sprintf('"%s" is deprecated, rename it to "%s".', self::DEPRECATED_NAME, self::NAME)
        );
    }
}
