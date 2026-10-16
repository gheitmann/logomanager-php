# Changes from the original LogoManager

The ASP.NET/Mono and SQL Server application has been reimplemented in PHP and MariaDB while preserving the SOAP 1.1 GetLogos contract, original GUIDs and public logo filename format.

The English frontend includes searchable channel/provider catalogues, TV/radio and region filters, channel details, suggestion submission and transactional moderation. The header uses the final dark ring-logo artwork and responsive navigation/account layout.

Account protections include time-limited single-use registration CAPTCHA, a honeypot, attempt limits, CSRF protection, escaped output and password changes requiring the old password. New hashes use Bcrypt; eligible legacy .NET MD5 hashes upgrade after successful login. Password changes invalidate other sessions.

Administrators can search/list users, grant or revoke Administrator access and delete accounts with confirmation. Self-removal and removal of the last administrator are blocked. Contributions remain after account deletion, and permissions are rechecked for active sessions.

New suggestions create queued notifications for the configured review mailbox and opted-in administrators. Account preferences control personal notifications. Delivery deduplicates recipients, rechecks eligibility and retries failed mail handoffs.

Uploads validate and re-encode PNGs, use bounded dimensions/sizes, preserve approved files and generate thumbnails. Database migrations, consistent SQL Server export, transactional MariaDB import, audit commands and isolated regression tests support deployment and verification.

No customer data, account list, passwords, private keys, live configuration or server-specific operations are distributed with this source.
