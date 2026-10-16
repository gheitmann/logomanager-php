<?php
declare(strict_types=1);

function passwordMatches(string $plain, string $stored): bool {
    if (preg_match('/^(?:[A-F0-9]{2}-){15}[A-F0-9]{2}$/iD',$stored)) return hash_equals(strtoupper($stored),strtoupper(implode('-',str_split(md5($plain),2))));
    return password_verify($plain,$stored);
}
function loginAction(): void {
    $login=input('login',190); $password=input('password',1024,false);
    $bucket=hash('sha256',strtolower($login).'|'.($_SERVER['REMOTE_ADDR']??'local'));
    $now=time();
    $u=transaction(function() use($bucket,$now,$login,$password) {
        query('INSERT IGNORE INTO login_attempts(bucket,failures,started) VALUES (?,0,?)',[$bucket,$now]);
        $attempt=query('SELECT * FROM login_attempts WHERE bucket=? FOR UPDATE',[$bucket])->fetch();
        if ($now-(int)$attempt['started']>=900) { query('UPDATE login_attempts SET failures=0,started=? WHERE bucket=?',[$now,$bucket]); $attempt['failures']=0; }
        if ((int)$attempt['failures']>=10) return false;
        $user=query('SELECT * FROM users WHERE login=?',[$login])->fetch();
        if (!$user || !passwordMatches($password,$user['password'])) {
            if (!$user) password_verify($password,'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi');
            query('UPDATE login_attempts SET failures=failures+1 WHERE bucket=?',[$bucket]); return false;
        }
        if (password_needs_rehash($user['password'],PASSWORD_BCRYPT,['cost'=>12])) {
            if(strlen($password)>72) throw new InvalidArgumentException('Please reset this legacy password before signing in.');
            $user['password']=password_hash($password,PASSWORD_BCRYPT,['cost'=>12]); query('UPDATE users SET password=? WHERE id=?',[$user['password'],$user['id']]);
        }
        query('DELETE FROM login_attempts WHERE bucket=?',[$bucket]); return $user;
    });
    if (!$u) throw new InvalidArgumentException('Sign-in failed. After repeated attempts, please wait 15 minutes.');
    session_regenerate_id(true); $_SESSION['user_id']=$u['id']; $_SESSION['auth_version']=hash('sha256',$u['password']); $_SESSION['csrf']=bin2hex(random_bytes(32)); redirect('/');
}
function registerAction(): void {
    if(config('REGISTRATION_ENABLED','0')!=='1') throw new RuntimeException('Registration is disabled.',403);
    consumeAccountAttempt('registration',10,3600);
    checkRegistrationChallenge();
    $login=input('login',190); $password=input('password',1024,false); $email=input('email',254);
    if(!preg_match('/^[\p{L}\p{N}_.-]{3,64}$/u',$login) || strlen($password)<12 || strlen($password)>72 || str_contains($password,"\0") || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Use a username of 3 to 64 letters, numbers, dots, hyphens or underscores, a password of 12 to 72 bytes and a valid email address.');
    try { query('INSERT INTO users(id,repository_id,login,password,email) VALUES (?,?,?,?,?)',[uuid(),repositoryId(),$login,password_hash($password,PASSWORD_BCRYPT,['cost'=>12]),$email]); }
    catch(PDOException $ex) { if(($ex->errorInfo[1]??0)===1062) throw new InvalidArgumentException('That username is already registered.'); throw $ex; }
    redirect('/login?registered=1');
}
function saveSuggestion(): void {
    $u=requireUser(); consumeAccountAttempt('suggestion',20,3600,$u['id']); consumeAccountAttempt('suggestion-ip',50,3600);
    $channelId=input('channel_id',36); $name=input('name'); $region=strtoupper(input('region',10)); $type=input('type',5); $aliases=input('aliases',8000); $description=input('description',8000); $origin=input('origin',2000); $logoName=input('logo_name');
    if(!in_array($type,['0','1'],true) || !preg_match('/^[A-Z]{2}$/D',$region)) throw new InvalidArgumentException('Please check the region and channel type.');
    if($channelId!=='' && !validId($channelId)) throw new InvalidArgumentException('Invalid channel.');
    if($channelId==='' && $name==='') throw new InvalidArgumentException('Channel name is required.');
    $website=input('website',2000); if($website!=='' && (!filter_var($website,FILTER_VALIDATE_URL) || !in_array(parse_url($website,PHP_URL_SCHEME),['https','http'],true))) throw new InvalidArgumentException('Invalid website URL.');
    $aliasNames=array_values(array_unique(array_filter(array_map('trim',preg_split('/\R/u',$aliases)))));
    if(count($aliasNames)>100) throw new InvalidArgumentException('Maximum 100 aliases.');
    foreach($aliasNames as $alias) if(strlen($alias)>255) throw new InvalidArgumentException('Alias is too long.');
    if($channelId!=='' && !query('SELECT id FROM channels WHERE id=? AND suggestion_id IS NULL',[$channelId])->fetchColumn()) throw new InvalidArgumentException('Channel not found.');
    $logo=null; if(($_FILES['logo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) $logo=storeLogo($_FILES['logo']);
    if($channelId==='' && !$logo) throw new InvalidArgumentException('Please upload a logo for the new channel.');
    if($channelId!=='' && !$logo && !$aliasNames) throw new InvalidArgumentException('Please provide a logo or new aliases.');
    try {
        $id=transaction(function() use($u,$channelId,$name,$region,$type,$aliasNames,$description,$website,$origin,$logoName,$logo) {
            $repo=repositoryId(); $suggestion=uuid();
            query('INSERT INTO suggestions(id,repository_id,user_id,created,last_modified) VALUES (?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[$suggestion,$repo,$u['id']]);
            if($channelId==='') {
                $channelId=uuid(); query('INSERT INTO channels(id,repository_id,suggestion_id,name,region_code,type,description,website) VALUES (?,?,?,?,?,?,?,?)',[$channelId,$repo,$suggestion,$name,$region,(int)$type,$description,$website]);
                $aliasNames=array_values(array_unique(array_merge([$name],$aliasNames)));
            }
            foreach($aliasNames as $alias) if(!query('SELECT id FROM aliases WHERE channel_id=? AND name=? AND suggestion_id IS NULL',[$channelId,$alias])->fetchColumn()) query('INSERT INTO aliases(id,channel_id,suggestion_id,name,created) VALUES (?,?,?,?,UTC_TIMESTAMP())',[uuid(),$channelId,$suggestion,$alias]);
            if($logo) {
                query('INSERT INTO logos(id,repository_id,creator_id,suggestion_id,name,origin,width,height,size_in_bytes,last_modified) VALUES (?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',[$logo['id'],$repo,$u['id'],$suggestion,$logoName?:$name,$origin,$logo['width'],$logo['height'],$logo['size']]);
                query('INSERT INTO channel_logos(channel_id,logo_id) VALUES (?,?)',[$channelId,$logo['id']]);
            }
            if(!query('SELECT id FROM aliases WHERE suggestion_id=? UNION ALL SELECT id FROM logos WHERE suggestion_id=? LIMIT 1',[$suggestion,$suggestion])->fetchColumn()) throw new InvalidArgumentException('All these aliases already exist.');
            enqueueSuggestionNotification($suggestion);
            return $suggestion;
        });
    } catch(Throwable $ex) { if($logo) foreach($logo['paths'] as $path) if(is_file($path)) unlink($path); throw $ex; }
    try { processNotificationQueue(1,$id); } catch(Throwable $ex) {error_log('Notification processing failed; the suggestion was saved.');}
    redirect('/suggestion?id='.$id);
}
function moderateSuggestion(bool $approve): void {
    $id=input('id',36); applyModeration($id,$approve); redirect('/suggestion?id='.$id);
}
function applyModeration(string $id, bool $approve): void {
    requireUser(true); if(!validId($id)) throw new InvalidArgumentException('Invalid suggestion.');
    transaction(function() use($id,$approve) {
        $suggestion=query('SELECT id FROM suggestions WHERE id=? AND state=0 FOR UPDATE',[$id])->fetch();
        if(!$suggestion) throw new InvalidArgumentException('This suggestion is no longer open.');
        $channels=query('SELECT id FROM channels WHERE suggestion_id=? UNION SELECT channel_id FROM aliases WHERE suggestion_id=? UNION SELECT cl.channel_id FROM channel_logos cl JOIN logos l ON l.id=cl.logo_id WHERE l.suggestion_id=? ORDER BY id',[$id,$id,$id])->fetchAll(PDO::FETCH_COLUMN);
        foreach($channels as $channel) query('SELECT id FROM channels WHERE id=? FOR UPDATE',[$channel])->fetch();
        $snapshot=[
            'channels'=>query('SELECT * FROM channels WHERE suggestion_id=?',[$id])->fetchAll(),
            'logos'=>query('SELECT l.*,cl.channel_id,c.name channel_name,c.active_logo_id FROM logos l JOIN channel_logos cl ON cl.logo_id=l.id JOIN channels c ON c.id=cl.channel_id WHERE l.suggestion_id=? ORDER BY l.id',[$id])->fetchAll(),
            'aliases'=>query('SELECT a.*,c.name channel_name FROM aliases a JOIN channels c ON c.id=a.channel_id WHERE a.suggestion_id=? ORDER BY a.name',[$id])->fetchAll(),
        ];
        if($approve) {
            $logos=query('SELECT cl.channel_id,l.id FROM logos l JOIN channel_logos cl ON cl.logo_id=l.id WHERE l.suggestion_id=? ORDER BY l.id',[$id])->fetchAll();
            foreach($logos as $logo) query('UPDATE channels SET active_logo_id=? WHERE id=?',[$logo['id'],$logo['channel_id']]);
            foreach(['channels','aliases','logos'] as $table) query('UPDATE '.$table.' SET suggestion_id=NULL WHERE suggestion_id=?',[$id]);
        }
        // Rejected objects remain attached to their archived suggestion and never enter the public catalogue.
        query('UPDATE suggestions SET state=?,snapshot=?,last_modified=UTC_TIMESTAMP() WHERE id=?',[$approve?1:2,json_encode($snapshot,JSON_THROW_ON_ERROR),$id]);
    });
}
function saveChannel(): void {
    requireUser(true); $id=input('id',36); $name=input('name'); $description=input('description',8000); $website=input('website',2000); $region=strtoupper(input('region',10)); $type=input('type',1);
    if(!validId($id) || !$name || !preg_match('/^[A-Z]{2}$/D',$region) || !in_array($type,['0','1'],true)) throw new InvalidArgumentException('Please check the channel details.');
    if($website && (!filter_var($website,FILTER_VALIDATE_URL) || !in_array(parse_url($website,PHP_URL_SCHEME),['http','https'],true))) throw new InvalidArgumentException('Invalid website URL.');
    query('UPDATE channels SET name=?,description=?,website=?,region_code=?,type=? WHERE id=? AND suggestion_id IS NULL',[$name,$description,$website,$region,(int)$type,$id]); redirect('/channel?id='.$id);
}
function saveMessage(): void {
    $u=requireUser(); $id=input('id',36); $text=input('text',8000);
    if(!validId($id) || !$text || !query('SELECT id FROM suggestions WHERE id=?',[$id])->fetchColumn()) throw new InvalidArgumentException('Invalid suggestion or message.');
    query('INSERT INTO messages(id,suggestion_id,user_id,created,text) VALUES (?,?,?,UTC_TIMESTAMP(),?)',[uuid(),$id,$u['id'],$text]); redirect('/suggestion?id='.$id);
}
function addProvider(): void {
    requireUser(true); $name=input('name'); $alias=input('alias_id',36);
    if(!$name || !validId($alias)) throw new InvalidArgumentException('A provider name and alias are required.');
    transaction(function() use($name,$alias) {
        if(!query('SELECT id FROM aliases WHERE id=? AND suggestion_id IS NULL FOR UPDATE',[$alias])->fetchColumn()) throw new InvalidArgumentException('Alias not found.');
        $provider=query('SELECT id FROM providers WHERE name=? ORDER BY id LIMIT 1',[$name])->fetchColumn();
        if(!$provider) { $provider=uuid(); query('INSERT INTO providers(id,repository_id,name) VALUES (?,?,?)',[$provider,repositoryId(),$name]); }
        query('INSERT IGNORE INTO alias_providers(alias_id,provider_id) VALUES (?,?)',[$alias,$provider]);
    }); redirect('/providers');
}
