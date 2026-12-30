# Hermod — Documentation

Hermod (`hermod`) deploys PHP applications to one or more hosts over SSH.
It was called Magallanes (`mage`) up to version 6.
This document covers version 7. To upgrade from version 6, see [UPGRADE-7.0.md](UPGRADE-7.0.md);
from version 5, see [UPGRADE-6.0.md](UPGRADE-6.0.md) first.

- [Requirements and installation](#requirements-and-installation)
- [Commands](#commands)
- [Configuration](#configuration)
- [Stages and strategies](#stages-and-strategies)
- [Built-in tasks](#built-in-tasks)
- [Custom tasks](#custom-tasks)
- [Exit codes](#exit-codes)

---

## Requirements and installation

- PHP 8.4 or later, `ssh`, `scp`, `tar` (releases) or `rsync` (no releases) on the machine that deploys.
- `ext-pcntl` is suggested: without it Ctrl-C does not clean up the hosts.
- `ext-posix` is suggested: without it the current user is read from `USERNAME`.

As a PHAR, attached to each release of the fork, with its dependencies bundled
and prefixed (`HermodVendor\`) so they never conflict with the project's own.
Only `Symfony\Component\Process` keeps its name, since custom tasks receive its
objects: the version of the PHAR is used, even if the project has another one.

```bash
curl -LO https://github.com/gnomii/hermod/releases/latest/download/hermod.phar
php hermod.phar version
```

The last build of the `master` branch that passed the tests is in the `nightly`
pre-release: `https://github.com/gnomii/hermod/releases/download/nightly/hermod.phar`.

Or with Composer (Symfony 7.4 or 8.x components, Monolog 3), from the fork's
repository declared as a `vcs` repository in the project's `composer.json`:

```bash
composer require --dev gnomii/hermod:^7.0
vendor/bin/hermod version
```

From the PHAR, custom tasks are loaded through the project's
`vendor/autoload.php` and can use the project's own dependencies. That file is
loaded only when a class of the project is needed; if it stops `hermod` (a file
calling `exit`), the command fails with the code `9`. If the project
also requires Hermod with Composer, the `Hermod\` classes of the PHAR win.

`hermod` reads `.hermod.yaml` from the current directory. The former names,
`.mage.yaml` then `.mage.yml`, are deprecated: they are still read, with a
warning on the error output, when there is no `.hermod.yaml`. So is the former
`magephp` key instead of `hermod`. After renaming the file, check that your `.gitignore` and `exclude`
lists do not name the old file.

---

## Commands

| Command | Description |
|---|---|
| `hermod deploy <env> [--branch=B \| --tag=T] [--dry-run]` | Deploy to every host of the environment. `--branch` and `--tag` are mutually exclusive, and win over the configuration; an empty value is refused. |
| `hermod check <env>` | Check that the environment is ready for a deployment, see below. |
| `hermod releases:list <env>` | List the releases on each host, with their branch or tag, commit and user, and mark the current one. Requires `releases`. |
| `hermod releases:rollback <env> [<release-id>] [--dry-run]` | Point `current` to an existing release on every host; without an ID, to the release before the current one. Only tasks implementing `ExecuteOnRollbackInterface` run. |
| `hermod deploy:unlock <env>` | Remove the deployment lock from every host, after a deployment that was killed. |
| `hermod config:dump` | Print the loaded configuration. |
| `hermod config:environments` | List the environments with their user, branch and hosts. |
| `hermod version` | Print the version. |

### Checking an environment

`hermod check <env>` looks for what would make a deployment fail, lists every
problem found and exits with `123` if there is any. It changes nothing in
`host_path`:

- the tasks of the environment exist, and this machine has the programs they use
  (`ssh`, `scp` or `rsync`, `tar`, `git`...);
- each host is reachable over SSH, and runs the commands with `sudo` if it is set;
- `host_path`, `releases` and `shared` are writable, or can be created; with
  `sudo` and `rsync`, `host_path` must be writable by `user` itself, since the
  copy does not use `sudo` (not checked with releases);
- `current` is a symbolic link or does not exist, and `mv` supports `-T` or `-h` (tried
  in a temporary folder of the host) unless `symlink_atomic` is `false`;
- no lock was left on the host;
- the hosts have the programs used by the built-in tasks (`composer`, `php`,
  `curl`, `tar`...). A program installed by the deployment itself is reported.

The commands of `exec` tasks, the branch or tag and the free disk space are not
checked. A custom task can name its programs, see [Custom tasks](#custom-tasks).

---

## Configuration

Everything lives under the `hermod` key of `.hermod.yaml`.

```yaml
hermod:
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
| `log_limit` | `30` | Number of log files kept in `log_dir`, not counting its subfolders. Projects with the same `log_dir` share this number: give each one its own folder. |
| `custom_tasks` | `[]` | Fully qualified class names of tasks to register. |
| `environments` | — | Map of environment name to its options (below). |
| `exclude`, `composer`, `symfony` | — | Can also be set globally; environment values are merged over them. |

### Environment options

| Option | Default | Description |
|---|---|---|
| `user` | current user | SSH user. |
| `hosts` | `[]` | Hosts, optionally `host:port`. |
| `host_path` | — | Deployment path on the hosts. **Required** when `hosts` is not empty. Variables are not expanded: `$` and backticks are refused. Spaces are allowed, except with openrsync (the `rsync` of macOS). |
| `branch` | — | Branch checked out locally before deploying, restored afterwards. |
| `tag` | — | Tag checked out locally before deploying. Wins over `branch`. |
| `releases` | `false` | Enables the Releases strategy. A number keeps that many releases; `true` keeps them all. |
| `symlink` | `current` | Name of the symlink pointing to the live release. |
| `symlink_atomic` | `true` | Switch the symlink atomically with `mv -T` (Linux) or `mv -h` (FreeBSD, macOS). Set `false` for hosts with neither. |
| `shared.dirs`, `shared.files` | none | Paths, relative to the release, kept across releases in `host_path/shared/` (releases only). |
| `lock` | `true` | Lock the hosts during `deploy` and `releases:rollback`. |
| `timeouts.rsync` | `3600` | Timeout in seconds of `deploy/rsync`, `0` for none. |
| `timeouts.extract` | `600` | Timeout in seconds of the archive extraction on the hosts, and of the linking of each `shared` entry. |
| `timeouts.release` | `60` | Timeout in seconds of the symlink switch. |
| `from` | `./` | Local directory to deploy. |
| `copyDirectory` | `false` | Releases: archive the content of `from` instead of the directory itself. |
| `exclude` | `[]` | Paths excluded from the archive / rsync. `.git` is always excluded, and the deployment lock with rsync. |
| `rsync` | `-avz` | Flags passed to `rsync` (no releases). |
| `tar_create` | `cfzp` | Flags to create the archive (`--force-local -c -z -p -f` on Windows). |
| `tar_create_path` | `tar` | Local `tar` binary. |
| `tar_extract` | `xfzop` | Flags to extract the archive on the hosts. |
| `tar_extract_path` | `tar` | Remote `tar` binary. |
| `sudo` | `false` | Run remote commands with `sudo`. Chained commands (`&&`, `;`, `\|`) run in a single `sudo sh -c '…'`, where `~` is still the home of `user`. |
| `ssh.port` | `22` | SSH port (overridden by `host:port`). |
| `ssh.flags` | `-q -o StrictHostKeyChecking=accept-new` | SSH flags, also used by `scp` and `rsync`. |
| `ssh.scp_flags` | `ssh.flags` | Flags for `scp` when they must differ. |
| `ssh.timeout` | `300` | Timeout in seconds of the `scp` copy. |
| `ssh.multiplex` | `false` | Share one SSH connection per host between the commands, see [Shared connections](#shared-connections). |
| `pre-deploy`, `on-deploy`, `on-release`, `post-release`, `post-deploy` | `[]` | Tasks of each stage. |

### Time zone

The log and the dates of `releases:list` use the `date.timezone` of `php.ini`
(the one of the command line), or UTC when it is not set. Release IDs are always
in UTC, so that they sort in the order of the deployments, whatever the machine
and the season: in Luxembourg, an ID is one hour behind the log in winter, two in
summer.

### Validation

`.hermod.yaml` is checked when `hermod` starts, before anything runs. Every problem
is reported at once:

- unknown options (typos such as `relases`), at any level;
- wrong types (`releases: "4"`, `sudo: "yes"`, `hosts: web1`…);
- invalid hosts (`web 1`, `web1:ssh`);
- `host_path` missing while `hosts` is not empty, or containing `$` or a backtick;
- stages that are not a list of tasks, task options that are not a map.

Task names are checked when the deployment starts, before anything runs. The
class of a custom task is only looked for when its stage starts, since
`pre-deploy` may install it. Options for custom tasks
belong in the task options (`- my/task: { option: value }`), not in the
environment.

### Host keys

Host keys are checked: a host is trusted the first time and saved in
`~/.ssh/known_hosts`, a changed key aborts the deployment. To skip the check
(not recommended), set `ssh.flags: '-q -o UserKnownHostsFile=/dev/null -o StrictHostKeyChecking=no'`.

### Shared connections

By default, each remote command opens its own SSH connection. With
`multiplex: true`, the first command to a host opens a connection, and the next
ones (`ssh`, `scp` and `rsync`) go through it:

```yaml
            ssh:
                multiplex: true
```

This saves the time of a connection per command; copying and extracting the
files takes as long as before. To know that time, run `time ssh user@host true`.

The final steps (going back after a failure, unlocking the hosts) use their own
connections, which Ctrl-C does not cut. Custom tasks that build their own `ssh`
command to the current host can add `$this->runtime->getSharedConnectionFlags()`
to its flags; never for another machine, the command would run on the current host.

The connections are closed when `hermod` ends. If `hermod` is killed, they close by
themselves after 60 seconds without a command. Each run has its own connections:
two deployments at the same time do not disturb each other.

The option has no effect on Windows, nor when the path of the temporary folder is
too long for a socket or contains special characters. `ControlMaster`,
`ControlPath` and `ControlPersist` given in `ssh.flags` are kept.

---

## Stages and strategies

| Stage | Runs | Where |
|---|---|---|
| `pre-deploy` | once | locally |
| `on-deploy` | once per host | remotely, inside `host_path` (or the new release) |
| `on-release` | once per host | remotely, inside the new release |
| `post-release` | once per host | remotely, inside the new release |
| `post-deploy` | once | locally |

The first failing task stops the deployment. A command that reaches its timeout
is a failed command. Then, on the way out:

1. with releases, if the symlink switch had started, every host already
   switched is pointed back to its previous release;
2. with releases, if the failure happened before the release was live
   (`on-deploy` or `on-release`), the incomplete `releases/<id>` folder is
   removed from the hosts (never during a rollback, nor on a host where the
   symlink still points to it). Its empty `releases/<id>.incomplete` marker
   stays until a later cleanup: a command still running on the host could create
   the folder again, and it must not pass for a good release;
3. the local tarball is removed and the original branch is checked out again; if
   that is not possible, the command to run by hand is shown;
4. the hosts are unlocked.

### Duration

The last line of `deploy` and `releases:rollback` tells how long the command
took, also after a failure: `Finished Hermod in 1 min 23 s`. It is written
to the log too. A dry run has no duration.

### Interrupting a deployment

Ctrl-C stops `deploy` and `releases:rollback` cleanly: the command in progress
finishes, no other one starts, then the steps above run. Press Ctrl-C again to
stop that command instead of waiting for it; `SIGTERM` (a cancelled CI job) and
`SIGHUP` (a closed terminal) do so at once. The first Ctrl-C is enough to stop a
copy (`scp`, `rsync`), and any remote command with `ssh.multiplex`: these
programs cannot be protected from it. A command stopped this way may go on
for a while on the host. The recovery itself is not interruptible. Once every
host is switched, the new release stays live.

This requires the `pcntl` extension, which does not exist on Windows: without
it, Ctrl-C stops `hermod` at once and `hermod deploy:unlock <env>` is needed.

### Deployment lock

Before anything runs, `deploy` and `releases:rollback` create
`host_path/.mage.lock` on every host (`mkdir`, atomic), with the local user and
the date in `.mage.lock/info`, followed by a token identifying the run: entries
of `hosts` with the same `host_path` share one lock. If a host is already locked, the command stops
and shows who holds the lock:

```
Host "web1" is locked by alice 2026-12-22T10:00:00Z. If no deployment is running,
remove the lock with "hermod deploy:unlock production".
```

The lock is removed at the end, whether the command succeeds or fails. Only a
killed process leaves it behind: `hermod deploy:unlock <env>` removes it. Set
`lock: false` to disable it. A lock that could not be removed at the end is
reported, without changing the exit code.

The hosts must be reachable before `pre-deploy`, and the SSH user (or `sudo`)
must be able to run `mkdir`, `echo`, `cat` and `rm` in `host_path`. Set
`lock: false` with an SSH key or a sudoers file limited to some commands, or if
`pre-deploy` opens the tunnel to the hosts.

### Dry run and live output

`--dry-run` (on `deploy` and `releases:rollback`) prints every command instead
of running it, prefixed by `[dry-run]`. Every command is taken as successful
with an empty output, so steps that depend on an output (current branch,
release cleanup) may differ from a real run. No lock is taken. The PHP
code of custom tasks still runs, see [Custom tasks](#custom-tasks). A rollback in
dry run needs an explicit release ID, since finding the previous one needs the
hosts.

With `-v`, on any command, each command is printed (`$ ...`) before it runs,
followed by its output as it arrives (`> ...`), under the task that runs it.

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
`current` (`mv -T` on Linux, `mv -h` on FreeBSD), so `current` never disappears.
On hosts whose `mv` has neither option, set `symlink_atomic: false` to use
`ln -snf` instead.

The option matters: `current` points to a folder, so a plain `mv` would follow it
and move the new link into the previous release, without any error, and the site
would stay on the old version. If `current` is a real folder instead of a symbolic
link, the switch fails and the folder is left untouched: move it away, then deploy
again.

Before the switch, the current release of every host is read; if a host cannot
answer, the deployment stops there, since there would be no way back.

Until it goes live, a release is marked by an empty file next to it,
`releases/<id>.incomplete`. A killed deployment leaves both behind: such a
release is refused by `releases:rollback`, shown as `[incomplete]` by
`releases:list`, and does not count for the cleanup,
which removes it once it is older than the releases kept.

The file `releases/<id>.info`, next to the release too, holds its ID, commit,
branch or tag, and the user who ran `hermod` (in a CI, the user of the runner).
`releases:list` shows them:

```
Release ID: 20261223101500 - Date: 2026-12-23 10:15:00 [2 hours ago] - main@1a2b3c4 by john [current]
```

The commit is read with `git` in the `from` directory, once the `pre-deploy`
tasks are done; `-dirty` means that files tracked by git were modified. Without
git only the user is shown, and nothing for the releases deployed by an older
version.

Other entries of `releases/` that are not numeric are ignored by the cleanup and by `releases:list`.

#### Shared files and directories

```yaml
            shared:
                dirs:
                    - var/log
                    - public/uploads
                files:
                    - .env.local
```

Each entry lives in `host_path/shared/` and is linked into every new release by
`deploy/release/shared`, added right after `deploy/tar/copy`. On the first
deployment that knows an entry, `shared/<path>` is initialized with what the
archive holds at that path (or created empty), through the temporary name
`shared/<path>.mage.tmp`; from then on, the copy in
`shared/` is the reference and the archive's version is replaced by the link.
Paths must be relative to the release, without `..`, and an entry cannot sit
inside another one (`var` and `var/log`): it would be deleted through the
other's link. For the same reason, the deployment fails if an entry is a symbolic
link in the release (other than to its own `shared/<path>`), or inside one: remove that link from the deployed files.

#### Rollback to the previous release

`hermod releases:rollback <env>` without an ID reads where `current` points on
each host and picks the newest release older than it, incomplete ones excluded.
If `current` does not point to a release, the command stops. If the hosts do not agree
on that release, nothing is changed and the command asks for an explicit ID.

---

## Built-in tasks

Tasks are listed by name; options go in a map: `- composer/install: { flags: '--no-dev' }`.
Paths of `fs/*` tasks and the `url` of `http/check` accept `%environment%`, `%host%` and `%release%`; `exec` accepts `%environment%` and `%release%`.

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
| `http/check` | `url` (required), `status` (`200`), `attempts` (`5`), `delay` (`2`), `timeout` (`5`), `flags` | Check that a URL answers with a status, see below |
| `sleep` | `seconds` (`1`) | Wait |

Paths, release IDs and excludes are quoted for the shell when they contain
special characters, so a path with spaces works. As a consequence, `$VAR` and
globs are not expanded in `fs/*` paths: use `exec` for that.

`composer` and `symfony` options can be set once per environment or globally
(`composer: { path: /usr/local/bin/composer }`).

#### Checking the site after the switch

```yaml
            on-release:
                - http/check: { url: 'http://localhost/health', flags: '-H "Host: example.com"' }
```

In `on-release`, the task runs right after the switch of each host: if the URL
does not answer with `status` after all the `attempts` (`delay` seconds apart,
`timeout` seconds each), every host goes back to its previous release. In
`post-release` or `post-deploy` a failure only stops the deployment, the new
release stays live.

The request is sent with `curl`, by the host in the stages run on the hosts, by
the machine that deploys in the others. `flags` are added to the command.
Redirects are not followed: expect the `status` of the redirect, or add `-L`.
The task is skipped by `releases:rollback`, since its failure would put back
online the release being left.

---

## Custom tasks

```php
namespace App\Deployment;

use Hermod\Task\AbstractTask;
use Hermod\Task\Exception\ErrorException;
use Hermod\Task\Exception\SkipException;

class MagicTask extends AbstractTask
{
    public function getName(): string { return 'magic'; }
    public function getDescription(): string { return '[Magic] Doing magic'; }

    public function execute(): bool
    {
        // $this->options holds the task options from .hermod.yaml
        // runCommand() runs locally or on the current host depending on the stage
        return $this->runtime->runCommand('echo magic')->isSuccessful();
    }
}
```

- Register the class in `custom_tasks`, or reference it by its class name in a stage.
- Throw `SkipException` to mark the task as skipped, `ErrorException` to fail with a message.
- `execute()` is also called with `--dry-run`, where only `runCommand()`, `runLocalCommand()` and
  `runRemoteCommand()` are neutralized. A task acting by itself (HTTP call, file written in PHP, its own
  `Process`) must check `$this->runtime->isDryRun()` first.
- Override `getRequiredTools()` to return the programs run by `runCommand()`, and `getRequiredLocalTools()` for
  those of `runLocalCommand()`: `hermod check` looks for them.
- Implement `ExecuteOnRollbackInterface` to run the task during `releases:rollback`.

---

## Exit codes

They are defined as constants of `Hermod\ExitCode`. `deploy` exits with `7`
whatever the cause (failed task, locked host, unknown environment...): the
cause is in its output and in the log. The other commands exit with the code of
their error.

| Code | Constant | Meaning |
|---|---|---|
| `0` | `SUCCESS` | Success |
| `7` | `DEPLOY_FAILED` | `deploy` failed, whatever the cause |
| `9` | `STARTUP_FAILED` | `.hermod.yaml` missing, unreadable, unparsable or invalid, or `log_dir` missing |
| `70` | `RELEASES_DISABLED` | A `releases:*` command on an environment without `releases` |
| `72` | `RELEASE_NOT_AVAILABLE` | The release to roll back to is not a release ID, is missing on a host, or never went live there |
| `73` | `NO_COMMON_PREVIOUS_RELEASE` | No hosts, or the hosts disagree on the previous release |
| `75` | `NO_PREVIOUS_RELEASE` | No release before the current one |
| `76` | `RELEASE_ID_REQUIRED` | `releases:rollback --dry-run` without a release ID |
| `80` | `RELEASES_UNREADABLE` | The list of releases could not be read on a host |
| `85` | `CURRENT_RELEASE_UNREADABLE` | The current release could not be read on a host |
| `100` | `UNKNOWN_ENVIRONMENT` | Unknown environment |
| `110` | `HOST_PATH_MISSING` | `host_path` missing in an environment with hosts |
| `120` | `HOST_LOCKED` | A host is locked by another deployment |
| `121` | `UNLOCK_FAILED` | The lock could not be removed from a host |
| `122` | `INTERRUPTED` | `releases:rollback` was stopped by Ctrl-C or a signal |
| `123` | `CHECK_FAILED` | `check` found something that would make a deployment fail |
