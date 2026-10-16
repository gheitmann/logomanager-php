<?php
declare(strict_types=1);
// Only a disposable database, created separately by the test runner, is accepted.
$dsn=getenv('TEST_MARIADB_DSN');
if(!$dsn || !preg_match('/dbname=logomanager_verify_[a-f0-9]+(?:;|$)/D',$dsn)) throw new RuntimeException('TEST_MARIADB_DSN must point to an isolated logomanager_verify_* database.');
putenv('DB_DSN='.$dsn); putenv('DB_USER='.getenv('TEST_MARIADB_USER')); putenv('DB_PASSWORD='.getenv('TEST_MARIADB_PASSWORD'));
require dirname(__DIR__).'/src/bootstrap.php'; require dirname(__DIR__).'/src/Import.php';
foreach(explode(';',file_get_contents(dirname(__DIR__).'/database/schema.sql')) as $sql) if(trim($sql)!=='') db()->exec($sql);
$tables=[]; foreach(IMPORT_TABLES as $t=>$cols) $tables[$t]=[];
$repo=uuid(); $admin=uuid(); $role=uuid(); $de=uuid(); $at=uuid(); $old=uuid(); $new=uuid(); $atLogo=uuid(); $suggestion=uuid(); $pendingAlias=uuid();
$tables['repositories']=[['id'=>$repo]];
$tables['users']=[['id'=>$admin,'repository_id'=>$repo,'login'=>'verification-admin','password'=>password_hash('test-only-password',PASSWORD_DEFAULT),'email'=>'test@example.org']];
$tables['roles']=[['id'=>$role,'repository_id'=>$repo,'name'=>'Administrator']];
$tables['user_roles']=[['user_id'=>$admin,'role_id'=>$role]];
$tables['suggestions']=[['id'=>$suggestion,'repository_id'=>$repo,'user_id'=>$admin,'state'=>0,'created'=>'2026-10-14 12:00:00','last_modified'=>'2026-10-14 12:00:00']];
$tables['channels']=[['id'=>$de,'repository_id'=>$repo,'name'=>'Test DE','region_code'=>'DE','type'=>0],['id'=>$at,'repository_id'=>$repo,'name'=>'Test AT','region_code'=>'AT','type'=>0]];
foreach([[$old,null],[$new,$suggestion],[$atLogo,null]] as [$id,$pending]) $tables['logos'][]=['id'=>$id,'repository_id'=>$repo,'suggestion_id'=>$pending,'name'=>'Fixture','width'=>48,'height'=>48,'size_in_bytes'=>100,'last_modified'=>'2026-10-14 12:00:00'];
$tables['channel_logos']=[['channel_id'=>$de,'logo_id'=>$old],['channel_id'=>$de,'logo_id'=>$new],['channel_id'=>$at,'logo_id'=>$atLogo]];
$tables['aliases']=[['id'=>uuid(),'channel_id'=>$de,'name'=>'Shared','created'=>'2026-10-14 12:00:00'],['id'=>uuid(),'channel_id'=>$at,'name'=>'Shared','created'=>'2026-10-14 12:00:00'],['id'=>$pendingAlias,'channel_id'=>$de,'suggestion_id'=>$suggestion,'name'=>'New Alias','created'=>'2026-10-14 12:00:00']];
$data=['format'=>'logomanager-v1','tables'=>$tables]; $checks=0;
function verify(bool $ok,string $name): void { global $checks; if(!$ok) throw new RuntimeException($name); $checks++; }
try {importData($data,true); throw new RuntimeException('Dry run committed');} catch(ImportCheckComplete $ex) { $checks++; }
verify((int)query('SELECT COUNT(*) FROM repositories')->fetchColumn()===0,'Dry run rollback');
$bad=$data; $bad['tables']['channel_logos'][0]['logo_id']=uuid();
try {importData($bad); throw new RuntimeException('Invalid relation accepted');} catch(PDOException $ex) { $checks++; }
verify((int)query('SELECT COUNT(*) FROM repositories')->fetchColumn()===0,'Failed import rollback');
ob_start(); importData($data); ob_end_clean();
verify(findLogos(['Shared'],0,'DE')===['Shared'=>$old],'Region DE and approved logo');
verify(findLogos(['Shared'],0,'AT')===['Shared'=>$atLogo],'Region AT');
verify(findLogos(['shared'],0,'DE')===['shared'=>$old],'MariaDB case-insensitive matching');
verify(findLogos(['New Alias',"' OR 1=1 --"],0,'DE')===[],'Pending aliases and parameterized SQL');
$_SESSION=['user_id'=>$admin,'auth_version'=>hash('sha256',query('SELECT password FROM users WHERE id=?',[$admin])->fetchColumn())]; verify(moderator(),'Imported administrator role');
applyModeration($suggestion,true);
verify(findLogos(['Shared','New Alias'],0,'DE')===['Shared'=>$new,'New Alias'=>$new],'Approval updates active logo and aliases');
verify(query('SELECT state FROM suggestions WHERE id=?',[$suggestion])->fetchColumn()==1,'Approval state');
verify(count(json_decode(query('SELECT snapshot FROM suggestions WHERE id=?',[$suggestion])->fetchColumn(),true)['logos'])===1,'Approval preserves snapshot');
verify((int)query('SELECT COUNT(*) FROM logos WHERE id=?',[$old])->fetchColumn()===1,'Old logo is retained');
try { applyModeration($suggestion,true); throw new RuntimeException('Repeated approval accepted'); } catch(InvalidArgumentException $ex) { $checks++; }
$declined=uuid(); $declinedAlias=uuid(); query('INSERT INTO suggestions(id,repository_id,state,created,last_modified) VALUES (?,?,0,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[$declined,$repo]);
query('INSERT INTO aliases(id,channel_id,suggestion_id,name,created) VALUES (?,?,?,?,UTC_TIMESTAMP())',[$declinedAlias,$de,$declined,'Rejected Alias']);
applyModeration($declined,false); verify(findLogos(['Rejected Alias'],0,'DE')===[],'Declined alias is excluded');
verify(query('SELECT state FROM suggestions WHERE id=?',[$declined])->fetchColumn()==2,'Decline state');
$_SESSION=[]; try { applyModeration($suggestion,false); throw new RuntimeException('Anonymous moderation accepted'); } catch(RuntimeException $ex) { if($ex->getCode()!==403) throw $ex; $checks++; }
echo "$checks native MariaDB checks passed.\n";
