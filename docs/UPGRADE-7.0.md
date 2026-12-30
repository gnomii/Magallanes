# Upgrading from 6.0 to 7.0

Version 7 renames Magallanes to Hermod. Deployments work the same way: a project
without custom tasks can use the new PHAR without any change to its files. From version 5,
read [UPGRADE-6.0.md](UPGRADE-6.0.md) first.

| Before | Now | Former name |
|---|---|---|
| `gnomii/Magallanes` on GitHub | `gnomii/hermod` | Redirected by GitHub |
| `mage.phar` | `hermod.phar` | No longer published |
| `gnomii/magallanes` (Composer) | `gnomii/hermod` | Stays at version 6 |
| `vendor/bin/mage` | `vendor/bin/hermod` | Removed |
| `.mage.yaml`, `.mage.yml` | `.hermod.yaml` | Still read, with a warning |
| `magephp:` in that file | `hermod:` | Still read, with a warning |
| `Mage\` namespace | `Hermod\` | Removed |

## Configuration

Rename the file to `.hermod.yaml` and its `magephp` key to `hermod`. Check that
`exclude` and `.gitignore` do not name the old file. Version 6 does not read the
new names: rename them once every machine that deploys the project uses version 7.

## Custom tasks

Replace `Mage\` with `Hermod\` in the `use` statements, for example
`Mage\Task\AbstractTask` with `Hermod\Task\AbstractTask`.

## Composer

Change the URL of the repository to `https://github.com/gnomii/hermod`, then:

```bash
composer remove --dev gnomii/magallanes
composer require --dev gnomii/hermod:^7.0
```

## PHP Censor

Its `mage3` plugin only looks for a program named `mage` or `mage.phar`. Save
the PHAR under one of these names, in the folder where the plugin looks for it:

```bash
curl -fL -o mage https://github.com/gnomii/hermod/releases/latest/download/hermod.phar
chmod +x mage
```

## On the hosts

Nothing changes: the releases, `shared`, and the lock (`host_path/.mage.lock`)
keep their names, so versions 6 and 7 cannot deploy at the same time.
