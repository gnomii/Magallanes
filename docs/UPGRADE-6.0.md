# Upgrading from 5.0 to 6.0

Version 6 is the first release of the fork. The configuration keeps the same
structure and custom tasks keep the same `Mage\` namespace: most projects only
have to go through the checks below.

## In short

1. Use PHP 8.4 or later on the machine that deploys. The hosts can keep another version.
2. Install version 6 next to version 5, without replacing it.
3. In a copy of the project, run `mage check <env>`: it validates the
   configuration, connects to the hosts and lists what would make a deployment
   fail, without changing anything.
4. Run `mage deploy <env> --dry-run` and read the commands. The PHP code of
   custom tasks does run, see [Custom tasks](DOCS.md#custom-tasks).
5. Deploy to a development environment first.

## Installation

With the PHAR, nothing changes in the project.

With Composer, the package is now `gnomii/magallanes`. It replaces
`andres-montanez/magallanes`; both cannot be installed together. Declare the
repository as explained in the [README](../README.md#with-composer), then:

```bash
composer remove --dev andres-montanez/magallanes
composer require --dev gnomii/magallanes:^6.0
```

## Configuration

| Before | Now | What to do |
|---|---|---|
| `.mage.yml` | `.mage.yaml` | Rename the file. The former name still works, with a warning. Check that `exclude` and `.gitignore` do not name the old file. |
| Unknown options and wrong types were ignored | They stop `mage`, with the list of problems | Fix what is listed. Options of custom tasks go in the task options, not in the environment. |
| `host_path` could be missing | Required when there are `hosts` | Add it. |
| `$VAR` and backticks were expanded in `host_path` | Refused | Write the full path. |
| `$VAR` was expanded in the paths of the `fs/*` tasks | Taken as is | Write the full path, or use the `exec` task. |
| `releases: true` removed old releases | It keeps them all | Give the number of releases to keep: `releases: 5`. |
| `tag` and `branch` together | `tag` wins | Keep only one of them. |

## Remote commands

In a remote command, such as one of the `exec` task, `$`, backticks and `\` now
reach the host as they are written. Before, the machine that deploys interpreted
them first. Remove the backslashes that were there to prevent it:

```yaml
# 5.0
- exec: { cmd: 'echo \$HOME', desc: 'Home of the host' }
# 6.0
- exec: { cmd: 'echo $HOME', desc: 'Home of the host' }
```

With `sudo: true`, chained commands (`&&`, `;`, `|`) all run with `sudo`, through
`sudo sh -c`. Before, only the first one did. A `sudoers` file limited to some
commands may have to be changed.

## Connection to the hosts

- **Host keys are checked.** An unknown host is trusted the first time and saved
  in `~/.ssh/known_hosts`; a changed key stops the deployment. The user that
  deploys must be able to write this file. After reinstalling a host, remove its
  old key with `ssh-keygen -R <host>`. To skip the check, see
  [Host keys](DOCS.md#host-keys).
- **Hosts are locked** with `host_path/.mage.lock` before anything runs. They must
  be reachable before `pre-deploy`, and the SSH user must be able to write in
  `host_path`. Set `lock: false` if `pre-deploy` opens the tunnel to the hosts.
  After a killed `mage`, run `mage deploy:unlock <env>`.
- **Long steps have a timeout**: 3600 s for `rsync`, 600 s to extract the
  archive, 60 s to switch the release. Change them with
  [`timeouts`](DOCS.md#environment-options).

## Scripts and continuous integration

- `releases:list` and `releases:rollback` no longer exit with `0` when they fail.
- A missing or invalid configuration exits with `9` (it was `1`). All the codes
  are in [Exit codes](DOCS.md#exit-codes).
- The last line of `deploy` and `releases:rollback` ends with the duration:
  `Finished Magallanes in 12.3 s`.
- The log follows the `date.timezone` of `php.ini`; it was in UTC. Release IDs
  are still in UTC.

## Going back to version 5

Releases are stored the same way, with a few more files next to them
(`releases/<id>.info`, `releases/<id>.incomplete`). Before deploying again with
version 5, check that no `.mage.lock` is left in `host_path`, that the
configuration is still named `.mage.yml` and that it has no option of version 6.

Version 5 takes every entry of `releases/` for a release: remove these `.info`
and `.incomplete` files first, or its cleanup would count them and could remove
the wrong releases.
