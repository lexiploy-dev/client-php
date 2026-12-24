# Threat model: lexiploy/client (PHP)

A single-file library (`src/Client.php`, PHP 8.1+, no dependencies) used by PHP sites, WordPress, Joomla and
Laravel to read i18next translation JSON from the Lexiploy CDN. It caches in APCu, in files under `cacheDir`
(or a PSR-16 cache) and in memory, and fills `{{var}}` placeholders.

## In scope

- `src/Client.php`: `t`, `tn`, `messages`, `format`, `pluralCategory`, the CDN request in `refresh`, and the
  file/APCu/PSR-16 cache code.
- `.github/workflows/*`.

## Adversarial inputs

- `$locale` and `$ns` passed to `t()`, `tn()`, `messages()`. Sites often take the locale from `$_GET['lang']`,
  a cookie, the URL or `Accept-Language`.
- The CDN response: status line, headers (`ETag`) and body. The body is untrusted JSON of any shape and size.
- The cache directory when it is the default one in the shared system temp dir: other local users on shared
  hosting can create files and directories there.
- `$vars` passed to `t()` / `format()` (often user data).

## Trusted (out of scope)

- Constructor options set by the developer: `project`, `environment`, `cdn`, `cacheDir`, `ttl`, `timeout`,
  `namespaces`, `cache`. Pointing `cdn` at an internal or hostile URL is the developer's choice (not SSRF), and an
  explicit `cacheDir` is assumed to be private to the site.
- The content of the developer's own Lexiploy project.
- Escaping on output. The library returns plain strings; themes and templates must escape them (`esc_html()`,
  `htmlspecialchars()`, Blade `{{ }}`).
- APCu contents (the same PHP pool writes them) and the PSR-16 cache backend.

## Severity rubric

- Critical: code execution from CDN data or visitor input (e.g. `unserialize`, `include` of cache files,
  stream wrapper injection such as `phar://` or `php://` reaching `file_get_contents`).
- High: visitor input makes the site serve attacker-chosen translations to other visitors (shared cache
  poisoning), or writes files outside `cacheDir`.
- Medium: another local user plants or reads cache files of the default cache dir; visitor input makes the
  client fetch files outside the configured project/environment; visitor input fills APCu or the disk without
  bound.
- Low: warnings, notices or type errors on malformed CDN data; a request blocking longer than `timeout`;
  stale data served longer than intended.

## Useful proofs of concept

- A `check(...)` added to `tests/run.php` against the stub CDN (`php -S 127.0.0.1:8765 -t tests/cdn`). Add stub
  files under `tests/cdn/<project>/<environment>/latest/<locale>/<ns>.json` for crafted responses.
- For temp-dir issues: a child process started with `TMPDIR=<dir>` (as in the existing default cache dir tests),
  because `sys_get_temp_dir()` is read once per process.
- A short script that calls `t()` with a crafted `$locale` and prints the URL requested or the files created.
