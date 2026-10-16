<?php
declare(strict_types=1);
function saveNotificationPreferences(): void {
    $u=requireAdministrator();
    $value=input('notify_pending',1);
    if(!in_array($value,['0','1'],true)) throw new InvalidArgumentException('Invalid notification preference.');
    transaction(function()use($u,$value){
        lockAdministratorRoles(); requireAdministrator();
        $email=query('SELECT email FROM users WHERE id=? FOR UPDATE',[$u['id']])->fetchColumn();
        if($value==='1' && !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('A valid email address is required. Ask an administrator to correct your account email.');
        query('UPDATE users SET notify_pending=? WHERE id=?',[(int)$value,$u['id']]);
    });
    redirect('/account?preferences-saved=1');
}

function consumeAccountAttempt(string $purpose, int $limit, int $window, string $identity=''): void {
    $bucket=hash('sha256',$purpose.'|'.($identity!==''?'account:'.$identity:'ip:'.($_SERVER['REMOTE_ADDR']??'local'))); $now=time();
    $allowed=transaction(function() use($bucket,$now,$limit,$window) {
        query('INSERT IGNORE INTO login_attempts(bucket,failures,started) VALUES (?,0,?)',[$bucket,$now]);
        $row=query('SELECT failures,started FROM login_attempts WHERE bucket=? FOR UPDATE',[$bucket])->fetch();
        if($now-(int)$row['started']>=$window) { query('UPDATE login_attempts SET failures=0,started=? WHERE bucket=?',[$now,$bucket]); $row['failures']=0; }
        if((int)$row['failures']>=$limit) return false;
        query('UPDATE login_attempts SET failures=failures+1 WHERE bucket=?',[$bucket]); return true;
    });
    if(!$allowed) throw new RuntimeException('Too many attempts. Please try again later.',429);
}
function newRegistrationChallenge(): void {
    $alphabet='ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $answer='';
    for($i=0;$i<6;$i++) $answer.=$alphabet[random_int(0,strlen($alphabet)-1)];
    $_SESSION['registration_challenge']=['answer'=>$answer,'created'=>time()];
}
function checkRegistrationChallenge(): void {
    $challenge=$_SESSION['registration_challenge']??null;
    unset($_SESSION['registration_challenge']);
    if(input('contact_url',2000)!=='') throw new InvalidArgumentException('Registration could not be verified.');
    $answer=strtoupper(input('captcha',20));
    if(!$challenge || time()-(int)$challenge['created']<2 || time()-(int)$challenge['created']>300 || !hash_equals($challenge['answer'],$answer)) throw new InvalidArgumentException('The security code is incorrect or expired. Please enter the new code.');
}
function renderCaptcha(): never {
    if(config('REGISTRATION_ENABLED','0')!=='1' || !isset($_SESSION['registration_challenge']) || $_SERVER['REQUEST_METHOD']!=='GET') {http_response_code(404); exit;}
    $image=imagecreatetruecolor(240,76); $bg=imagecolorallocate($image,242,247,249); imagefill($image,0,0,$bg);
    for($i=0;$i<12;$i++) { $color=imagecolorallocate($image,random_int(130,190),random_int(150,200),random_int(160,210)); imageline($image,random_int(0,239),random_int(0,75),random_int(0,239),random_int(0,75),$color); }
    foreach(str_split($_SESSION['registration_challenge']['answer']) as $i=>$char) { $color=imagecolorallocate($image,random_int(10,50),random_int(30,70),random_int(45,95)); imagestring($image,5,18+$i*36,random_int(24,38),$char,$color); }
    header('Content-Type: image/png'); header('Cache-Control: no-store, private'); imagepng($image); imagedestroy($image); exit;
}
function changePasswordAction(): void {
    $u=requireUser(); consumeAccountAttempt('password-change',10,900,$u['id']);
    $old=input('old_password',1024,false); $new=input('new_password',1024,false); $confirm=input('confirm_password',1024,false);
    if(strlen($new)<12 || strlen($new)>72 || str_contains($new,"\0")) throw new InvalidArgumentException('Use a new password of 12 to 72 bytes without null characters.');
    if(!hash_equals($new,$confirm)) throw new InvalidArgumentException('The new passwords do not match.');
    transaction(function() use($u,$old,$new) {
        $current=query('SELECT password FROM users WHERE id=? FOR UPDATE',[$u['id']])->fetchColumn();
        if(!$current || !passwordMatches($old,$current)) throw new InvalidArgumentException('The current password is incorrect.');
        if(hash_equals($old,$new)) throw new InvalidArgumentException('Choose a password different from your current password.');
        query('UPDATE users SET password=? WHERE id=?',[password_hash($new,PASSWORD_BCRYPT,['cost'=>12]),$u['id']]);
    });
    $_SESSION['auth_version']=hash('sha256',query('SELECT password FROM users WHERE id=?',[$u['id']])->fetchColumn());
    session_regenerate_id(true); $_SESSION['csrf']=bin2hex(random_bytes(32)); redirect('/account?changed=1');
}
