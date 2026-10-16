<?php
declare(strict_types=1);

function suggestionNotificationRecipients(): array {
    $to=config('NOTIFY_TO','logomanager@example.invalid');
    if(!filter_var($to,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Invalid notification recipient configuration.');
    $recipients=[strtolower($to)=>$to];
    $admins=query("SELECT DISTINCT u.email FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE r.name='Administrator' AND u.notify_pending=1")->fetchAll(PDO::FETCH_COLUMN);
    foreach($admins as $email) if(filter_var($email,FILTER_VALIDATE_EMAIL)) $recipients[strtolower($email)]=$email;
    return array_values($recipients);
}
function eligibleNotificationRecipient(string $recipient): bool {
    if(strcasecmp($recipient,config('NOTIFY_TO','logomanager@example.invalid'))===0) return true;
    foreach(suggestionNotificationRecipients() as $email) if(strcasecmp($email,$recipient)===0) return true;
    return false;
}
function enqueueSuggestionNotification(string $id): void {
    if(config('NOTIFICATIONS_ENABLED','1')!=='1') return;
    $suggestion=query('SELECT s.created,u.login FROM suggestions s LEFT JOIN users u ON u.id=s.user_id WHERE s.id=?',[$id])->fetch();
    if(!$suggestion || (int)query('SELECT state FROM suggestions WHERE id=?',[$id])->fetchColumn()!==0) return;
    $names=query('SELECT c.name FROM channels c WHERE c.suggestion_id=? UNION SELECT c.name FROM aliases a JOIN channels c ON c.id=a.channel_id WHERE a.suggestion_id=? UNION SELECT c.name FROM logos l JOIN channel_logos cl ON cl.logo_id=l.id JOIN channels c ON c.id=cl.channel_id WHERE l.suggestion_id=?',[$id,$id,$id])->fetchAll(PDO::FETCH_COLUMN);
    $clean=static fn(string $s): string=>preg_replace('/[\r\n\x00]/',' ',$s);
    $url=rtrim(config('APP_URL'),'/');
    if(!filter_var($url,FILTER_VALIDATE_URL) || !in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true)) throw new RuntimeException('Invalid application URL configuration.');
    $body="A new LogoManager suggestion is awaiting review.\n\nChannels: ".$clean(implode(', ',$names))."\nSubmitted by: ".$clean($suggestion['login']??'')."\nSubmitted at (UTC): ".$suggestion['created']."\nEnvironment: ".config('APP_ENV','production')."\n\nReview suggestion:\n".$url.'/suggestion?id='.$id."\n";
    foreach(suggestionNotificationRecipients() as $to) {
        if(query('SELECT 1 FROM notification_jobs WHERE suggestion_id=? AND LOWER(recipient)=? LIMIT 1',[$id,strtolower($to)])->fetchColumn()) continue;
        query('INSERT INTO notification_jobs(id,suggestion_id,recipient,subject,body,available_at,created) VALUES (?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[uuid(),$id,$to,'LogoManager: New suggestion awaiting review',$body]);
    }
}
function processNotificationQueue(int $limit=10,?string $suggestionId=null): array {
    $stats=['accepted'=>0,'failed'=>0];
    if(config('NOTIFICATIONS_ENABLED','1')!=='1') return $stats;
    for($i=0;$i<$limit;$i++) {
        $job=transaction(function() use($suggestionId) {
            $sql="SELECT * FROM notification_jobs WHERE attempts<5 AND ((status='pending' AND available_at<=UTC_TIMESTAMP()) OR (status='sending' AND locked_until<UTC_TIMESTAMP()))";
            $args=[]; if($suggestionId!==null){$sql.=' AND suggestion_id=?';$args[]=$suggestionId;}
            $job=query($sql.' ORDER BY created,id LIMIT 1 FOR UPDATE',$args)->fetch();
            if(!$job) return null;
            if((int)query('SELECT state FROM suggestions WHERE id=?',[$job['suggestion_id']])->fetchColumn()!==0 || !eligibleNotificationRecipient($job['recipient'])) {
                query("UPDATE notification_jobs SET status='cancelled',locked_until=NULL,last_error='Suggestion reviewed or recipient no longer subscribed' WHERE id=?",[$job['id']]);
                return ['cancelled'=>true];
            }
            query("UPDATE notification_jobs SET status='sending',attempts=attempts+1,locked_until=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 60 SECOND) WHERE id=?",[$job['id']]); return $job;
        });
        if(!$job) break;
        if(isset($job['cancelled'])) continue;
        try {
            $from=config('MAIL_FROM','logomanager@example.invalid');
            if(!filter_var($from,FILTER_VALIDATE_EMAIL) || !filter_var($job['recipient'],FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Invalid mail address configuration.');
            $headers=['From'=>'MediaPortal LogoManager <'.$from.'>','MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'8bit'];
            $timeout=ini_get('default_socket_timeout'); ini_set('default_socket_timeout','5');
            try { $accepted=@mail($job['recipient'],$job['subject'],$job['body'],$headers); } finally {ini_set('default_socket_timeout',$timeout);}
            if(!$accepted) throw new RuntimeException('PHP mail() did not accept the message. Check the server mail relay.');
            query("UPDATE notification_jobs SET status='sent',sent_at=UTC_TIMESTAMP(),locked_until=NULL,last_error=NULL WHERE id=?",[$job['id']]); $stats['accepted']++;
        } catch(Throwable $ex) {
            query("UPDATE notification_jobs SET status=CASE WHEN attempts>=5 THEN 'failed' ELSE 'pending' END,available_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 5 MINUTE),locked_until=NULL,last_error=? WHERE id=?",[substr($ex->getMessage(),0,500),$job['id']]); $stats['failed']++;
        }
    }
    return $stats;
}
