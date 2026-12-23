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

namespace Mage\Tests\Command\BuiltIn;

use Mage\Runtime\ConfigurationValidator;
use Mage\Tests\MageApplicationMockup;
use Mage\Tests\Runtime\RuntimeMockup;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class DeploySharedTest extends TestCase
{
    private const SSH = 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost ';
    private const RELEASE = 'releases/1234567890';

    private const CHECK_DIR = self::SSH . '"sh -c \'if [ -L /var/www/test/' . self::RELEASE . '/var/log ]'
        . ' && [ ! /var/www/test/' . self::RELEASE . '/var/log -ef /var/www/test/shared/var/log ]'
        . ' || [ -L /var/www/test/' . self::RELEASE . '/var ]; then echo symlink; fi\'"';

    private const CHECK_FILE = self::SSH . '"sh -c \'if [ -L /var/www/test/' . self::RELEASE . '/.env.local ]'
        . ' && [ ! /var/www/test/' . self::RELEASE . '/.env.local -ef /var/www/test/shared/.env.local ];'
        . ' then echo symlink; fi\'"';

    private const SHARED_DIR = self::SSH . '"sh -c \'cd /var/www/test'
        . ' && if [ ! -e shared/var/log ]; then mkdir -p shared/var'
        . ' && if [ -e ' . self::RELEASE . '/var/log ]; then rm -rf shared/var/log.mage.tmp'
        . ' && mv ' . self::RELEASE . '/var/log shared/var/log.mage.tmp && mv shared/var/log.mage.tmp shared/var/log;'
        . ' else mkdir -p shared/var/log; fi; fi'
        . ' && rm -rf ' . self::RELEASE . '/var/log && mkdir -p ' . self::RELEASE . '/var'
        . ' && ln -s ../../../shared/var/log ' . self::RELEASE . '/var/log'
        . ' && { [ ' . self::RELEASE . '/var/log -ef shared/var/log ]'
        . ' || ln -sfn \"\$(pwd -P)\"/shared/var/log ' . self::RELEASE . '/var/log; }\'"';

    private const SHARED_FILE = self::SSH . '"sh -c \'cd /var/www/test'
        . ' && if [ ! -e shared/.env.local ]; then mkdir -p shared'
        . ' && if [ -e ' . self::RELEASE . '/.env.local ]; then rm -rf shared/.env.local.mage.tmp'
        . ' && mv ' . self::RELEASE . '/.env.local shared/.env.local.mage.tmp'
        . ' && mv shared/.env.local.mage.tmp shared/.env.local;'
        . ' else touch shared/.env.local; fi; fi'
        . ' && rm -rf ' . self::RELEASE . '/.env.local && mkdir -p ' . self::RELEASE
        . ' && ln -s ../../shared/.env.local ' . self::RELEASE . '/.env.local'
        . ' && { [ ' . self::RELEASE . '/.env.local -ef shared/.env.local ]'
        . ' || ln -sfn \"\$(pwd -P)\"/shared/.env.local ' . self::RELEASE . '/.env.local; }\'"';

    /**
     * @return array{0: CommandTester, 1: string[]}
     */
    private function deploy(string $resource, ?callable $setup = null): array
    {
        $application = new MageApplicationMockup(__DIR__ . '/../../Resources/' . $resource);
        /** @var RuntimeMockup $runtime */
        $runtime = $application->getRuntime();
        if ($setup !== null) {
            $setup($runtime);
        }
        $tester = new CommandTester($application->find('deploy'));
        $tester->execute(['command' => 'deploy', 'environment' => 'test']);

        return [$tester, $runtime->getRanCommands()];
    }

    public function testSharedEntriesAreLinkedRightAfterTheCopy(): void
    {
        [$tester, $commands] = $this->deploy('testhost-shared.yml');

        $untar = array_search(self::SSH . '"rm /var/www/test/' . self::RELEASE . '/mageXYZ"', $commands, true);
        $this->assertIsInt($untar);
        $this->assertSame(
            [self::CHECK_DIR, self::SHARED_DIR, self::CHECK_FILE, self::SHARED_FILE],
            array_slice($commands, $untar + 1, 4)
        );
        $this->assertStringContainsString('[Release] Linking shared files and directories ... OK', $tester->getDisplay());
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testNoSharedTaskWithoutSharedOption(): void
    {
        [$tester] = $this->deploy('testhost.yml');

        $this->assertStringNotContainsString('Linking shared', $tester->getDisplay());
    }

    public function testFailingLinkStopsTheDeployment(): void
    {
        [$tester, $commands] = $this->deploy('testhost-shared.yml', function (RuntimeMockup $runtime) {
            $runtime->forceFail(self::SHARED_DIR);
        });

        $this->assertNotContains(self::SHARED_FILE, $commands);
        $this->assertNotSame(0, $tester->getStatusCode());
    }

    public function testSharedOptionIsValidated(): void
    {
        $validator = new ConfigurationValidator();
        $errors = $validator->validate(['environments' => ['prod' => [
            'releases' => 4,
            'shared' => ['dirs' => ['/var/log', '../etc', 'ok/dir'], 'file' => ['.env']],
        ]]]);

        $this->assertContains('Invalid path "/var/log" in "environments.prod.shared.dirs": it must be relative to the release', $errors);
        $this->assertContains('Invalid path "../etc" in "environments.prod.shared.dirs": it must be relative to the release', $errors);
        $this->assertContains('Unknown option "environments.prod.shared.file"', $errors);
        $this->assertCount(3, $errors);
    }

    public function testNestedSharedEntriesAreRejected(): void
    {
        $errors = (new ConfigurationValidator())->validate(['environments' => ['prod' => [
            'releases' => 4,
            'shared' => ['dirs' => ['var', 'var/log/', 'public/uploads'], 'files' => ['public/uploads/.htaccess', 'var2']],
        ]]]);

        $this->assertSame([
            '"var/log" is inside "var" in "environments.prod.shared": shared entries cannot be nested',
            '"public/uploads/.htaccess" is inside "public/uploads" in "environments.prod.shared": '
                . 'shared entries cannot be nested',
        ], $errors);
    }

    public function testSharedRequiresReleases(): void
    {
        $errors = (new ConfigurationValidator())->validate(['environments' => ['prod' => [
            'shared' => ['dirs' => ['var/log']],
        ]]]);

        $this->assertContains('"environments.prod.shared" requires "releases"', $errors);
    }
}
