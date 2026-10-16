# Verification

## Checks on the published source

All 19 PHP files passed syntax validation with PHP 8.5.11. Portable regression tests passed 19 SOAP/authentication/configuration checks, 11 catalogue checks and eight transactional-import checks. These tests use synthetic fixtures and do not connect to production.

## Earlier implementation validation

The original implementation was also tested with native PHP 8.3 on Linux and with Apache/PHP on Windows. Recorded checks covered MariaDB transactions, approval/rejection, login, PNG upload, CSRF, SOAP, image delivery, registration CAPTCHA, attempt limits, old-password verification and session invalidation.

User administration passed 26 native assertions and 25 HTTP checks. Administrator notifications passed 15 assertions, including deduplication and current subscription/role checks. Native user/notification checks also passed against a separate disposable Linux MariaDB database. See tests/USER-ADMIN-RESULTS.json. Mail failure/retry used a capture transport without sending real messages during automated checks.

Migration validation compared the selected export and import field by field and checked that required logo files existed. A MediaPortal 2 client successfully retrieved SOAP mappings and displayed TV/radio logos in its guide. These are historical implementation results and do not substitute for validation of another deployment.

## Reproduction and limits

Use README.md for portable test commands. MariaDB suites require an explicitly disposable logomanager_verify_* database and private test settings. Do not use a production database. All deployment templates contain placeholders and require independent webserver/configuration validation.

This source publication did not rerun every historical HTTP, SMTP or client test. Passing individual checks is not a complete security guarantee. Review SECURITY-AUDIT.md and validate the intended PHP/MariaDB versions, TLS proxy, permissions, email transport and clients before production use.
