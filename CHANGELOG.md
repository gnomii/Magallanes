CHANGELOG
=========

* 7.0.0 (2026-12-30)
  * Magallanes is now **Hermod**, codename Sleipnir. The repository is [gnomii/hermod](https://github.com/gnomii/hermod). To upgrade from version 6, see [docs/UPGRADE-7.0.md](docs/UPGRADE-7.0.md).
  * **BC break**: the namespace is `Hermod\` instead of `Mage\`: custom tasks must be adapted. `Mage\Mage` is `Hermod\Hermod`, `Mage\MageApplication` is `Hermod\HermodApplication`.
  * **BC break**: the Composer package is `gnomii/hermod`, and its command `vendor/bin/hermod`. It no longer replaces `andres-montanez/magallanes`, whose namespace it does not provide.
  * **BC break**: the PHAR is `hermod.phar`, `mage.phar` is no longer published. PHP Censor only looks for `mage` or `mage.phar`: save the file under one of these names.
  * The configuration is read from the `hermod` key of `.hermod.yaml`. `.mage.yaml`, `.mage.yml` and the `magephp` key are deprecated: they still work, with a warning on the error output.
  * On the hosts, the lock is still `.mage.lock`, so that versions 6 and 7 cannot deploy at the same time.

* 6.0.1 (2026-12-30)
  * Fix: the cleanup of old logs (`log_limit`) no longer removes the `.log` files of the subfolders of `log_dir`, which may belong to other projects.
  * New: the log of `deploy` and `releases:rollback` starts with the version of Magallanes.
  * Fix: on FreeBSD, `-v` no longer shows `mv: illegal option -- T` when the release is switched. This error is expected there, and only shown if the switch fails.

* 6.0.0 (2026-12-29)
  * First release of the fork [gnomii/Magallanes](https://github.com/gnomii/Magallanes), codename Endurance. To upgrade from version 5, see [docs/UPGRADE-6.0.md](docs/UPGRADE-6.0.md).
  * **BC break**: the Composer package is `gnomii/magallanes`; it replaces `andres-montanez/magallanes`. The `Mage\` namespace does not change.
  * **BC break**: PHP 8.4 minimum.
  * Dependencies: Symfony `^7.4 || ^8.0`, Monolog 3; dev tools PHPUnit 13, PHPStan 2, PHP_CodeSniffer 4.
  * **BC break**: default SSH flags now check host keys (`-q -o StrictHostKeyChecking=accept-new`): unknown hosts are trusted on first use and saved in `~/.ssh/known_hosts`, a changed host key aborts the deployment. Set `ssh.flags` to restore the old behaviour.
  * **BC break**: `host_path` is required when an environment has hosts; deploying without it fails before running anything.
  * **BC break**: with `releases: true` (no number) old releases are no longer considered for cleanup, the `deploy/release/cleanup` task is skipped. Use a number to keep N releases.
  * Fix: remote commands are fully escaped for the local shell (`$`, backticks, `\` were interpreted locally before being sent over SSH). On Windows, they are quoted the way Symfony Process expects, so that `cmd.exe` interprets nothing in them.
  * Fix: `releases:rollback` and `releases:list` no longer exit with code 0 on failure.
  * Fix: a failed deployment now removes the local tarball and checks out the original branch again.
  * Fix: release cleanup and `releases:list` ignore entries of the `releases` folder that are not releases.
  * Fix: `git/change-branch` restores a detached HEAD, and a configured `tag` wins over a configured `branch`. The `--branch` option wins over a configured `tag`.
  * Fix: an empty `--branch` or `--tag` (unset variable of a CI) is refused instead of deploying the current checkout.
  * Fix: a built-in task written with options (`git/change-branch: { path: ... }`) is no longer added a second time by the strategies.
  * Fix: a deployment no longer crashes after the switch when `composer install --no-dev` removes Magallanes itself.
  * **BC break**: `.mage.yaml` is validated on startup: unknown options, wrong types and invalid hosts stop `mage` with the list of problems.
  * **BC break**: `fs/*` paths are quoted only when needed, with single quotes: `$VAR` is no longer expanded in them.
  * `sudo: true` runs chained commands (`&&`, `;`, `|`) in a single `sudo sh -c`; it previously applied to the first command only (and broke the release symlink). `~` stays the home of the SSH user in them.
  * Paths, release IDs, excludes and the `scp`/`rsync` targets are quoted for the shell: `host_path` and `from` may contain spaces (`host_path` with spaces does not work with openrsync, the `rsync` of macOS).
  * **BC break**: `host_path` cannot contain `$` nor backticks, the configuration is refused: it is quoted for the shell, so variables are no longer expanded in it.
  * `releases:list` reads the configured `symlink` instead of always `current`.
  * Tasks are fresh instances on each use: options no longer carry over between two uses of the same task.
  * Commands run through a `CommandRunnerInterface`, settable on the `Runtime`.
  * New: `deploy` and `releases:rollback` lock the hosts (`host_path/.mage.lock`); a locked host stops the command before anything runs. `deploy/rsync` excludes the lock, so `--delete` keeps it. New `deploy:unlock <env>` command, new `lock` option (default `true`). Entries of `hosts` with the same `host_path` share one lock.
  * **BC break**: because of that lock, the hosts must be reachable before `pre-deploy` and the SSH user must be able to run `mkdir`, `echo`, `cat` and `rm` in `host_path`. For an SSH key or a sudoers file limited to some commands, or a tunnel opened in `pre-deploy`, set `lock: false`.
  * New: the release symlink is switched atomically (`ln -sfn` aside, then `mv -T` on Linux or `mv -h` on FreeBSD). New `symlink_atomic` option (default `true`, set `false` for hosts whose `mv` has neither).
  * New: when the symlink switch fails, the hosts already switched are pointed back to their previous release; a deployment failing before its release is live removes the incomplete release from the hosts, unless `current` still points to it. A host whose current release cannot be read stops the deployment before the switch.
  * **BC break**: long running steps have finite default timeouts (`rsync` 3600 s, symlink switch 60 s, archive extraction 600 s), configurable with the new `timeouts` option (`0` for none).
  * Fix: no PHP deprecation when the `Runtime` has no environment set.
  * New: `shared` option (`dirs`, `files`) with the releases strategy, linked from `host_path/shared/` by the new `deploy/release/shared` task; on first use an entry is initialized from the archive, through a temporary name so that an interrupted copy is never taken for the shared data. An entry that is a symbolic link in the release, or inside one, is refused.
  * New: `releases:rollback <env>` without a release ID goes back to the release before the current one, if all hosts agree on it and `current` points to a release.
  * New: a release that never went live is marked on the hosts with `releases/<id>.incomplete`; `releases:rollback` refuses it, `releases:list` shows it as `[incomplete]` and the cleanup does not count it.
  * Change: a command stopped by its timeout or by a signal is a failed command, logged as such, instead of an exception that skipped the recovery and left the hosts locked.
  * Fix: `releases:rollback` compares release IDs strictly and ignores spaces around the given ID.
  * New: `--dry-run` on `deploy` and `releases:rollback` prints the commands without running them. The PHP code of custom tasks still runs: they can check `$this->runtime->isDryRun()`.
  * New: with `-v`, every command is printed before it runs, followed by its output as it arrives.
  * New: `mage.phar`, built with Box and attached to each GitHub release; its dependencies are prefixed so they cannot conflict with the project's, except Symfony Process, which custom tasks may name in their types. Custom tasks are loaded through the project's `vendor/autoload.php`, only when a class of the project is needed; a project that stops `mage` while loading is an error (exit code `9`).
  * New: exit codes are constants of `Mage\ExitCode`. "Current release unreadable" is `85` for every command.
  * Change: a missing, unparsable or invalid `.mage.yaml` exits with `9` (was `1`).
  * Change: `declare(strict_types=1)` in every file, PHPStan at level `max`.
  * Change: commands are declared with `#[AsCommand]` and registered from an explicit list instead of being discovered on disk.
  * Change: task options are typed `array<string, mixed>`; options of the built-in tasks are read as strings.
  * Change: CI uses `shivammathur/setup-php`, tests PHP 8.4 / 8.5 and the lowest dependencies, runs `composer audit`, and builds the PHAR.
  * Fix: an empty `.mage.yaml` is reported as an invalid configuration instead of a PHP TypeError.
  * New: Ctrl-C during `deploy` and `releases:rollback` lets the current command finish, then recovers and unlocks the hosts as after a failure; a second Ctrl-C, or `SIGTERM`, stops the command first. Requires the `pcntl` extension.
  * New: `http/check` task: in `on-release`, the hosts go back to their previous release when the site does not answer as expected after the switch.
  * New: `releases:list` shows the branch or tag, the commit and the user of each release, kept on the hosts in `releases/<id>.info`.
  * New: `mage check <env>` lists what would make a deployment fail: SSH connection, write access, lock, missing programs, unknown tasks. Custom tasks can name their programs with `getRequiredTools()` and `getRequiredLocalTools()`.
  * New: `ssh.multiplex` option (default `false`): the commands of a run share one SSH connection per host, closed at the end.
  * Change: the release cleanup removes the old releases with one command, and so does `deploy/release/shared` for all its entries. Each entry is checked again right before it is linked.
  * Fix: a release that could not be entirely removed keeps its `.incomplete` marker, so that `releases:rollback` refuses it.
  * Fix: a command stopped by its timeout or by a signal is stopped with all the processes it started; Ctrl-C during `scp` or `rsync` stops the copy at once.
  * Fix: text printed by the shell of a host when it starts no longer breaks the way back to the previous release, nor hides a refused `shared` entry.
  * Fix: the switch is checked after `mv`, works for users whose shell is `fish`, and refuses a real folder in place of the symlink with `symlink_atomic: false` too.
  * Fix: `exclude: ./file` had no effect with `rsync`, the file was sent to the hosts. Files already there have to be removed by hand.
  * Fix: a `host_path` starting with `~/` may contain spaces and accents.
  * Fix: with `sudo: true` and `rsync`, a new `host_path` is created by the SSH user when possible. For a folder already created by root, run `chown` on the host.
  * Fix: a log that cannot be written (full disk) no longer prevents from recovering and unlocking the hosts, and a lock that could not be removed is reported.
  * Fix: a misspelled task stops `deploy` and `releases:rollback` before anything runs, instead of when its stage starts.
  * Fix: a failed deployment that cannot check out the original branch again says so.
  * Fix: with `sudo: true` and `rsync`, `mage check` tells when the SSH user cannot write in `host_path`.
  * Fix: Ctrl-C during `check`, `releases:list` or `deploy:unlock` never exits with `0`, whatever the version of Symfony. `mage` starts without the `phar` extension.
  * New: the last line of `deploy` and `releases:rollback` tells how long the command took, also after a failure: `Finished Magallanes in 1 min 23 s`.
  * Change: the log (lines and file name) and the dates of `releases:list` follow the `date.timezone` of `php.ini` instead of always being in UTC. Release IDs stay in UTC.
  * **Deprecated**: the configuration file is now `.mage.yaml`. `.mage.yml` is still read, with a warning, when there is no `.mage.yaml`; if both exist, `.mage.yml` is ignored.

* 5.0.0 (2022-04-15)
  * v5 series release.
  * Refactored for Symfony 6 and PHP 8.
  * Added strong types.
  * Removed task `composer/self-update`.
  * Allow `exec` task to interpolate `%environment%` and `%release%`.
  * Added new `sleep` task to day execution [PR#414].
  * Added new `symlink` option to define the name of symbolic link on the Release [PR#425].
  * Improved Windows compatibility [PR#427].
  * Added new `log_limit` option to limit how many logs are kept [Issue#403].
  * Add new deploy option `--tag` to specify deploying a specific tag [Issue#192] [Issue#315].
  * Added new `scp_flags` option for the `scp` command when SSH flags are incompatible with [Issue#439].
