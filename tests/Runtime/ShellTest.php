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

namespace Hermod\Tests\Runtime;

use Hermod\Runtime\Shell;
use Hermod\Tests\HermodApplicationMockup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class ShellTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function arguments(): array
    {
        return [
            'plain path' => ['/var/www/app', '/var/www/app'],
            'home path' => ['~/app', '~/app'],
            'release id' => ['20170101015110', '20170101015110'],
            'space' => ['/var/www/my app', "'/var/www/my app'"],
            'home path to quote' => ['~/café', "~/'café'"],
            'home of a user' => ['~bob/my app', "~bob/'my app'"],
            'not a home' => ['~my app/x', "'~my app/x'"],
            'glob' => ['./var/cache/*', "'./var/cache/*'"],
            'variable' => ['$HOME', "'\$HOME'"],
            'single quote' => ["it's", "'it'\\''s'"],
            'empty' => ['', "''"],
        ];
    }

    #[DataProvider('arguments')]
    public function testArgumentIsQuotedOnlyWhenNeeded(string $argument, string $expected): void
    {
        $this->assertSame($expected, Shell::arg($argument));
    }

    public function testSudoWrapsChainedCommandsOnly(): void
    {
        $this->assertSame('sudo composer install', Shell::sudo('composer install'));
        $this->assertSame("sudo sh -c 'a && b'", Shell::sudo('a && b'));
        $this->assertSame("sudo sh -c 'a; b'", Shell::sudo('a; b'));
        $this->assertSame("sudo sh -c 'ls | wc -l'", Shell::sudo('ls | wc -l'));
    }

    public function testDeploymentQuotesPathsAndSudoesWholeCommands(): void
    {
        $application = new HermodApplicationMockup(__DIR__ . '/../Resources/testhost-spaced-path-sudo.yml');
        $command = $application->find('deploy');
        $tester = new CommandTester($command);
        $tester->execute(['command' => 'deploy', 'environment' => 'test']);

        $ssh = 'ssh -p 22 -q -o StrictHostKeyChecking=accept-new tester@testhost ';
        $ranCommands = $application->getRuntime()->getRanCommands();

        $this->assertContains(
            "tar cfzp /tmp/hermodXYZ --exclude=.git --exclude='./var/cache/*' ./",
            $ranCommands
        );
        $quoted = fn (string $path): string => "'\\\\''/var/www/my app/releases" . $path . "'\\\\''";
        $this->assertContains(
            $ssh . "\"sudo sh -c 'mkdir -p " . $quoted('') . ' && touch ' . $quoted('/1234567890.incomplete')
                . ' && mkdir -p ' . $quoted('/1234567890')
                . " && echo '\\\\''1234567890 - - deployer'\\\\'' > " . $quoted('/1234567890.info') . "'\"",
            $ranCommands
        );
        $this->assertContains(
            $ssh . "\"cd '/var/www/my app/releases/1234567890' && sudo sh -c 'composer install && echo ok'\"",
            $ranCommands
        );
        $this->assertContains(
            $ssh . '"' . addcslashes(Shell::sudo(Shell::script(
                "cd '/var/www/my app' && { [ -L current ] || [ ! -d current ]; }"
                    . ' && ln -sfn releases/1234567890 current.tmp'
                    . ' && { e=$(mv -fT current.tmp current 2>&1) || mv -fh current.tmp current'
                    . ' || { echo "$e" >&2; false; }; } && [ ! -L current.tmp ]'
                    . ' && rm -f releases/1234567890.incomplete'
            )), '\\"$`') . '"',
            $ranCommands
        );
        $this->assertContains(
            "scp -P 22 -q -o StrictHostKeyChecking=accept-new /tmp/hermodXYZ "
                . "'tester@testhost:/var/www/my app/releases/1234567890/hermodXYZ'",
            $ranCommands
        );
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testSudoKeepsTheHomeOfTheUser(): void
    {
        $this->assertSame("sudo env HOME=\"\$HOME\" sh -c 'cd ~/app && ls'", Shell::sudo('cd ~/app && ls'));
        $this->assertSame('sudo rm -rf ~/app', Shell::sudo('rm -rf ~/app'));
        $this->assertSame("sudo sh -c 'cp a~ b && ls'", Shell::sudo('cp a~ b && ls'));
    }
}
