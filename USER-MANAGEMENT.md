# User administration

Administrators can open **Users** in the main navigation, or visit `/users` directly. The page lists usernames, email addresses and current roles, with search and 50 users per page. Passwords and password hashes are never displayed.

## Permissions

- **Administrator:** can list users, grant/revoke Administrator permissions and delete accounts.
- **Maintainer:** can moderate community content but cannot access user administration.
- **Registered user:** can submit suggestions and messages, but cannot manage accounts.
- **Visitor:** cannot list user records or change permissions.

Permissions are stored in the existing `roles`/`user_roles` tables and checked on every request. Role changes take effect on the next request, including requests from an existing signed-in session. New registration never grants administrative permissions.

## Granting or removing administrator access

Find the account and select **Make administrator** or **Remove administrator**. Other existing roles are retained. This interface changes the Administrator role; it does not add or remove Maintainer roles.

An administrator cannot change their own Administrator role. Another administrator must do that. The last administrator cannot be removed. Role changes and deletion serialize on the Administrator role rows in a database transaction and recheck the acting user's rights after obtaining the lock, protecting against concurrent requests removing all administrators.

## Deleting an account

Select **Delete user…**, review the confirmation page and type the exact username. Only submitting the confirmation form deletes the account; opening the page does not make changes. Administrators cannot delete their own account or the last administrator.

Deletion removes the account and its role assignments. Suggestions, messages and logo records remain, with their user/creator foreign-key links set to NULL. Existing account sessions stop working on the next request because the account no longer exists. Community message text and historical content are preserved; this is account deletion, not a purge of all authored content or old backups.

## Implementation and deployment

All changes require POST, a valid session CSRF token and an Administrator role checked on the server. User IDs and form values are validated. SQL uses prepared statements; output is HTML escaped. Administration operations write actor/target identifiers to the existing PHP error log for operational traceability.

The user-management feature itself needs no database schema change. The accompanying email-preference feature adds a column as described below. The update adds `src/UserAdmin.php` and `src/UserAdminView.php` and updates the bootstrap, front controller and navigation. Existing users and role assignments are not replaced during deployment.

## Administrator email preferences

Open **Account → Email notifications**, select **Email me when a new suggestion is awaiting review**, then save the preferences. This option is available only to administrators and uses their stored account email address. An invalid email cannot be opted in. Existing users are opted out by default; granting an Administrator role does not automatically subscribe someone.

New pending suggestions create one separate queue entry per distinct opted-in administrator email address, in addition to the existing NOTIFY_TO mailbox. Duplicate addresses, including case variants or an administrator sharing the central address, are consolidated. Recipients are not disclosed to one another. This setting applies to new suggestions; enabling it does not send old backlog notifications.

The queue rechecks administrator status and subscription before delivery. Unsent messages are cancelled if the recipient unsubscribes, loses their Administrator role, is deleted or the suggestion is already reviewed. An email already handed to the mail server cannot be recalled. The central mailbox remains configured independently through NOTIFY_TO; an administrator's personal opt-out does not disable that mailbox.

The existing immediate handoff and five-minute queue timer remain in use. With multiple recipients, some messages may wait for the next queue run. NOTIFICATIONS_ENABLED=0 disables enqueueing and delivery globally. Exim4/PHP mail transport settings remain unchanged.

For an existing installation, apply this idempotent migration with the database installation account **before** replacing the PHP files:

```sh
mariadb -u INSTALLATION_USER -p logomanager < database/migrations/20261015-admin-notifications.sql
```

This adds `users.notify_pending` with default 0. New installations already receive the column from `database/schema.sql`. The normal application account still does not need ALTER privileges.

CLI administrator creation remains available. The source ZIP contains no user accounts, credentials or live database.

## Verification

`tests/user-admin.php` runs only against a disposable MariaDB database named `logomanager_verify_*`, supplied through TEST_MARIADB_DSN/USER/PASSWORD. It checks authorization, grant/revoke, self-protection, content preservation, session invalidation, HTML escaping and real concurrent role changes. The test database must be created and removed by its runner.

Results on 15 October 2026: 26 native user-administration assertions, 15 notification assertions and 25 HTTP assertions passed locally. The 26 user-administration and 15 notification assertions also passed against the deployed Linux PHP/MariaDB implementation using a separate database. See `tests/USER-ADMIN-RESULTS.json`. All test accounts were synthetic and the disposable databases were removed. No real account was deleted and no email was sent during verification.
