CREATE TABLE IF NOT EXISTS repositories (id CHAR(36) PRIMARY KEY) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS users (
 id CHAR(36) PRIMARY KEY, repository_id CHAR(36) NULL, login VARCHAR(190) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL, email VARCHAR(254) NOT NULL DEFAULT '', info TEXT NULL,
 notify_pending TINYINT UNSIGNED NOT NULL DEFAULT 0,
 FOREIGN KEY(repository_id) REFERENCES repositories(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS roles (id CHAR(36) PRIMARY KEY, repository_id CHAR(36) NULL, name VARCHAR(100) NOT NULL,
 FOREIGN KEY(repository_id) REFERENCES repositories(id)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS user_roles (user_id CHAR(36), role_id CHAR(36), PRIMARY KEY(user_id,role_id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS suggestions (
 id CHAR(36) PRIMARY KEY, repository_id CHAR(36) NULL, user_id CHAR(36) NULL,
 state TINYINT UNSIGNED NOT NULL DEFAULT 0, created DATETIME NOT NULL, last_modified DATETIME NOT NULL, snapshot LONGTEXT NULL,
 FOREIGN KEY(repository_id) REFERENCES repositories(id), FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS channels (
 id CHAR(36) PRIMARY KEY, repository_id CHAR(36) NULL, suggestion_id CHAR(36) NULL,
 name VARCHAR(255) NOT NULL, website TEXT NULL, region_code VARCHAR(10) NOT NULL, type TINYINT UNSIGNED NOT NULL,
 description TEXT NULL, active_logo_id CHAR(36) NULL,
 INDEX channel_lookup(type,region_code), FOREIGN KEY(repository_id) REFERENCES repositories(id),
 FOREIGN KEY(suggestion_id) REFERENCES suggestions(id), CHECK(type IN (0,1))
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS logos (
 id CHAR(36) PRIMARY KEY, repository_id CHAR(36) NULL, creator_id CHAR(36) NULL, suggestion_id CHAR(36) NULL,
 name VARCHAR(255) NOT NULL, origin TEXT NULL, width INT UNSIGNED NOT NULL, height INT UNSIGNED NOT NULL,
 size_in_bytes INT UNSIGNED NOT NULL, last_modified DATETIME NOT NULL,
 FOREIGN KEY(repository_id) REFERENCES repositories(id), FOREIGN KEY(creator_id) REFERENCES users(id),
 FOREIGN KEY(suggestion_id) REFERENCES suggestions(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS channel_logos (channel_id CHAR(36), logo_id CHAR(36), PRIMARY KEY(channel_id,logo_id),
 FOREIGN KEY(channel_id) REFERENCES channels(id) ON DELETE CASCADE, FOREIGN KEY(logo_id) REFERENCES logos(id) ON DELETE CASCADE) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS aliases (
 id CHAR(36) PRIMARY KEY, channel_id CHAR(36) NOT NULL, suggestion_id CHAR(36) NULL,
 name VARCHAR(255) NOT NULL, created DATETIME NOT NULL, INDEX alias_name(name),
 FOREIGN KEY(channel_id) REFERENCES channels(id) ON DELETE CASCADE, FOREIGN KEY(suggestion_id) REFERENCES suggestions(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS providers (id CHAR(36) PRIMARY KEY, repository_id CHAR(36) NULL,
 name VARCHAR(255) NOT NULL, info TEXT NULL, type VARCHAR(100) NULL, FOREIGN KEY(repository_id) REFERENCES repositories(id)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS alias_providers (alias_id CHAR(36), provider_id CHAR(36), PRIMARY KEY(alias_id,provider_id),
 FOREIGN KEY(alias_id) REFERENCES aliases(id) ON DELETE CASCADE, FOREIGN KEY(provider_id) REFERENCES providers(id) ON DELETE CASCADE) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS messages (id CHAR(36) PRIMARY KEY, suggestion_id CHAR(36) NOT NULL,
 user_id CHAR(36) NULL, created DATETIME NOT NULL, text TEXT NOT NULL,
 FOREIGN KEY(suggestion_id) REFERENCES suggestions(id), FOREIGN KEY(user_id) REFERENCES users(id)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS login_attempts (bucket CHAR(64) PRIMARY KEY, failures INT NOT NULL, started BIGINT NOT NULL) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS notification_jobs (
 id CHAR(36) PRIMARY KEY, suggestion_id CHAR(36) NOT NULL, recipient VARCHAR(254) NOT NULL,
 subject VARCHAR(255) NOT NULL, body TEXT NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'pending',
 attempts INT NOT NULL DEFAULT 0, available_at DATETIME NOT NULL, locked_until DATETIME NULL,
 created DATETIME NOT NULL, sent_at DATETIME NULL, last_error VARCHAR(500) NULL,
 INDEX notification_queue(status,available_at),
 FOREIGN KEY(suggestion_id) REFERENCES suggestions(id) ON DELETE CASCADE
) ENGINE=InnoDB;
