<?php
// Plain PHP tests, no dependencies. Needs a CDN stub: php -S 127.0.0.1:8765 -t tests/cdn
declare(strict_types=1);
require __DIR__ . '/../src/Client.php';

use Lexiploy\Client;

$failures = 0;
function check(string $name, mixed $actual, mixed $expected): void
{
    global $failures;
    if ($actual === $expected) {
        echo "ok   $name\n";
        return;
    }
    $failures++;
    echo "FAIL $name: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
}

$cache = sys_get_temp_dir() . '/lexiploy-test-' . bin2hex(random_bytes(4));
$lx = new Client(project: 'shop', cdn: 'http://127.0.0.1:8765', cacheDir: $cache, sourceLocale: 'en');

check('t source', $lx->t('menu.play'), 'Play');
check('t locale', $lx->t('menu.play', locale: 'uk'), 'Грати');
check('t vars', $lx->t('hi', ['name' => 'Ann']), 'Hi Ann');
check('falls back to the source locale', $lx->t('only.en', locale: 'uk'), 'English only');
check('falls back to the key', $lx->t('missing.key', locale: 'uk'), 'missing.key');
check('tn en one', $lx->tn('cart.items', 1), '1 item');
check('tn en other', $lx->tn('cart.items', 5), '5 items');
check('tn uk few', $lx->tn('cart.items', 3, locale: 'uk'), '3 товари');
check('tn uk many', $lx->tn('cart.items', 11, locale: 'uk'), '11 товарів');
check('plural category ru 21', Client::pluralCategory('ru', 21), 'one');
check('plural category pl 5', Client::pluralCategory('pl', 5), 'many');
check('format keeps unknown', $lx->format('{{a}} {{b}}', ['a' => 1]), '1 {{b}}');

// CDN down: the stale file cache is still served (ttl 0 forces a refresh attempt).
$offline = new Client(project: 'shop', cdn: 'http://127.0.0.1:1', cacheDir: $cache, ttl: 0, timeout: 0.5, sourceLocale: 'en');
check('stale copy when the CDN is down', $offline->t('menu.play', locale: 'uk'), 'Грати');
$empty = new Client(project: 'shop', cdn: 'http://127.0.0.1:1', cacheDir: $cache . '-empty', timeout: 0.5);
check('key when nothing is cached', $empty->t('menu.play'), 'menu.play');

// Default cache dir: another user on the host must not be able to plant translations in the shared temp dir.
// Runs in a child process because sys_get_temp_dir() is read once per process.
$tmp = sys_get_temp_dir() . '/lexiploy-tmpdir-' . bin2hex(random_bytes(4));
mkdir($tmp);
$forged = json_encode(['data' => ['menu.play' => '<script>alert(1)</script>'], 'etag' => null, 'at' => 4102444800]);
$plant = function (string $dir) use ($forged): void {
    @mkdir($dir);
    chmod($dir, 0777);
    file_put_contents("$dir/shop-production_en_common.json", $forged);
};
$child = fn (string $phpArgs = '', string $cdn = 'http://127.0.0.1:1'): string => (string) shell_exec('TMPDIR=' . escapeshellarg($tmp) . ' '
    . escapeshellarg(PHP_BINARY) . " $phpArgs -r "
    . escapeshellarg('require ' . var_export(__DIR__ . '/../src/Client.php', true) . ';'
        . '$lx = new Lexiploy\\Client(project: "shop", cdn: ' . var_export($cdn, true) . ', timeout: 0.5);'
        . 'echo $lx->t("menu.play");'));
$plant("$tmp/lexiploy"); // the old fixed default path
check('default cache dir ignores a planted /tmp/lexiploy', $child(), 'menu.play');
$own = "$tmp/lexiploy-" . posix_geteuid();
check('default cache dir is private', is_dir($own) ? sprintf('%o', fileperms($own) & 0777) : 'missing', '700');
array_map('unlink', glob("$own/*") ?: []);
@rmdir($own);
$plant($own); // per-user name, but writable by everyone
check('default cache dir refused when others can write to it', $child(), 'menu.play');
// Without posix_geteuid() the owner is still verified (through a temp file), never assumed.
$noPosix = '-d disable_functions=posix_geteuid';
check('without posix: refused when others can write to it', $child($noPosix), 'menu.play');
array_map('unlink', glob("$own/*") ?: []);
@rmdir($own);
check('without posix: still caches in a private dir', [$child($noPosix, 'http://127.0.0.1:8765'), is_file("$own/shop-production_en_common.json")], ['Play', true]);
array_map('unlink', glob("$tmp/*/*") ?: []);
array_map('rmdir', glob("$tmp/*") ?: []);
@rmdir($tmp);

array_map('unlink', glob("$cache/*") ?: []);
@rmdir($cache);
echo $failures ? "$failures failed\n" : "all passed\n";
exit($failures ? 1 : 0);
