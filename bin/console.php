<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/bootstrap.php';
if(PHP_SAPI!=='cli') { http_response_code(404); exit; }
$command=$argv[1]??'help';
try {
    if($command==='schema') {
        $sql=file_get_contents(dirname(__DIR__).'/database/schema.sql');
        foreach(explode(';',$sql) as $statement) if(trim($statement)!=='') db()->exec($statement);
        echo "Schema initialized.\n";
    } elseif($command==='admin') {
        $login=$argv[2]??''; $email=$argv[3]??''; $password=getenv('ADMIN_PASSWORD');
        if(strlen($login)<3 || strlen($login)>190 || !$password || strlen($password)<12 || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Usage: set ADMIN_PASSWORD, then run php bin/console.php admin USER EMAIL. Password must contain at least 12 characters.');
        transaction(function() use($login,$email,$password) {
            if(query('SELECT id FROM users WHERE login=?',[$login])->fetchColumn()) throw new RuntimeException('User already exists; it will not be overwritten.');
            $repo=query('SELECT id FROM repositories ORDER BY id LIMIT 1')->fetchColumn(); if(!$repo) { $repo=uuid(); query('INSERT INTO repositories(id) VALUES (?)',[$repo]); }
            $role=query("SELECT id FROM roles WHERE name='Administrator' ORDER BY id LIMIT 1")->fetchColumn(); if(!$role) { $role=uuid(); query('INSERT INTO roles(id,repository_id,name) VALUES (?,?,?)',[$role,$repo,'Administrator']); }
            $id=uuid(); query('INSERT INTO users(id,repository_id,login,password,email) VALUES (?,?,?,?,?)',[$id,$repo,$login,password_hash($password,PASSWORD_BCRYPT,['cost'=>12]),$email]); query('INSERT INTO user_roles(user_id,role_id) VALUES (?,?)',[$id,$role]);
        }); echo "Administrator created.\n";
    } elseif($command==='import') {
        require dirname(__DIR__).'/src/Import.php';
        $file=$argv[2]??''; if(!is_file($file)) throw new InvalidArgumentException('JSON-Exportdatei fehlt.');
        $data=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        $seed=null;
        if(in_array('--keep-local-admin',$argv,true)) {
            if(config('APP_ENV')!=='local') throw new RuntimeException('Preserving the test account is allowed only in the local test installation.');
            $seedFile=dirname(__DIR__).'/storage/local-test-seed.json';
            if(!is_file($seedFile)) throw new RuntimeException('Local test-account marker is missing.');
            $seed=json_decode(file_get_contents($seedFile),true,512,JSON_THROW_ON_ERROR);
        }
        try { importData($data,in_array('--check',$argv,true),$seed); }
        catch(ImportCheckComplete $ex) { echo "Import validation succeeded; all test inserts were rolled back.\n"; }
    } elseif($command==='mail-queue') {
        echo json_encode(processNotificationQueue(20),JSON_THROW_ON_ERROR)."\n";
    } elseif($command==='audit') {
        $missing=0; $logos=query('SELECT id FROM logos')->fetchAll(PDO::FETCH_COLUMN);
        foreach($logos as $id) if(!is_file(config('LOGO_DIR',dirname(__DIR__).'/storage/Logos').'/'.$id.'.png')) $missing++;
        echo count($logos)." logo records; ".$missing." missing original files.\n";
        if($missing) exit(1);
    } elseif($command==='demo') {
        transaction(function() {
            if(query('SELECT COUNT(*) FROM channels')->fetchColumn()>0) throw new RuntimeException('Demo data can only be created in an empty channel catalogue.');
            $repo=repositoryId(); $channel=uuid(); query('INSERT INTO channels(id,repository_id,name,region_code,type,description) VALUES (?,?,?,?,?,?)',[$channel,$repo,'Demo TV','DE',0,'Example data for the local preview']);
            foreach(['Demo TV','Demo TV HD'] as $alias) query('INSERT INTO aliases(id,channel_id,name,created) VALUES (?,?,?,UTC_TIMESTAMP())',[uuid(),$channel,$alias]);
        }); echo "One demo channel created.\n";
    } else { echo "Commands: schema | admin USER EMAIL | import FILE [--check] | audit | mail-queue | demo\n"; }
} catch(Throwable $ex) { fwrite(STDERR,$ex->getMessage()."\n"); exit(1); }
