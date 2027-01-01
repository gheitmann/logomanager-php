# MediaPortal LogoManager — PHP and MariaDB

## Original project

- Original repository: https://github.com/MediaPortal/MediaPortal-LogoManager
- Original author(s): morpheusxx, offbyoneBB
- Licence: GNU GPL v3 (see LICENSE).
- This repository is an unofficial MediaPortal 1.39 port maintained by the
  Mediaportal-Plugin-Team. All credit for the original work remains with its authors.

A PHP implementation of the MediaPortal channel-logo catalogue for Linux, nginx/PHP-FPM or Apache, and MariaDB. The existing SOAP 1.1 GetLogos interface, logo GUIDs and public image URL format are retained for MediaPortal clients.

## Features

- Searchable, paginated channel and provider catalogues with region and TV/radio filters.
- English frontend with the final dark header artwork, separate account controls and responsive navigation.
- Channel, logo and alias suggestions, transactional approval/rejection and messages.
- Validated, re-encoded PNG uploads and transparent preview thumbnails.
- Optional registration with a time-limited single-use image CAPTCHA, honeypot and attempt limits.
- Password changes requiring the old password; Bcrypt hashes and automatic upgrade of eligible legacy .NET MD5 hashes.
- Administrator user search, permission changes and confirmed account deletion, with self/last-administrator protection and retained contributions.
- Transactional notification queue for the configured review mailbox and opted-in administrators, with recipient deduplication, current-permission checks and retries.
- SQL Server export, transactional MariaDB import, schema migrations and isolated tests.

See [CHANGES.md](CHANGES.md), [USER-MANAGEMENT.md](USER-MANAGEMENT.md) and [SECURITY-AUDIT.md](SECURITY-AUDIT.md).

## Requirements

PHP 8.3 or newer; PDO MySQL, DOM/XML, GD, Session and Fileinfo extensions; MariaDB 10.11 or newer. No Composer dependencies are required. Portable database tests additionally use PDO SQLite. The SQL Server exporter requires Python, pyodbc and an appropriate SQL Server ODBC driver.

## Installation

1. Create an empty MariaDB database using utf8mb4. Import database/schema.sql with a separate installation account. Give the application account only SELECT, INSERT, UPDATE and DELETE privileges.
2. Copy .env.example to a private .env and configure the database, public HTTPS APP_URL, image directories and approved mail addresses. Notifications and registration are disabled by default. Protect .env from other users and keep it outside the public web root.
3. Expose only public/ as the web root. Replace every @PLACEHOLDER@ in the nginx or Apache templates in deploy/ with your private paths, PHP handler, certificates and trusted proxy addresses. The examples are templates, not directly deployable configuration. Store logos/thumbnails outside the checkout with appropriate permissions. Production uses HTTPS and SESSION_SECURE=1.
4. Import existing data, or provision the initial administrator using bin/console.php admin. Supply the password securely through ADMIN_PASSWORD; no default user or password is included. Clear the variable after use.
5. Configure PHP mail() through an approved system mail transport. Schedule bin/console.php mail-queue every five minutes with cron or an equivalent service timer. A successful mail() return means transport handoff, not confirmed delivery; interrupted handoffs can cause duplicate messages.
6. Validate catalogue, login, uploads, moderation, account management, email and MediaPortal SOAP/image downloads before directing production traffic to the application.

See [SERVER-MIGRATION.md](SERVER-MIGRATION.md) for general deployment and rollback guidance. Existing installations must apply database/migrations/20261015-admin-notifications.sql before updating the PHP files. This adds users.notify_pending with default 0 and does not replace existing users or roles.

## Importing the original database

Use bin/export-mssql.py to export a consistent SQL Server instance or restored backup, with MSSQL_CONNECTION_STRING supplied privately through the environment. MDF/LDF files are not directly importable into MariaDB. Treat exported data as sensitive and keep it outside the web root and source repository.

After creating the schema, validate/import into an empty target:

```sh
php bin/console.php import /private/path/export.json --check
php bin/console.php import /private/path/export.json
php bin/console.php audit
```

The importer preserves GUIDs and relationships, validates foreign keys and rolls back on failure. Its dry-run mode executes the import and rolls it back. Keep matching database and image backups for restoration.

## Verification

```sh
php tests/run.php
php tests/catalog.php
php tests/import.php
```

MariaDB integration suites are tests/mariadb.php, tests/user-admin.php and tests/admin-notifications.php. They require an explicitly disposable logomanager_verify_* database through TEST_MARIADB_DSN, TEST_MARIADB_USER and TEST_MARIADB_PASSWORD. Never supply production settings. See [VERIFICATION.md](VERIFICATION.md) for the historical validation scope; source publication does not imply every deployment test was rerun.

## API compatibility and limitations

The SOAP endpoint is /ChannelManager.svc. Original WSDL/XSD contracts are in resources/; endpoint addresses are adapted from APP_URL. The legacy namespace http://tempuri.org/ and SOAPAction http://tempuri.org/IChannelManager/GetLogos are protocol identifiers and remain unchanged. Clients receive channel-name-to-logo-GUID mappings and download /Logos/{GUID}.png. An additional JSON API is available.

Public email verification and password-reset workflows are not implemented. CAPTCHA and rate limits do not eliminate distributed abuse. Review imported account roles and legacy hashes, configure backups and monitor failed mail jobs. Only explicitly trusted proxies may supply original client addresses.

## Licence and origin

Based on [MediaPortal/MediaPortal-LogoManager](https://github.com/MediaPortal/MediaPortal-LogoManager), analysed revision 4ea8ca449d589c508db34e9f43fff363a4e64d66. The original SOAP contracts are retained. Source is distributed under GPL-3.0; see LICENSE and NOTICE.md. Channel-logo data is not included and may have separate rights.

This repository contains no live database, exported account list, passwords, private keys or deployment configuration.
