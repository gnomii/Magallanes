# Magallanes — Documentation

Magallanes (`mage`) deploys PHP applications to one or more hosts over SSH.
This document covers the `mageng` branch: what is available today, then the
planned features with the configuration they will use.

- [Requirements and installation](#requirements-and-installation)
- [Commands](#commands)
- [Configuration](#configuration)
- [Stages and strategies](#stages-and-strategies)
- [Built-in tasks](#built-in-tasks)
- [Custom tasks](#custom-tasks)
- [Exit codes](#exit-codes)
- [Planned features](#planned-features)

---

## Requirements and installation

- PHP 8.4 or later, `ssh`, `scp`, `tar` (releases) or `rsync` (no releases) on the machine that deploys.
- Symfony 7.4 or 8.x components, Monolog 3.
- `ext-posix` is suggested: without it the current user is read from `USERNAME`.

```bash
composer require --dev andres-montanez/magallanes
vendor/bin/mage version
```

`mage` reads `.mage.yml` from the current directory.

---

## Commands

| Command | Description |
|---|---|
| `mage deploy <env> [--branch=B \| --tag=T]` | Deploy to every host of the environment. `--branch` and `--tag` are mutually exclusive. |
| `mage releases:list <env>` | List the releases on each host and mark the current one. Requires `releases`. |
| `mage releases:rollback <env> <release-id>` | Point `current` to an existing release on every host. Only tasks implementing `ExecuteOnRollbackInterface` run. |
| `mage deploy:unlock <env>` | Remove the deployment lock from every host, after a deployment that was killed. |
| `mage config:dump` | Print the loaded configuration. |
| `mage config:environments` | List the environments with their user, branch and hosts. |
| `mage version` | Print the version. |

---

## Configuration

Everything lives under the `magephp` key of `.mage.yml`.

```yaml
magephp:
    log_dir: .logs/
    log_limit: 30
    custom_tasks:
        - App\Deployment\MagicTask
    environments:
        production:
            user: app
            branch: main
            host_path: /var/www/app
            releases: 4
            exclude:
                - ./var/cache/*
                - ./var/log/*
            hosts:
                - web1
                - web2:2222
            pre-deploy:
                - git/update
                - composer/install
            on-deploy:
                - symfony/cache-warmup: { env: 'prod' }
            on-release:
            post-release:
            post-deploy:
```

### Global options

| Option | Default | Description |
|---|---|---|
| `log_dir` | — | Directory for one log file per run (`Ymd_His.log`). Must exist. |
| `log_limit` | `30` | Number of log files kept in `log_dir`. |
| `custom_tasks` | `[]` | Fully qualified class names of tasks to register. |
| `environments` | — | Map of environment name to its options (below). |
| `exclude`, `composer`, `symfony` | — | Can also be set globally; environment values are merged over them. |

### Environment options

| Option | Default | Description |
|---|---|---|
| `user` | current user | SSH user. |
| `hosts` | `[]` | Hosts, optionally `host:port`. |
| `host_path` | — | Deployment path on the hosts. **Required** when `hosts` is not empty. |
| `branch` | — | Branch checked out locally before deploying, restored afterwards. |
| `tag` | — | Tag checked out locally before deploying. Wins over `branch`. |
| `releases` | `false` | Enables the Releases strategy. A number keeps that many releases; `true` keeps them all. |
| `symlink` | `current` | Name of the symlink pointing to the live release. |
| `symlink_atomic` | `true` | Switch the symlink atomically with `mv -T` (GNU). Set `false` for hosts without it (BSD). |
| `lock` | `true` | Lock the hosts during `deploy` and `releases:rollback`. |
| `timeouts.rsync` | `3600` | Timeout in seconds of `deploy/rsync`, `0` for none. |
| `timeouts.extract` | `600` | Timeout in seconds of the archive extraction on the hosts. |
| `timeouts.release` | `60` | Timeout in seconds of the symlink switch. |
| `from` | `./` | Local directory to deploy. |
| `copyDirectory` | `false` | Releases: archive the content of `from` instead of the directory itself. |
| `exclude` | `[]` | Paths excluded from the archive / rsync. `.git` is always excluded. |
| `rsync` | `-avz` | Flags passed to `rsync` (no releases). |
| `tar_create` | `cfzp` | Flags to create the archive (`--force-local -c -z -p -f` on Windows). |
| `tar_create_path` | `tar` | Local `tar` binary. |
| `tar_extract` | `xfzop` | Flags to extract the archive on the hosts. |
| `tar_extract_path` | `tar` | Remote `tar` binary. |
| `sudo` | `false` | Run remote commands with `sudo`. Chained commands (`&&`, `;`, `\|`) run in a single `sudo sh -c '…'`. |
| `ssh.port` | `22` | SSH port (overridden by `host:port`). |
| `ssh.flags` | `-q -o StrictHostKeyChecking=accept-new` | SSH flags, also used by `scp` and `rsync`. |
| `ssh.scp_flags` | `ssh.flags` | Flags for `scp` when they must differ. |
| `ssh.timeout` | `300` | Timeout in seconds of the `scp` copy. |
| `pre-deploy`, `on-deploy`, `on-release`, `post-release`, `post-deploy` | `[]` | Tasks of each stage. |

### Validation

`.mage.yml` is checked when `mage` starts, before anything runs. Every problem
is reported at once:

- unknown options (typos such as `relases`), at any level;
- wrong types (`releases: "4"`, `sudo: "yes"`, `hosts: web1`…);
- invalid hosts (`web 1`, `web1:ssh`);
- `host_path` missing while `hosts` is not empty;
- stages that are not a list of tasks, task options that are not a map.

Task names are checked when the deployment starts. Options for custom tasks
belong in the task options (`- my/task: { option: value }`), not in the
environment.

### Host keys

Host keys are checked: a host is trusted the first time and saved in
`~/.ssh/known_hosts`, a changed key aborts the deployment. To skip the check
(not recommended), set `ssh.flags: '-q -o UserKnownHostsFile=/dev/null -o StrictHostKeyChecking=no'`.

---

## Stages and strategies

| Stage | Runs | Where |
|---|---|---|
| `pre-deploy` | once | locally |
| `on-deploy` | once per host | remotely, inside `host_path` (or the new release) |
| `on-release` | once per host | remotely, inside the new release |
| `post-release` | once per host | remotely, inside the new release |
| `post-deploy` | once | locally |

The first failing task stops the deployment. Then, on the way out:

1. with releases, if the symlink switch had started, every host already
   switched is pointed back to its previous release;
2. with releases, if the failure happened before the release was live
   (`on-deploy` or `on-release`), the incomplete `releases/<id>` folder is
   removed from the hosts (never during a rollback);
3. the local tarball is removed and the original branch is checked out again;
4. the hosts are unlocked.

### Deployment lock

Before anything runs, `deploy` and `releases:rollback` create
`host_path/.mage.lock` on every host (`mkdir`, atomic), with the local user and
the date in `.mage.lock/info`. If a host is already locked, the command stops
and shows who holds the lock:

```
Host "web1" is locked by alice 2026-12-22T10:00:00Z. If no deployment is running,
remove the lock with "mage deploy:unlock production".
```

The lock is removed at the end, whether the command succeeds or fails. Only a
killed process leaves it behind: `mage deploy:unlock <env>` removes it. Set
`lock: false` to disable it.

### Rsync strategy (`releases` not set)

Files are synchronized with `rsync` into `host_path`. Tasks added automatically:
`git/change-branch` (pre-deploy and post-deploy, when `branch` or `tag` is set)
and `deploy/rsync` (on-deploy).

### Releases strategy (`releases` set)

Each deployment goes to `host_path/releases/<YmdHis>`, then `host_path/current`
is switched to it. Tasks added automatically:

| Stage | Tasks |
|---|---|
| pre-deploy | `git/change-branch` (if branch/tag), `deploy/tar/prepare` |
| on-deploy | `deploy/release/prepare`, `deploy/tar/copy` |
| on-release | `deploy/release` (switch the symlink) |
| post-release | `deploy/release/cleanup` |
| post-deploy | `deploy/tar/cleanup`, `git/change-branch` (if branch/tag) |

The switch is atomic: the link is created as `current.tmp`, then renamed over
`current` (`mv -fT`), so `current` never disappears. `mv -T` is GNU only: set
`symlink_atomic: false` for BSD hosts to use `ln -snf` instead.

Entries of `releases/` that are not numeric are ignored by the cleanup and by `releases:list`.

---

## Built-in tasks

Tasks are listed by name; options go in a map: `- composer/install: { flags: '--no-dev' }`.
Paths of `fs/*` tasks accept `%environment%`, `%host%` and `%release%`; `exec` accepts `%environment%` and `%release%`.

| Task | Options (default) | Description |
|---|---|---|
| `composer/install` | `path` (`composer`), `flags` (`--optimize-autoloader`), `timeout` (`120`) | `composer install` |
| `composer/dump-autoload` | `path`, `flags` (`--optimize`) | `composer dump-autoload` |
| `symfony/cache-clear` | `console` (`bin/console`), `env` (`dev`), `flags` | `cache:clear` |
| `symfony/cache-warmup` | `console`, `env`, `flags` | `cache:warmup` |
| `symfony/cache-pool-clear` | `pools` (required), `console`, `env`, `flags` | `cache:pool:clear` |
| `symfony/cache-pool-prune` | `console`, `env`, `flags` | `cache:pool:prune` |
| `symfony/assets-install` | `target` (`web`), `flags` (`--symlink --relative`), `console`, `env` | `assets:install` |
| `git/update` | `path` (`git`) | `git pull`, skipped when deploying a tag |
| `git/change-branch` | `path`, `branch`, `tag` | Checkout before deploying, restore afterwards |
| `fs/copy` | `from`, `to`, `flags` (`-p`) | `cp` |
| `fs/move` | `from`, `to`, `flags` | `mv` |
| `fs/link` | `from`, `to`, `flags` (`-snf`) | `ln` |
| `fs/remove` | `file`, `flags` | `rm` |
| `fs/chmod` | `file`, `mode`, `flags` | `chmod` |
| `exec` | `cmd` (required), `desc`, `timeout` (`120`) | Any shell command |
| `sleep` | `seconds` (`1`) | Wait |

Paths, release IDs and excludes are quoted for the shell when they contain
special characters, so a path with spaces works. As a consequence, `$VAR` and
globs are not expanded in `fs/*` paths: use `exec` for that.

`composer` and `symfony` options can be set once per environment or globally
(`composer: { path: /usr/local/bin/composer }`).

---

## Custom tasks

```php
namespace App\Deployment;

use Mage\Task\AbstractTask;
use Mage\Task\Exception\ErrorException;
use Mage\Task\Exception\SkipException;

class MagicTask extends AbstractTask
{
    public function getName(): string { return 'magic'; }
    public function getDescription(): string { return '[Magic] Doing magic'; }

    public function execute(): bool
    {
        // $this->options holds the task options from .mage.yml
        // runCommand() runs locally or on the current host depending on the stage
        return $this->runtime->runCommand('echo magic')->isSuccessful();
    }
}
```

- Register the class in `custom_tasks`, or reference it by its class name in a stage.
- Throw `SkipException` to mark the task as skipped, `ErrorException` to fail with a message.
- Implement `ExecuteOnRollbackInterface` to run the task during `releases:rollback`.

---

## Exit codes

| Code | Meaning |
|---|---|
| `0` | Success |
| `7` | Deployment failed (task failure, invalid task, configuration error) |
| `9` | Uncaught error while starting `mage` |
| other non-zero | Error code of the failure (`releases:*` commands), e.g. `70` releases not enabled, `72` release not available, `80`/`85` releases could not be read, `100` unknown environment, `110` `host_path` missing, `120` host locked, `121` lock could not be removed |

---

## Planned features

Not implemented yet. The configuration shown is the intended design and may change.

### Shared files and directories (Releases)

Files and directories that must survive across releases live in
`host_path/shared/` and are symlinked into each new release by the new
`deploy/release/shared` task, added automatically after `deploy/tar/copy`.

```yaml
            shared:
                dirs:
                    - var/log
                    - public/uploads
                files:
                    - .env.local
```

The shared directory is created on first deploy; whatever the archive contains
at those paths is removed from the release before linking.

### Rollback to the previous release

`mage releases:rollback <env>` without a release ID goes back to the release
before the current one, on every host.

### Dry run

`mage deploy <env> --dry-run` prints every command it would run, stage by
stage, without running any. Commands whose output is needed (current git
branch, release list) are treated as successful with an empty output.

### Live output

With `-v`, each command is printed before it runs and its output is streamed
as it arrives.

### Parallel deployment

`parallel: true` runs the `on-deploy` stage on all hosts at the same time.
`on-release` stays sequential so the switch remains controlled.

### PHAR distribution

A self-contained `mage.phar`, built with Box and attached to each release,
avoids dependency conflicts with the application being deployed.
