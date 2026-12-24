# Security policy

## Supported versions

Only the latest release of `lexiploy/client` on Packagist (and the copy served at
https://lexiploy.com/sdk/php/Lexiploy.php) gets security fixes. Upgrade to the newest version before reporting.

| Version | Supported |
|---|---|
| latest | yes |
| older | no |

## Reporting a vulnerability

Please do not open a public issue. Report privately through either:

- GitHub private vulnerability reporting: https://github.com/lexiploy-dev/client-php/security/advisories/new
- Email: security@lexiploy.com

Include the PHP version, a minimal reproducer (a short PHP script or a failing check in `tests/run.php`) and the
impact you expect.

## What to expect

- Acknowledgement within 3 working days.
- An assessment and a planned fix date within 10 working days.
- A fixed release and a GitHub security advisory, crediting you unless you ask us not to.

The threat model used for triage is in [.oss-scanner/threat_model.md](.oss-scanner/threat_model.md).
