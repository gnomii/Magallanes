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

use Hermod\HermodApplication;
use Hermod\Runtime\ConfigurationValidator;
use Hermod\Runtime\Exception\RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class ConfigurationValidatorTest extends TestCase
{
    /**
     * @param array<string, mixed> $environment
     * @return array<string, mixed>
     */
    private function config(array $environment, array $global = []): array
    {
        return array_merge(['environments' => ['prod' => $environment]], $global);
    }

    public function testCompleteConfigurationIsValid(): void
    {
        $config = $this->config([
            'user' => 'app',
            'branch' => 'main',
            'tag' => 'v1.0.0',
            'host_path' => '/var/www/app',
            'releases' => 4,
            'symlink' => 'current',
            'from' => './',
            'copyDirectory' => true,
            'exclude' => ['./var/cache/*', null],
            'rsync' => '-avz',
            'tar_create' => 'cfzp',
            'tar_create_path' => 'tar',
            'tar_extract' => 'xfzop',
            'tar_extract_path' => 'tar',
            'sudo' => false,
            'ssh' => ['port' => 22, 'flags' => '-q', 'scp_flags' => '-q', 'timeout' => 300],
            'composer' => ['path' => 'composer'],
            'symfony' => ['env' => 'prod'],
            'hosts' => ['web1', 'web2:2222', '10.0.0.1'],
            'pre-deploy' => ['git/update', ['composer/install' => ['flags' => '--no-dev']]],
            'on-deploy' => null,
            'on-release' => [],
            'post-release' => null,
            'post-deploy' => ['App\\Deployment\\MagicTask'],
        ], [
            'log_dir' => '.logs/',
            'log_limit' => 10,
            'custom_tasks' => ['App\\Deployment\\MagicTask'],
            'exclude' => null,
            'composer' => ['path' => '/usr/local/bin/composer'],
            'symfony' => ['console' => 'bin/console'],
        ]);

        $this->assertSame([], (new ConfigurationValidator())->validate($config));
    }

    public function testReleasesAcceptsTrue(): void
    {
        $config = $this->config(['host_path' => '/var/www', 'releases' => true]);

        $this->assertSame([], (new ConfigurationValidator())->validate($config));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidConfigurations(): array
    {
        return [
            'no environments' => [['log_dir' => '.logs'], '"environments" is required'],
            'environments not a map' => [['environments' => ['prod']], '"environments" must be a map'],
            'unknown global key' => [['environments' => ['prod' => []], 'log_dri' => 'x'], 'Unknown option "log_dri"'],
            'log_limit not int' => [['environments' => ['prod' => []], 'log_limit' => 'ten'], '"log_limit" must be a positive integer'],
            'custom_tasks not list' => [['environments' => ['prod' => []], 'custom_tasks' => 'App\\Task'], '"custom_tasks" must be a list of strings'],
            'environment not a map' => [['environments' => ['prod' => 'x']], '"environments.prod" must be a map'],
            'unknown env key' => [['environments' => ['prod' => ['relases' => 4]]], 'Unknown option "environments.prod.relases"'],
            'releases string' => [['environments' => ['prod' => ['releases' => '4']]], '"environments.prod.releases" must be a positive integer or a boolean'],
            'releases zero' => [['environments' => ['prod' => ['releases' => 0]]], '"environments.prod.releases" must be a positive integer or a boolean'],
            'hosts not list' => [['environments' => ['prod' => ['hosts' => 'web1']]], '"environments.prod.hosts" must be a list of strings'],
            'invalid host' => [['environments' => ['prod' => ['host_path' => '/x', 'hosts' => ['web 1']]]], 'Invalid host "web 1" in "environments.prod.hosts"'],
            'invalid host port' => [['environments' => ['prod' => ['host_path' => '/x', 'hosts' => ['web1:ssh']]]], 'Invalid host "web1:ssh" in "environments.prod.hosts"'],
            'host_path missing' => [['environments' => ['prod' => ['hosts' => ['web1']]]], '"environments.prod.host_path" is required when hosts are defined'],
            'host_path with a variable' => [['environments' => ['prod' => ['host_path' => '/www/$APP']]], '"environments.prod.host_path" must be a path without "$" nor "`": variables are not expanded'],
            'host_path with a command' => [['environments' => ['prod' => ['host_path' => '/www/`id`']]], '"environments.prod.host_path" must be a path without "$" nor "`": variables are not expanded'],
            'host_path not string' => [['environments' => ['prod' => ['host_path' => 12]]], '"environments.prod.host_path" must be a string'],
            'sudo not bool' => [['environments' => ['prod' => ['sudo' => 'yes']]], '"environments.prod.sudo" must be a boolean'],
            'user not string' => [['environments' => ['prod' => ['user' => ['app']]]], '"environments.prod.user" must be a string'],
            'ssh not map' => [['environments' => ['prod' => ['ssh' => '-q']]], '"environments.prod.ssh" must be a map'],
            'unknown ssh key' => [['environments' => ['prod' => ['ssh' => ['flag' => '-q']]]], 'Unknown option "environments.prod.ssh.flag"'],
            'ssh port invalid' => [['environments' => ['prod' => ['ssh' => ['port' => 'abc']]]], '"environments.prod.ssh.port" must be a port number'],
            'stage not list' => [['environments' => ['prod' => ['pre-deploy' => 'git/update']]], '"environments.prod.pre-deploy" must be a list of tasks'],
            'task invalid' => [['environments' => ['prod' => ['on-deploy' => [['a' => [], 'b' => []]]]]], 'Invalid task #1 in "environments.prod.on-deploy"'],
            'task options not map' => [['environments' => ['prod' => ['on-deploy' => [['exec' => 'ls']]]]], 'Invalid task #1 in "environments.prod.on-deploy"'],
            'composer not map' => [['environments' => ['prod' => ['composer' => 'composer']]], '"environments.prod.composer" must be a map'],
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfiguration(array $config, string $expectedError): void
    {
        $errors = (new ConfigurationValidator())->validate($config);

        $this->assertContains($expectedError, $errors);
    }

    public function testAllErrorsAreReportedTogether(): void
    {
        $config = [
            'log_limit' => 'ten',
            'environments' => [
                'prod' => ['relases' => 4, 'hosts' => ['web1']],
                'staging' => ['sudo' => 'yes'],
            ],
        ];

        $this->assertCount(4, (new ConfigurationValidator())->validate($config));
    }

    public function testExampleConfigurationIsValid(): void
    {
        $config = Yaml::parseFile(__DIR__ . '/../../docs/example-config.yaml');

        $this->assertSame([], (new ConfigurationValidator())->validate($config['hermod']));
    }

    public function testApplicationRejectsInvalidConfiguration(): void
    {
        $file = __DIR__ . '/../Resources/invalid-options.yml';
        $application = new HermodApplication($file);

        try {
            $application->configure();
            $this->fail('Application did not throw exception.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString(sprintf('Invalid configuration in "%s"', $file), $exception->getMessage());
            $this->assertStringContainsString('Unknown option "environments.test.relases"', $exception->getMessage());
            $this->assertStringContainsString('"environments.test.sudo" must be a boolean', $exception->getMessage());
        }
    }
}
