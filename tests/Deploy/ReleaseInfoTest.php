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

namespace Hermod\Tests\Deploy;

use Hermod\Deploy\ReleaseInfo;
use Hermod\Tests\Runtime\RuntimeMockup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReleaseInfoTest extends TestCase
{
    private const GIT = 'git -C ./ describe --always --dirty --exclude=* && git -C ./ rev-parse --abbrev-ref HEAD';

    private function runtime(string|false $tag = false): RuntimeMockup
    {
        $runtime = new RuntimeMockup();
        $runtime->setConfiguration(['environments' => ['test' => ['tag' => $tag]]]);
        $runtime->setEnvironment('test');

        return $runtime;
    }

    /**
     * @return array<string, array{string, string|false, string}>
     */
    public static function workingCopies(): array
    {
        return [
            'branch' => ["1a2b3c4\nfeature/x\n", false, 'feature/x@1a2b3c4 by deployer'],
            'modified files' => ["1a2b3c4-dirty\nmain\n", false, 'main@1a2b3c4-dirty by deployer'],
            'tag' => ["1a2b3c4\nHEAD\n", 'v1.0', 'v1.0@1a2b3c4 by deployer'],
            'detached' => ["1a2b3c4\nHEAD\n", false, '1a2b3c4 by deployer'],
        ];
    }

    #[DataProvider('workingCopies')]
    public function testDescribesTheWorkingCopy(string $output, string|false $tag, string $expected): void
    {
        $runtime = $this->runtime($tag);
        $runtime->forceOutput(self::GIT, $output);

        $info = ReleaseInfo::collect($runtime);

        $this->assertSame($expected, $info->describe());
        $this->assertSame($expected, ReleaseInfo::parse($info->toLine('123'))['123']->describe());
    }

    public function testTagCheckedOutByATaskOfTheProject(): void
    {
        $runtime = $this->runtime();
        $runtime->forceOutput(self::GIT, "1a2b3c4\nHEAD\n");
        $runtime->forceOutput('git -C ./ tag --points-at HEAD --sort=-creatordate', "v2.1\nv2.0\n");

        $this->assertSame('v2.1@1a2b3c4 by deployer', ReleaseInfo::collect($runtime)->describe());
    }

    public function testGitIsNotRequired(): void
    {
        $runtime = $this->runtime();
        $runtime->forceFail(self::GIT);

        $info = ReleaseInfo::collect($runtime);

        $this->assertSame('by deployer', $info->describe());
        $this->assertSame('123 - - deployer', $info->toLine('123'));
    }

    public function testUnreadableLinesAreIgnored(): void
    {
        $releases = ReleaseInfo::parse("garbage\n\n12 a b c\x1b[31m\n../x a b c\n13 a b\n");

        $this->assertSame([12], array_keys($releases));
        $this->assertSame('b@a by c[31m', $releases['12']->describe());
    }
}
