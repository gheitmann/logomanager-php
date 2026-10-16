<?php
declare(strict_types=1);

function config(string $key, string $default = ''): string {
    static $values = null;
    if ($values === null) {
        $file = dirname(__DIR__) . '/.env';
        $values = is_file($file) ? (parse_ini_file($file, false, INI_SCANNER_RAW) ?: []) : [];
    }
    $value = getenv($key);
    return $value === false ? (string)($values[$key] ?? $default) : $value;
}
function db(): PDO {
    static $connection;
    return $connection ??= new PDO(config('DB_DSN'), config('DB_USER'), config('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
function query(string $sql, array $args = []): PDOStatement {
    $stmt = db()->prepare($sql); $stmt->execute($args); return $stmt;
}
function uuid(): string {
    $bytes = random_bytes(16); $bytes[6] = chr((ord($bytes[6]) & 15) | 64); $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
    $s = bin2hex($bytes); return substr($s,0,8).'-'.substr($s,8,4).'-'.substr($s,12,4).'-'.substr($s,16,4).'-'.substr($s,20);
}
function validId(string $id): bool { return (bool)preg_match('/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $id); }
function e(mixed $value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function input(string $key, int $max = 255, bool $trim = true): string {
    $value = $_POST[$key] ?? ''; if (!is_string($value) || strlen($value) > $max) throw new InvalidArgumentException('Invalid input: '.$key);
    return $trim ? trim($value) : $value;
}
function redirect(string $url): never { header('Location: '.$url, true, 303); exit; }
function user(): ?array {
    if(empty($_SESSION['user_id'])) return null;
    $u=query('SELECT id,login,password FROM users WHERE id=?',[$_SESSION['user_id']])->fetch();
    if(!$u || !is_string($_SESSION['auth_version']??null) || !hash_equals(hash('sha256',$u['password']),$_SESSION['auth_version'])) {unset($_SESSION['user_id'],$_SESSION['auth_version']); return null;}
    return ['id'=>$u['id'],'login'=>$u['login']];
}
function moderator(): bool {
    $u = user(); return $u && (bool)query("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.name IN ('Administrator','Maintainer') LIMIT 1", [$u['id']])->fetchColumn();
}
function requireUser(bool $moderate = false): array {
    $u = user(); if (!$u || ($moderate && !moderator())) throw new RuntimeException('You do not have permission to perform this action.', 403); return $u;
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrfField(): string { return '<input type="hidden" name="csrf" value="'.e(csrf()).'">'; }
function checkCsrf(): void {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(csrf(), $_POST['csrf'])) throw new RuntimeException('This form has expired. Please reload the page.', 403);
}
function repositoryId(): string {
    $id = query('SELECT id FROM repositories ORDER BY id LIMIT 1')->fetchColumn();
    if (!$id) throw new RuntimeException('The database has not been configured.'); return (string)$id;
}
function transaction(callable $work): mixed {
    db()->beginTransaction(); try { $result=$work(); db()->commit(); return $result; } catch(Throwable $ex) { db()->rollBack(); throw $ex; }
}
require_once __DIR__.'/Catalog.php';
require_once __DIR__.'/Soap.php';
require_once __DIR__.'/Actions.php';
require_once __DIR__.'/Account.php';
require_once __DIR__.'/Notifications.php';
require_once __DIR__.'/UserAdmin.php';
