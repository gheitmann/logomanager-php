# LogoManager security review

Recorded on 14 October 2026. The new PHP application was reviewed in local XAMPP with Apache, PHP 8.5.11 and MariaDB 13.0.2. Production was not changed during that local review. This was source review with targeted local functional tests, not a complete assessment of the later Linux production environment.

## Findings and implemented improvements

- Password changes invalidate other sessions for the same account. The current session receives a new ID and CSRF token; older sessions must log in again.
- Login, registration, password changes and suggestions have server-side attempt limits. Registration additionally uses a single-use, time-limited image CAPTCHA and honeypot. New passwords are limited to 12–72 bytes; NUL characters are rejected.
- Role checks and CSRF protection guard writes. SQL uses prepared statements and HTML output is escaped. SOAP XML containing external entities was explicitly tested.
- PNG uploads are checked for size, dimensions and decodability, then re-encoded. Public image paths accept only GUID filenames.
- Apache blocks access to private application files. Security headers restrict content/embedding, disable MIME sniffing and remove the PHP version header. Session cookies use HttpOnly and SameSite=Lax.
- Suggestion notifications use fixed, validated email addresses and a transactional queue. Mail errors do not lose suggestions or their images.

## Evidence

- 16 HTTP security checks passed: headers, cookies, private paths, anonymous account access, HTML escaping, CSRF and XML external entities.
- 17 account-management checks passed: CAPTCHA, honeypot, attempt limits, old-password verification, confirmation, successful password change and invalidation of a second session.
- 15 Apache/PHP/MariaDB end-to-end checks passed: login, upload, approval/rejection, CSRF, SOAP and image delivery.
- Mail failure/retry was tested with a local SMTP capture server: the suggestion remained, one message was accepted, and completed jobs were not sent again. No external test email was sent.
- Earlier checks passed: 19 basic, 11 catalogue, eight import and 17 native MariaDB checks. All 18,568 selected imported records were compared field by field; no required original images were missing.

## Before production release

1. Replace legacy MD5 password hashes for imported accounts. Successful login automatically upgrades suitable old passwords; forced replacement is not implemented. Remove local test credentials or replace them with strong private credentials before publication.
2. Use HTTPS with `SESSION_SECURE=1`. Independently test Linux webserver/PHP-FPM configuration, file permissions, backups/restores and a real MediaPortal client.
3. Registration is disabled in the production template. Consider stronger distributed-bot protection and email verification before enabling it publicly; the simple CAPTCHA and local attempt limits do not provide complete protection. Password reset is not implemented.
4. Test the target server's mail transport and actual delivery. Configure the documented retry job. No relay is reachable in local XAMPP, so actual delivery was not confirmed there.
5. Keep migration files containing user information and password hashes outside the webroot with restrictive permissions, or remove them after migration.

The local review did not test concurrent approvals from multiple processes, production nginx/PHP-FPM deployment, external delivery or the old server's entire infrastructure. Passing individual checks does not guarantee complete security.

## Addendum: server migration

The new version was subsequently deployed on Ubuntu 24.04 with nginx, PHP-FPM, MariaDB and Exim4; see `SERVER-MIGRATION.md`. Public HTTP login was explicitly requested and enabled (`SESSION_SECURE=0`); HTTPS remained available. This is a documented deviation from the HTTPS recommendation. Five imported accounts still required modernization of their legacy password hashes at that recorded stage.

This translated document preserves the original historical findings; no new security audit was performed as part of translation.
