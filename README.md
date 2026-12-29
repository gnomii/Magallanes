# Magallanes
![Linters](https://github.com/gnomii/Magallanes/actions/workflows/linters.yml/badge.svg?branch=master)
![Tests](https://github.com/gnomii/Magallanes/actions/workflows/tests.yml/badge.svg?branch=master)
![PHAR](https://github.com/gnomii/Magallanes/actions/workflows/phar.yml/badge.svg?branch=master)

### What's Magallanes?
**Magallanes** is a deployment tool made with PHP for PHP applications, simple to use and manage.
This is a maintained fork of [andres-montanez/Magallanes](https://github.com/andres-montanez/Magallanes)
for PHP 8.4+, with deployment locks, atomic releases, shared files, dry runs and live output.
The original project is archived.

The complete documentation (configuration, commands, tasks, exit codes) is in [docs/DOCS.md](docs/DOCS.md),
and the changes from the original project are in [CHANGELOG.md](CHANGELOG.md).
Coming from version 5? Read [docs/UPGRADE-6.0.md](docs/UPGRADE-6.0.md).

### Installing

#### As a PHAR (recommended)
`mage.phar` is attached to each [release](https://github.com/gnomii/Magallanes/releases). Its dependencies
are bundled and prefixed, so they never conflict with those of the application being deployed.

```bash
curl -LO https://github.com/gnomii/Magallanes/releases/latest/download/mage.phar
chmod +x mage.phar
./mage.phar version
```

To try the last build of the `master` branch that passed the tests, before it is released:

```bash
curl -LO https://github.com/gnomii/Magallanes/releases/download/nightly/mage.phar
```

Custom tasks are loaded through the project's own `vendor/autoload.php`, and can use the project's
dependencies, Symfony included: the copies bundled in the PHAR are prefixed and never mixed with them.
If the project also requires Magallanes with Composer, the `Mage\` classes of the PHAR are used.

#### With Composer
Add the repository and the dependency to your project's `composer.json`:

```json
    "repositories": [
        { "type": "vcs", "url": "https://github.com/gnomii/Magallanes" }
    ],
    "require-dev": {
        "gnomii/magallanes": "^6.0"
    }
```

Then use **Magallanes** from the vendor's bin:

```bash
vendor/bin/mage version
```

### Building the PHAR
With [Box](https://github.com/box-project/box) installed:

```bash
composer install --no-dev
box compile        # writes build/mage.phar
```

### Codename Endurance
Each new major version of **Magallanes** has a codename (like Ubuntu): version 3 was _Nostromo_, version 4
was _Discovery One_, version 5 was _Galactica_, and the current version is **_Endurance_**, after the ship that
looks for a new home for humanity in the movie Interstellar.
