<?php
// Lexiploy client for PHP 8.1+: i18next JSON from the Lexiploy CDN with caching.
// One file, no dependencies: composer require lexiploy/client, or download
// https://lexiploy.com/sdk/php/Lexiploy.php and require it.
//
//   $lx = new Lexiploy\Client(project: 'shop', cacheDir: __DIR__ . '/var/lexiploy');
//   echo $lx->t('menu.play', locale: 'uk');
//   echo $lx->t('mail.welcome.subject', ['name' => $user->name], 'de');
//   echo $lx->tn('cart.items', 3, locale: 'ru');                    // cart.items_few
//
// Caching, fastest first: APCu (if enabled) → files in $cacheDir → CDN.
// After $ttl seconds the file is revalidated with If-None-Match; if the CDN is down the stale
// copy keeps being served, so a Lexiploy outage never breaks the site. A request never waits
// for the CDN more than $timeout seconds. For WordPress/Joomla/Laravel use the same class;
// pass your framework's PSR-16 cache through $cache to share its storage.

namespace Lexiploy;

final class Client
{
    private array $memory = [];
    private bool $defaultCacheDir = false;
    private ?bool $cacheDirSafe = null;

    public function __construct(
        private string $project,
        private string $environment = 'production',
        private string $cdn = 'https://lexiploy.com',
        private ?string $cacheDir = null,
        private int $ttl = 60,
        private float $timeout = 2.0,
        private string $sourceLocale = 'en',
        private array $namespaces = ['common'],
        private ?object $cache = null, // PSR-16 CacheInterface (get/set)
    ) {
        if ($this->cacheDir === null) {
            // The system temp dir is shared by every user on the host (shared hosting). A fixed name such as
            // /tmp/lexiploy could be created by another user first and filled with forged translations, so the
            // default directory is per user, private, and refused if someone else owns it or can write to it.
            // It is resolved lazily in cacheDirUsable(), which fails closed when ownership cannot be verified.
            $this->defaultCacheDir = true;
        }
    }

    /** Translated string; {{var}} filled from $vars. Missing keys fall back to the source locale, then the key. */
    public function t(string $key, array $vars = [], ?string $locale = null, ?string $ns = null): string
    {
        $locale ??= $this->sourceLocale;
        $value = $this->lookup($key, $locale, $ns) ?? $this->lookup($key, $this->sourceLocale, $ns) ?? $key;
        return $this->format($value, $vars);
    }

    /** Plural form: key_one / key_few / key_many / key_other by CLDR rules; {{count}} is filled. */
    public function tn(string $key, int $count, array $vars = [], ?string $locale = null, ?string $ns = null): string
    {
        $locale ??= $this->sourceLocale;
        $vars['count'] = $count;
        $form = self::pluralCategory($locale, $count);
        foreach (["{$key}_{$form}", "{$key}_other", $key] as $candidate) {
            if ($this->lookup($candidate, $locale, $ns) !== null) {
                return $this->t($candidate, $vars, $locale, $ns);
            }
        }
        return $this->t($key, $vars, $locale, $ns);
    }

    /** All messages of one locale/namespace as a flat array. */
    public function messages(string $locale, string $ns = 'common'): array
    {
        $id = "{$this->environment}/{$locale}/{$ns}";
        if (isset($this->memory[$id])) {
            return $this->memory[$id];
        }
        $apcuKey = "lexiploy:{$this->project}:{$id}";
        if (function_exists('apcu_fetch')) {
            $hit = apcu_fetch($apcuKey, $ok);
            if ($ok) {
                return $this->memory[$id] = $hit;
            }
        }
        $entry = $this->readCache($id);
        if (!$entry || time() - $entry['at'] >= $this->ttl) {
            $entry = $this->refresh($locale, $ns, $entry) ?? $entry;
            if ($entry) {
                $this->writeCache($id, $entry);
            }
        }
        $data = $entry['data'] ?? [];
        if (function_exists('apcu_store')) {
            apcu_store($apcuKey, $data, $this->ttl);
        }
        return $this->memory[$id] = $data;
    }

    public function format(string $text, array $vars): string
    {
        return preg_replace_callback('/\{\{\s*([\w.-]+)\s*\}\}/', fn ($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], $text);
    }

    public static function pluralCategory(string $locale, int $n): string
    {
        $lang = strtolower(preg_split('/[-_]/', $locale)[0]);
        $m10 = $n % 10;
        $m100 = $n % 100;
        return match (true) {
            in_array($lang, ['ru', 'uk', 'be'], true) => $m10 === 1 && $m100 !== 11 ? 'one' : ($m10 >= 2 && $m10 <= 4 && ($m100 < 12 || $m100 > 14) ? 'few' : 'many'),
            $lang === 'pl' => $n === 1 ? 'one' : ($m10 >= 2 && $m10 <= 4 && ($m100 < 12 || $m100 > 14) ? 'few' : 'many'),
            in_array($lang, ['cs', 'sk'], true) => $n === 1 ? 'one' : ($n >= 2 && $n <= 4 ? 'few' : 'other'),
            in_array($lang, ['fr', 'pt'], true) => $n === 0 || $n === 1 ? 'one' : 'other',
            in_array($lang, ['ja', 'zh', 'ko', 'vi', 'th', 'id', 'tr'], true) => 'other',
            default => $n === 1 ? 'one' : 'other',
        };
    }

