# Patch guidelines

- Keep fixes narrow: change only what the vulnerability needs. No Composer dependencies; the library stays one
  file that works on PHP 8.1 to 8.5 and can be copied into a WordPress plugin as is.
- Keep the outage contract: a CDN failure never throws and the stale copy is served.
- Add a regression check to `tests/run.php` that fails before the fix and passes after.
- Run the tests:
  `php -l src/Client.php && (php -S 127.0.0.1:8765 -t tests/cdn >/dev/null 2>&1 &) && sleep 1 && php tests/run.php`.
  No formatter is configured; follow the existing style (PSR-12, 4 spaces, single quotes).
- Offline check: `docker build -f .oss-scanner/Dockerfile -t oss-client-php . && docker run --rm --network none oss-client-php`.
