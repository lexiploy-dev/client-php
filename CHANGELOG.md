# Changelog

## 1.0.0

First tagged version. If you downloaded `Lexiploy.php` before 25 December 2026, **replace it: this is a security fix**.

- Without `cacheDir` the file cache now lives in a private per-user directory (`lexiploy-<uid>` in the system temp dir).
  Before, it was the shared `/tmp/lexiploy`, where another user of the same host could plant forged translations.
  The directory is refused when someone else owns it or can write to it, or when the owner cannot be verified.