    private function lookup(string $key, string $locale, ?string $ns): ?string
    {
        foreach ($ns ? [$ns] : $this->namespaces as $namespace) {
            $messages = $this->messages($locale, $namespace);
            if (isset($messages[$key]) && is_string($messages[$key])) {
                return $messages[$key];
            }
        }
        return null;
    }

    private function refresh(string $locale, string $ns, ?array $previous): ?array
    {
        $url = rtrim($this->cdn, '/') . "/{$this->project}/{$this->environment}/latest/" . rawurlencode($locale) . '/' . rawurlencode($ns) . '.json';
        $headers = ['Accept: application/json'];
        if (!empty($previous['etag'])) {
            $headers[] = 'If-None-Match: ' . $previous['etag'];
        }
        $context = stream_context_create(['http' => ['timeout' => $this->timeout, 'ignore_errors' => true, 'header' => implode("\r\n", $headers)]]);
        $body = @file_get_contents($url, false, $context);
        $status = 0;
        $etag = null;
        // PHP 8.4+ has a function for this; $http_response_header is deprecated from 8.5.
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);
        foreach ($responseHeaders as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
                $status = (int) $m[1];
            } elseif (stripos($line, 'etag:') === 0) {
                $etag = trim(substr($line, 5));
            }
        }
        if ($status === 304 && $previous) {
            return ['data' => $previous['data'], 'etag' => $previous['etag'], 'at' => time()];
        }
        if ($status !== 200 || $body === false) {
            return null; // CDN down or not published: keep the stale copy
        }
        $data = json_decode($body, true);
        return is_array($data) ? ['data' => $data, 'etag' => $etag, 'at' => time()] : null;
    }

    private function readCache(string $id): ?array
    {
        if ($this->cache) {
            $value = $this->cache->get($this->cacheKey($id));
            return is_array($value) ? $value : null;
        }
        if (!$this->cacheDirUsable()) {
            return null;
        }
        $file = $this->cacheFile($id);
        if (!is_file($file)) {
            return null;
        }
        $value = json_decode((string) file_get_contents($file), true);
        return is_array($value) ? $value : null;
    }

    private function writeCache(string $id, array $entry): void
    {
        if ($this->cache) {
            $this->cache->set($this->cacheKey($id), $entry);
            return;
        }
        if (!$this->cacheDirUsable()) {
            return;
        }
        $file = $this->cacheFile($id);
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        // Write then rename, so concurrent requests never read a half-written file.
        $tmp = $file . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, json_encode($entry, JSON_UNESCAPED_UNICODE)) !== false) {
            @rename($tmp, $file);
        }
    }

    /** The default temp cache dir must be a real directory of this user that nobody else can write to. */
    /**
     * The default temp cache dir must be a real directory of this user that nobody else can write to.
     * Fails closed: if the owner cannot be verified (Windows, no way to learn our uid), the file cache is off
     * and only APCu/memory are used; pass an explicit cacheDir to get a file cache there.
     */
    private function cacheDirUsable(): bool
    {
        if (!$this->defaultCacheDir) {
            return true; // a directory chosen by the developer is trusted
        }
        if ($this->cacheDirSafe !== null) {
            return $this->cacheDirSafe;
        }
        $uid = DIRECTORY_SEPARATOR === '/' ? self::effectiveUid() : null;
        if ($uid === null) {
            return $this->cacheDirSafe = false;
        }
        $dir = rtrim(sys_get_temp_dir(), '/') . '/lexiploy-' . $uid;
        if (!file_exists($dir) && !is_link($dir)) {
            @mkdir($dir, 0700);
        }
        clearstatcache(true, $dir);
        $safe = is_dir($dir) && !is_link($dir) && fileowner($dir) === $uid && (fileperms($dir) & 0022) === 0;
        if ($safe) {
            $this->cacheDir = $dir;
        }
        return $this->cacheDirSafe = $safe;
    }

    /** Effective uid of this process: posix_geteuid(), else the owner of a temp file we create; null if unknown. */
    private static function effectiveUid(): ?int
    {
        if (function_exists('posix_geteuid')) {
            return posix_geteuid();
        }
        $probe = @tempnam(sys_get_temp_dir(), 'lexiploy-uid-');
        if ($probe === false) {
            return null;
        }
        clearstatcache(true, $probe);
        $uid = @fileowner($probe);
        @unlink($probe);
        return is_int($uid) ? $uid : null;
    }

    private function cacheKey(string $id): string
    {
        return 'lexiploy.' . preg_replace('/[^A-Za-z0-9_.]/', '_', "{$this->project}.{$id}");
    }

    private function cacheFile(string $id): string
    {
        return $this->cacheDir . '/' . preg_replace('/[^A-Za-z0-9_.-]/', '_', "{$this->project}-{$id}") . '.json';
    }
}
