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

namespace Hermod\Tests\Deploy;

use Hermod\Deploy\Strategy\ReleasesStrategy;
use Hermod\Deploy\Strategy\RsyncStrategy;
use Hermod\Runtime\Exception\RuntimeException;
use Hermod\Runtime\Runtime;
use Exception;
use PHPUnit\Framework\TestCase;

class StrategyTest extends TestCase
{
    public function testCheckStateRsync()
    {
        $runtime = new Runtime();

        $rsync = new RsyncStrategy();
        $rsync->setRuntime($runtime);

        try {
            $runtime->setStage(Runtime::ON_DEPLOY);
            $rsync->getPreDeployTasks();
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('Invalid stage, got "%s" but expected "%s"', Runtime::ON_DEPLOY, Runtime::PRE_DEPLOY), $exception->getMessage());
        }

        try {
            $runtime->setStage(Runtime::PRE_DEPLOY);
            $rsync->getOnDeployTasks();
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('Invalid stage, got "%s" but expected "%s"', Runtime::PRE_DEPLOY, Runtime::ON_DEPLOY), $exception->getMessage());
        }

        try {
            $runtime->setStage(Runtime::PRE_DEPLOY);
            $rsync->getOnReleaseTasks();
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('Invalid stage, got "%s" but expected "%s"', Runtime::PRE_DEPLOY, Runtime::ON_RELEASE), $exception->getMessage());
        }

        try {
            $runtime->setStage(Runtime::PRE_DEPLOY);
            $rsync->getPostReleaseTasks();
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('Invalid stage, got "%s" but expected "%s"', Runtime::PRE_DEPLOY, Runtime::POST_RELEASE), $exception->getMessage());
        }

        try {
            $runtime->setStage(Runtime::PRE_DEPLOY);
            $rsync->getPostDeployTasks();
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('Invalid stage, got "%s" but expected "%s"', Runtime::PRE_DEPLOY, Runtime::POST_DEPLOY), $exception->getMessage());
        }
    }

    public function testCheckStateReleases()
    {
        $runtime = new Runtime();

        $releases = new ReleasesStrategy();
        $releases->setRuntime($runtime);

        try {
            $runtime->setStage(Runtime::ON_DEPLOY);
            $releases->getPreDeployTasks();
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('Invalid stage, got "%s" but expected "%s"', Runtime::ON_DEPLOY, Runtime::PRE_DEPLOY), $exception->getMessage());
        }

        try {
            $runtime->setStage(Runtime::PRE_DEPLOY);
            $releases->getOnDeployTasks();
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('Invalid stage, got "%s" but expected "%s"', Runtime::PRE_DEPLOY, Runtime::ON_DEPLOY), $exception->getMessage());
        }

        try {
            $runtime->setStage(Runtime::PRE_DEPLOY);
            $releases->getOnReleaseTasks();
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('Invalid stage, got "%s" but expected "%s"', Runtime::PRE_DEPLOY, Runtime::ON_RELEASE), $exception->getMessage());
        }

        try {
            $runtime->setStage(Runtime::PRE_DEPLOY);
            $releases->getPostReleaseTasks();
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('Invalid stage, got "%s" but expected "%s"', Runtime::PRE_DEPLOY, Runtime::POST_RELEASE), $exception->getMessage());
        }

        try {
            $runtime->setStage(Runtime::PRE_DEPLOY);
            $releases->getPostDeployTasks();
        } catch (Exception $exception) {
            $this->assertTrue($exception instanceof RuntimeException);
            $this->assertEquals(sprintf('Invalid stage, got "%s" but expected "%s"', Runtime::PRE_DEPLOY, Runtime::POST_DEPLOY), $exception->getMessage());
        }
    }
}
