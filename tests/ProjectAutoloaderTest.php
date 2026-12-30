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

namespace Hermod\Tests;

use Hermod\ExitCode;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\PhpProcess;

/**
 * Each case runs in its own PHP process: an autoloader cannot be loaded twice, and may stop the process
 */
class ProjectAutoloaderTest extends TestCase
{
    private string $autoload;

    protected function setUp(): void
    {
        $this->autoload = sys_get_temp_dir() . '/hermod-autoload-' . bin2hex(random_bytes(6)) . '.php';
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->autoload);
    }

    private function runWith(string $projectAutoload, string $code): PhpProcess
    {
        file_put_contents($this->autoload, "<?php\n" . $projectAutoload);
        $process = new PhpProcess(sprintf(
            '<?php $loader = require %s; Hermod\ProjectAutoloader::register(%s, "Bundled", $loader); %s',
            var_export(dirname(__DIR__) . '/vendor/autoload.php', true),
            var_export($this->autoload, true),
            $code
        ));
        $process->run();

        return $process;
    }

    public function testProjectIsNotLoadedWhenNoneOfItsClassesIsNeeded(): void
    {
        $process = $this->runWith('exit;', 'class_exists("Bundled\Missing"); new Hermod\Runtime\Runtime(); echo "done";');

        $this->assertSame('done', $process->getOutput());
        $this->assertSame(0, $process->getExitCode());
    }

    public function testProjectIsLoadedForItsOwnClasses(): void
    {
        // Prepended, like Composer does: the Hermod classes must still come from Hermod
        $process = $this->runWith(
            'spl_autoload_register(function ($class) {
                echo "[$class]";
                if ($class === "App\Task") { eval("namespace App; class Task {}"); }
            }, true, true);',
            'var_dump(class_exists("App\Task"), class_exists("App\Other")); new Hermod\Runtime\Runtime();'
        );

        $this->assertSame("[App\Task][App\Other]bool(true)\nbool(false)\n", $process->getOutput());
        $this->assertSame(0, $process->getExitCode());
    }

    public function testProjectThatStopsTheProcessIsAnError(): void
    {
        $process = $this->runWith('exit;', 'class_exists("App\Task"); echo "done";');

        $this->assertStringContainsString($this->autoload, $process->getOutput());
        $this->assertStringNotContainsString('done', $process->getOutput());
        $this->assertSame(ExitCode::STARTUP_FAILED, $process->getExitCode());
    }
}
