CHANGELOG for 5.X
=================

* mageng (unreleased)
  * **BC break**: PHP 8.4 minimum.
  * Dependencies: Symfony `^7.4 || ^8.0`, Monolog 3; dev tools PHPUnit 13, PHPStan 2, PHP_CodeSniffer 4.
  * **BC break**: default SSH flags now check host keys (`-q -o StrictHostKeyChecking=accept-new`): unknown hosts are trusted on first use and saved in `~/.ssh/known_hosts`, a changed host key aborts the deployment. Set `ssh.flags` to restore the old behaviour.
  * **BC break**: `host_path` is required when an environment has hosts; deploying without it fails before running anything.
  * **BC break**: with `releases: true` (no number) old releases are no longer considered for cleanup, the `deploy/release/cleanup` task is skipped. Use a number to keep N releases.
  * Fix: remote commands are fully escaped for the local shell (`$`, backticks, `\` were interpreted locally before being sent over SSH).
  * Fix: `releases:rollback` and `releases:list` no longer exit with code 0 on failure.
  * Fix: a failed deployment now removes the local tarball and checks out the original branch again.
  * Fix: release cleanup and `releases:list` ignore entries of the `releases` folder that are not releases.
  * Fix: `git/change-branch` restores a detached HEAD, and a configured `tag` wins over a configured `branch`.
  * Fix: an empty `.mage.yml` is reported as an invalid configuration instead of a PHP TypeError.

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
