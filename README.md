# Lexiploy client for PHP

Reads i18next translations from the [Lexiploy](https://lexiploy.com) CDN. One file, PHP 8.1+, no dependencies.
Works in plain PHP, WordPress, Joomla and Laravel.

Download [src/Client.php](src/Client.php) (also at https://lexiploy.com/sdk/php/Lexiploy.php) and require it:

```php
require __DIR__ . '/Client.php';
```

The package is not on Packagist yet. Do not install a package with a similar name from there: it is not ours.

```php
$lx = new Lexiploy\Client(project: 'shop', cacheDir: __DIR__ . '/var/lexiploy', sourceLocale: 'en');
echo $lx->t('menu.play', locale: 'uk');
echo $lx->t('mail.welcome.subject', ['name' => $user->name], 'de');
echo $lx->tn('cart.items', 3, locale: 'ru');   // cart.items_few
```

- Cache, fastest first: APCu (if enabled) → files in `cacheDir` (or your PSR-16 cache via `cache:`) → CDN.
  Without `cacheDir` the files go to a private per-user directory in the system temp dir (`lexiploy-<uid>`);
  it is skipped if another user owns it or can write to it, or if the owner cannot be checked (Windows):
  then pass `cacheDir` to keep a file cache.
- Every `ttl` seconds (60) the file is revalidated with `If-None-Match`. If the CDN is down the stale copy is served,
  and a request never waits longer than `timeout` (2 s), so a Lexiploy outage cannot take the site down.
- Missing keys fall back to the source locale, then to the key itself.
- Plurals follow CLDR rules for common languages (`_one`, `_few`, `_many`, `_other`).

For gettext `.po` files (WordPress themes and plugins) use `lexiploy pull --to po` from the
[Lexiploy CLI](https://github.com/lexiploy-dev/cli). Full guide: https://lexiploy.com/integrate.md

## Tests

```sh
php -S 127.0.0.1:8765 -t tests/cdn &
php tests/run.php
```

## License

MIT, see [LICENSE](LICENSE).
