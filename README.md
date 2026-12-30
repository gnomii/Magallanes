# Hermod
![Linters](https://github.com/gnomii/hermod/actions/workflows/linters.yml/badge.svg?branch=master)
![Tests](https://github.com/gnomii/hermod/actions/workflows/tests.yml/badge.svg?branch=master)
![PHAR](https://github.com/gnomii/hermod/actions/workflows/phar.yml/badge.svg?branch=master)

### What's Hermod?
**Hermod** is a deployment tool made with PHP for PHP applications, simple to use and manage.
It is named after the messenger of the gods in Norse mythology.

Hermod was called Magallanes (`mage`) up to version 6. It is a maintained fork of
[andres-montanez/Magallanes](https://github.com/andres-montanez/Magallanes), created by Andrés Montañez,
for PHP 8.4+, with deployment locks, atomic releases, shared files, dry runs and live output.
The original project is archived.

The complete documentation (configuration, commands, tasks, exit codes) is in [docs/DOCS.md](docs/DOCS.md),
and the changes from the original project are in [CHANGELOG.md](CHANGELOG.md).
Coming from Magallanes 6? Read [docs/UPGRADE-7.0.md](docs/UPGRADE-7.0.md). From version 5, read
[docs/UPGRADE-6.0.md](docs/UPGRADE-6.0.md) first.

### Installing

#### As a PHAR (recommended)
`hermod.phar` is attached to each [release](https://github.com/gnomii/hermod/releases). Its dependencies
are bundled and prefixed, so they never conflict with those of the application being deployed.

```bash
curl -LO https://github.com/gnomii/hermod/releases/latest/download/hermod.phar
chmod +x hermod.phar
./hermod.phar version
```

`mage.phar`, attached to the releases too, is the same file under its former name, for the tools that look for it,
such as PHP Censor.

To try the last build of the `master` branch that passed the tests, before it is released:

```bash
curl -LO https://github.com/gnomii/hermod/releases/download/nightly/hermod.phar
```

Custom tasks are loaded through the project's own `vendor/autoload.php`, and can use the project's
dependencies, Symfony included: the copies bundled in the PHAR are prefixed and never mixed with them.
If the project also requires Hermod with Composer, the `Hermod\` classes of the PHAR are used.

#### With Composer
Add the repository and the dependency to your project's `composer.json`:

```json
    "repositories": [
        { "type": "vcs", "url": "https://github.com/gnomii/hermod" }
    ],
    "require-dev": {
        "gnomii/hermod": "^7.0"
    }
```

Then use **Hermod** from the vendor's bin:

```bash
vendor/bin/hermod version
```

### Building the PHAR
With [Box](https://github.com/box-project/box) installed:

```bash
composer install --no-dev
box compile        # writes build/hermod.phar
```

### Codename Sleipnir
Each new major version has a codename (like Ubuntu): version 3 was _Nostromo_, version 4 was _Discovery One_,
version 5 was _Galactica_, version 6 was _Endurance_, and the current version is **_Sleipnir_**, the eight-legged
horse that Hermod rides to carry the message of the gods.
