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

namespace Hermod;

/**
 * Finds the configuration file of the project: ".hermod.yaml", or one of its names from when Hermod was Magallanes
 */
final class ConfigurationFile
{
    public const NAME = '.hermod.yaml';

    /** The first one that exists is read */
    public const DEPRECATED_NAMES = ['.mage.yaml', '.mage.yml'];

    /** The key that holds the configuration in the file */
    public const SECTION = 'hermod';
    public const DEPRECATED_SECTION = 'magephp';

    /**
     * @param string $path The file to read, which may not exist
     * @param string|null $warning What to tell the user about the deprecated names
     */
    private function __construct(public readonly string $path, public readonly ?string $warning)
    {
    }

    public static function locate(string $directory): self
    {
        $names = array_values(array_filter(
            [self::NAME, ...self::DEPRECATED_NAMES],
            static fn (string $name): bool => file_exists($directory . '/' . $name)
        ));
        $name = array_shift($names) ?? self::NAME;

        $warnings = [];
        if ($name !== self::NAME) {
            $warnings[] = sprintf(
                '"%s" is deprecated, rename it to "%s" and its "%s" key to "%s".',
                $name,
                self::NAME,
                self::DEPRECATED_SECTION,
                self::SECTION
            );
        }
        foreach ($names as $ignored) {
            $warnings[] = sprintf('"%s" is ignored, since "%s" exists: remove it.', $ignored, $name);
        }

        return new self($directory . '/' . $name, $warnings === [] ? null : implode(' ', $warnings));
    }
}
