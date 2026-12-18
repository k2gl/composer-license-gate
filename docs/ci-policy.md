# Enforcing a dependency license policy in CI

Install the plugin as a development dependency and explicitly allow it in the
root project's Composer configuration:

```bash
composer config allow-plugins.k2gl/composer-license-gate true
composer require --dev k2gl/composer-license-gate
```

Start with `mode: warn` in `extra.k2gl-license-gate` while reviewing the licenses
reported by the plugin. Once the allowed licenses and any reviewed package
exceptions have been recorded in the root `composer.json`, use `mode: enforce`.

Run the following command in the dependency verification job:

```bash
composer install --no-interaction --prefer-dist
```

Keep plugins and scripts enabled, and install development dependencies so the
gate can check every dependency in that job. An unchanged lock file is checked
on subsequent installs, including after a license policy change. A violation in
enforce mode fails the Composer command and therefore the CI job.

Review exceptions explicitly, particularly for packages that declare multiple
license choices. See [configuration](../README.md#configure) for allow-lists,
deny-lists, package exceptions and missing license handling.
