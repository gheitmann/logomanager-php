# Deployment and migration

Requirements: PHP 8.3 or newer with PDO MySQL, DOM/XML, GD, Session and Fileinfo; MariaDB 10.11 or newer; nginx/PHP-FPM or Apache with PHP configured. No Composer dependencies are required.

Only public/ may be exposed as the web root. Keep .env, storage, database exports and backups private. Store logos and thumbnails outside the code checkout and give the application only the filesystem permissions it needs. Use HTTPS and SESSION_SECURE=1. Configure database and mail settings for your environment; included examples contain no live configuration.

Create a new database with database/schema.sql using a separate installation account. The normal database account requires SELECT, INSERT, UPDATE and DELETE, without schema-management privileges. Existing installations must apply database/migrations/20261015-admin-notifications.sql before updating the application files. Back up the database and image directories together before any upgrade.

For migration from the original application, export through bin/export-mssql.py against a consistent SQL Server instance or restored backup. Supply credentials through a private environment variable. Validate the export, run the import with --check, then import into an empty target database. GUIDs and relationships are retained. MDF/LDF files are not directly importable into MariaDB.

Set APP_URL to the public HTTPS origin. For reverse proxies, trust only the actual proxy addresses and preserve original client addresses so attempt limits work correctly. Replace the illustrative documentation addresses and paths in deploy/ before use; do not deploy the examples unchanged.

Configure PHP mail() through an approved transport, such as the operating system mail relay. Set NOTIFY_TO and MAIL_FROM to approved addresses. Schedule php bin/console.php mail-queue at five-minute intervals. Administrators can separately opt in to pending-suggestion notifications in Account preferences.

Before switching traffic, verify login, password changes, suggestions, approval/rejection, user administration, mail delivery and SOAP/logo downloads with the intended MediaPortal client. Rollback restores the matching application, database and image backup. This repository contains no production database, user list, credentials or deployment history.
