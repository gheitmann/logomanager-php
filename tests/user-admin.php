<?php
declare(strict_types=1);
$dsn=getenv('TEST_MARIADB_DSN');
if(!$dsn || !preg_match('/dbname=logomanager_verify_[a-f0-9]+(?:;|$)/D',$dsn)) throw new RuntimeException('Use an isolated logomanager_verify_* test database.');
putenv('DB_DSN='.$dsn);putenv('DB_USER='.getenv('TEST_MARIADB_USER'));putenv('DB_PASSWORD='.getenv('TEST_MARIADB_PASSWORD'));
require dirname(__DIR__).'/src/bootstrap.php';
function signInFixture(?string $id): void {
    $_SESSION=[];
    if($id!==null){$_SESSION['user_id']=$id;$_SESSION['auth_version']=hash('sha256',(string)query('SELECT password FROM users WHERE id=?',[$id])->fetchColumn());}
}
if(($argv[1]??'')==='--race'){
    signInFixture($argv[2]);
    try {updateUserAdministrator($argv[3],false);echo "changed\n";}
    catch(RuntimeException|InvalidArgumentException $e){echo "blocked\n";}
    exit;
}
$checks=0;
function verifyAdmin(bool $ok,string $label): void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function expectAdminRejection(callable $work,string $label): void {
    try{$work();}catch(RuntimeException|InvalidArgumentException $e){verifyAdmin(true,$label);return;}
    throw new RuntimeException($label);
}
function renderAdminFixture(): string {
    $currentUser=user(); ob_start(); require dirname(__DIR__).'/src/UserAdminView.php'; return ob_get_clean();
}
foreach(explode(';',file_get_contents(dirname(__DIR__).'/database/schema.sql')) as $statement)if(trim($statement)!=='')db()->exec($statement);
$repo=uuid();$adminRole=uuid();$maintainerRole=uuid();
query('INSERT INTO repositories(id) VALUES (?)',[$repo]);
foreach([[$adminRole,'Administrator'],[$maintainerRole,'Maintainer']] as [$id,$name])query('INSERT INTO roles(id,repository_id,name) VALUES (?,?,?)',[$id,$repo,$name]);
$ids=[];$password='Synthetic-Admin-Test-Password-2026!';
foreach(['admin-a','admin-b','maintainer','delete-me','<script>test</script>'] as $login){
    $id=uuid();$ids[$login]=$id;query('INSERT INTO users(id,repository_id,login,password,email) VALUES (?,?,?,?,?)',[$id,$repo,$login,password_hash($password,PASSWORD_BCRYPT,['cost'=>4]),$login==='maintainer'?'maintainer@example.invalid':'fixture@example.invalid']);
}
foreach(['admin-a','admin-b'] as $login)query('INSERT INTO user_roles(user_id,role_id) VALUES (?,?)',[$ids[$login],$adminRole]);
query('INSERT INTO user_roles(user_id,role_id) VALUES (?,?)',[$ids['maintainer'],$maintainerRole]);
signInFixture(null);expectAdminRejection(fn()=>updateUserAdministrator($ids['delete-me'],true),'Anonymous grant denied');
signInFixture($ids['maintainer']);verifyAdmin(moderator()&&!administrator(),'Maintainer is not administrator');expectAdminRejection(fn()=>updateUserAdministrator($ids['delete-me'],true),'Maintainer cannot grant roles');
signInFixture($ids['<script>test</script>']);expectAdminRejection(fn()=>deleteManagedUser($ids['delete-me'],'delete-me'),'Normal user cannot delete');
signInFixture($ids['admin-a']);updateUserAdministrator($ids['delete-me'],true);
verifyAdmin((bool)query('SELECT 1 FROM user_roles WHERE user_id=? AND role_id=?',[$ids['delete-me'],$adminRole])->fetchColumn(),'Administrator can grant role');
updateUserAdministrator($ids['delete-me'],false);verifyAdmin(!query('SELECT 1 FROM user_roles WHERE user_id=? AND role_id=?',[$ids['delete-me'],$adminRole])->fetchColumn(),'Administrator can revoke role');
expectAdminRejection(fn()=>updateUserAdministrator($ids['admin-a'],false),'Self demotion blocked');
expectAdminRejection(fn()=>deleteManagedUser($ids['admin-a'],'admin-a'),'Self deletion blocked');
expectAdminRejection(fn()=>updateUserAdministrator(strtoupper($ids['admin-a']),false),'Case-insensitive self demotion blocked');
expectAdminRejection(fn()=>deleteManagedUser(strtoupper($ids['admin-a']),'admin-a'),'Case-insensitive self deletion blocked');
expectAdminRejection(fn()=>deleteManagedUser($ids['delete-me'],'wrong'),'Deletion needs exact username');
verifyAdmin((bool)query('SELECT 1 FROM users WHERE id=?',[$ids['delete-me']])->fetchColumn(),'Rejected deletion preserves user');
$suggestion=uuid();$message=uuid();$logo=uuid();
query('INSERT INTO suggestions(id,repository_id,user_id,state,created,last_modified) VALUES (?,?,?,0,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[$suggestion,$repo,$ids['delete-me']]);
query('INSERT INTO messages(id,suggestion_id,user_id,created,text) VALUES (?,?,?,UTC_TIMESTAMP(),?)',[$message,$suggestion,$ids['delete-me'],'Preserve community content']);
query('INSERT INTO logos(id,repository_id,creator_id,name,width,height,size_in_bytes,last_modified) VALUES (?,?,?,?,48,48,100,UTC_TIMESTAMP())',[$logo,$repo,$ids['delete-me'],'Historical logo']);
deleteManagedUser($ids['delete-me'],'delete-me');
verifyAdmin(!query('SELECT 1 FROM users WHERE id=?',[$ids['delete-me']])->fetchColumn(),'Account removed');
verifyAdmin(query('SELECT user_id FROM suggestions WHERE id=?',[$suggestion])->fetch()['user_id']===null,'Suggestion preserved without account link');
verifyAdmin(query('SELECT user_id FROM messages WHERE id=?',[$message])->fetch()['user_id']===null,'Message preserved without account link');
verifyAdmin(query('SELECT creator_id FROM logos WHERE id=?',[$logo])->fetch()['creator_id']===null,'Logo preserved without account link');
signInFixture($ids['delete-me']);verifyAdmin(user()===null,'Deleted user session rejected');
signInFixture($ids['admin-a']);$_SESSION['csrf']='expected';$_POST=['csrf'=>'wrong'];expectAdminRejection(fn()=>checkCsrf(),'Invalid CSRF rejected');
$_POST=['csrf'=>'expected'];checkCsrf();verifyAdmin(true,'Correct CSRF accepted');
$_GET=[];http_response_code(200);$html=renderAdminFixture();
verifyAdmin(str_contains($html,'&lt;script&gt;test&lt;/script&gt;')&&!str_contains($html,'<script>test</script>'),'Usernames escaped in administration view');
verifyAdmin(!str_contains($html,'$2y$'),'Password hashes not shown');
signInFixture($ids['maintainer']);http_response_code(200);$html=renderAdminFixture();
verifyAdmin(http_response_code()===403&&!str_contains($html,'fixture@example.invalid'),'Maintainer cannot list private users');
// Two real processes simultaneously remove each other's role: exactly one administrator must survive.
$jobs=[];
foreach([['admin-a','admin-b'],['admin-b','admin-a']] as [$actor,$target]){
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--race',$ids[$actor],$ids[$target]],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('Cannot start race fixture');fclose($pipes[0]);$jobs[]=[$process,$pipes];
}
foreach($jobs as [$process,$pipes]){stream_get_contents($pipes[1]);fclose($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[2]);verifyAdmin(proc_close($process)===0,'Concurrent worker completed');}
verifyAdmin((int)query('SELECT COUNT(*) FROM user_roles WHERE role_id=?',[$adminRole])->fetchColumn()===1,'Concurrent removals retain one administrator');
$survivor=query('SELECT user_id FROM user_roles WHERE role_id=?',[$adminRole])->fetchColumn();signInFixture($survivor);expectAdminRejection(fn()=>deleteManagedUser($survivor,query('SELECT login FROM users WHERE id=?',[$survivor])->fetchColumn()),'Last administrator protected');
// Leave deterministic fixtures for the isolated HTTP runner; the runner drops the entire disposable database.
if($survivor!==$ids['admin-a'])updateUserAdministrator($ids['admin-a'],true);
echo "$checks user-administration checks passed.\n";
