<?php
declare(strict_types=1);
$dsn=getenv('TEST_MARIADB_DSN');
if(!$dsn || !preg_match('/dbname=logomanager_verify_[a-f0-9]+(?:;|$)/D',$dsn))throw new RuntimeException('Use a disposable test database.');
putenv('DB_DSN='.$dsn);putenv('DB_USER='.getenv('TEST_MARIADB_USER'));putenv('DB_PASSWORD='.getenv('TEST_MARIADB_PASSWORD'));
putenv('NOTIFICATIONS_ENABLED=1');putenv('NOTIFY_TO=central@example.invalid');putenv('APP_URL=https://logomanager.example.invalid');
require dirname(__DIR__).'/src/bootstrap.php';
$checks=0;
function notifyCheck(bool $pass,string $label):void {global $checks;if(!$pass)throw new RuntimeException($label);$checks++;}
$repo=query('SELECT id FROM repositories LIMIT 1')->fetchColumn();
$adminRole=query("SELECT id FROM roles WHERE name='Administrator' LIMIT 1")->fetchColumn();
$maintainerRole=query("SELECT id FROM roles WHERE name='Maintainer' LIMIT 1")->fetchColumn();
$users=[];
foreach([['a','admin-a@example.invalid',1,$adminRole],['b','admin-b@example.invalid',1,$adminRole],['off','opt-out@example.invalid',0,$adminRole],['duplicate','ADMIN-A@example.invalid',1,$adminRole],['central','CENTRAL@example.invalid',1,$adminRole],['maintainer','maintainer-notify@example.invalid',1,$maintainerRole],['normal','normal-notify@example.invalid',1,null],['invalid',"bad\r\naddress",1,$adminRole]] as [$login,$email,$enabled,$role]){
    $id=uuid();$users[$login]=$id;
    query('INSERT INTO users(id,repository_id,login,password,email,notify_pending) VALUES (?,?,?,?,?,?)',[$id,$repo,'notify-'.$login,password_hash('Synthetic-Notification-Test-Password',PASSWORD_BCRYPT,['cost'=>4]),$email,$enabled]);
    if($role)query('INSERT INTO user_roles(user_id,role_id) VALUES (?,?)',[$id,$role]);
}
$recipients=array_map('strtolower',suggestionNotificationRecipients());sort($recipients);
notifyCheck($recipients===['admin-a@example.invalid','admin-b@example.invalid','central@example.invalid'],'Only opted-in admins plus central mailbox receive mail; duplicate addresses and invalid emails excluded');
notifyCheck(!eligibleNotificationRecipient('opt-out@example.invalid'),'Opted-out administrator excluded');
notifyCheck(!eligibleNotificationRecipient('maintainer-notify@example.invalid'),'Maintainer excluded despite stored opt-in');
notifyCheck(!eligibleNotificationRecipient('normal-notify@example.invalid'),'Normal user excluded despite stored opt-in');
notifyCheck(!eligibleNotificationRecipient("bad\r\naddress"),'Header injection address excluded');
$suggestion=uuid();query('INSERT INTO suggestions(id,repository_id,user_id,created,last_modified) VALUES (?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[$suggestion,$repo,$users['a']]);
transaction(fn()=>enqueueSuggestionNotification($suggestion));
notifyCheck((int)query('SELECT COUNT(*) FROM notification_jobs WHERE suggestion_id=?',[$suggestion])->fetchColumn()===3,'One queued mail per distinct recipient');
notifyCheck(str_contains(query('SELECT body FROM notification_jobs WHERE suggestion_id=? LIMIT 1',[$suggestion])->fetchColumn(),'/suggestion?id='.$suggestion),'Notification links to pending suggestion');
transaction(fn()=>enqueueSuggestionNotification($suggestion));
notifyCheck((int)query('SELECT COUNT(*) FROM notification_jobs WHERE suggestion_id=?',[$suggestion])->fetchColumn()===3,'Repeated enqueue does not duplicate jobs');
query('DELETE FROM user_roles WHERE user_id=? AND role_id=?',[$users['b'],$adminRole]);
notifyCheck(!eligibleNotificationRecipient('admin-b@example.invalid'),'Demoted administrator excluded before delivery');
query('UPDATE users SET notify_pending=0 WHERE id IN (?,?)',[$users['a'],$users['duplicate']]);
notifyCheck(!eligibleNotificationRecipient('admin-a@example.invalid'),'Unsubscribed address excluded before delivery');
// Mark the central job complete so this test calls no mail transport.
query("UPDATE notification_jobs SET status='sent' WHERE suggestion_id=? AND LOWER(recipient)=?",[$suggestion,'central@example.invalid']);
$stats=processNotificationQueue(10,$suggestion);
notifyCheck($stats===['accepted'=>0,'failed'=>0],'No delivery attempted for cancelled recipients');
notifyCheck((int)query("SELECT COUNT(*) FROM notification_jobs WHERE suggestion_id=? AND status='cancelled'",[$suggestion])->fetchColumn()===2,'Queued opt-out/demotion notifications cancelled');
query('UPDATE users SET notify_pending=1 WHERE id=?',[$users['a']]);
$reviewed=uuid();query('INSERT INTO suggestions(id,repository_id,user_id,state,created,last_modified) VALUES (?,?,?,0,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[$reviewed,$repo,$users['a']]);
transaction(fn()=>enqueueSuggestionNotification($reviewed));query('UPDATE suggestions SET state=1 WHERE id=?',[$reviewed]);
processNotificationQueue(10,$reviewed);
notifyCheck((int)query("SELECT COUNT(*) FROM notification_jobs WHERE suggestion_id=? AND status!='cancelled'",[$reviewed])->fetchColumn()===0,'Already reviewed suggestions no longer generate deliveries');
putenv('NOTIFICATIONS_ENABLED=0');$disabled=uuid();query('INSERT INTO suggestions(id,repository_id,user_id,created,last_modified) VALUES (?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[$disabled,$repo,$users['a']]);
enqueueSuggestionNotification($disabled);
notifyCheck((int)query('SELECT COUNT(*) FROM notification_jobs WHERE suggestion_id=?',[$disabled])->fetchColumn()===0,'Global notification switch respected');
notifyCheck(processNotificationQueue()===['accepted'=>0,'failed'=>0],'Global switch also prevents delivery');
// Remove only these fixtures, leaving user-administration HTTP fixtures intact.
foreach([$suggestion,$reviewed,$disabled] as $id){query('DELETE FROM notification_jobs WHERE suggestion_id=?',[$id]);query('DELETE FROM suggestions WHERE id=?',[$id]);}
foreach($users as $id){query('DELETE FROM user_roles WHERE user_id=?',[$id]);query('DELETE FROM users WHERE id=?',[$id]);}
echo "$checks administrator-notification checks passed; no mail sent.\n";
