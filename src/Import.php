<?php
declare(strict_types=1);

const IMPORT_TABLES=[
 'repositories'=>['id'],
 'users'=>['id','repository_id','login','password','email','info'],
 'roles'=>['id','repository_id','name'],
 'user_roles'=>['user_id','role_id'],
 'suggestions'=>['id','repository_id','user_id','state','created','last_modified','snapshot'],
 'channels'=>['id','repository_id','suggestion_id','name','website','region_code','type','description','active_logo_id'],
 'logos'=>['id','repository_id','creator_id','suggestion_id','name','origin','width','height','size_in_bytes','last_modified'],
 'channel_logos'=>['channel_id','logo_id'],
 'aliases'=>['id','channel_id','suggestion_id','name','created'],
 'providers'=>['id','repository_id','name','info','type'],
 'alias_providers'=>['alias_id','provider_id'],
 'messages'=>['id','suggestion_id','user_id','created','text'],
];
function importData(array $data,bool $check=false,?array $localSeed=null): void {
    if(($data['format']??'')!=='logomanager-v1' || !is_array($data['tables']??null)) throw new InvalidArgumentException('Unbekanntes Exportformat.');
    if(array_diff(array_keys($data['tables']),array_keys(IMPORT_TABLES))) throw new InvalidArgumentException('Export contains unknown tables.');
    foreach(IMPORT_TABLES as $table=>$columns) {
        if(!isset($data['tables'][$table]) || !is_array($data['tables'][$table])) throw new InvalidArgumentException('Tabelle fehlt: '.$table);
        foreach($data['tables'][$table] as &$row) {
            if(!is_array($row) || array_diff(array_keys($row),$columns)) throw new InvalidArgumentException('Invalid columns in '.$table);
            foreach($row as $column=>&$value) {
                if($value!==null && !is_scalar($value)) throw new InvalidArgumentException('Invalid value in '.$table);
                if($column==='id' || str_ends_with($column,'_id')) {
                    if($value!==null) { if(!is_string($value) || !validId($value)) throw new InvalidArgumentException('Invalid ID in '.$table); $value=strtolower($value); }
                }
            } unset($value);
            foreach($columns as $column) if(($column==='id' || (str_ends_with($column,'_id') && in_array($table,['user_roles','channel_logos','alias_providers'],true))) && empty($row[$column])) throw new InvalidArgumentException('Missing key in '.$table);
        } unset($row);
    }
    transaction(function() use($data,$check,$localSeed) {
        $localUser=null;
        if($localSeed!==null) {
            foreach(['repository_id','role_id','user_id'] as $key) if(!validId($localSeed[$key]??'')) throw new InvalidArgumentException('Invalid local test-account marker.');
            foreach(['repositories','roles','users','user_roles'] as $table) if((int)query('SELECT COUNT(*) FROM '.$table)->fetchColumn()!==1) throw new RuntimeException('Cannot preserve the test account automatically: additional data in '.$table);
            foreach(array_diff(array_keys(IMPORT_TABLES),['repositories','roles','users','user_roles']) as $table) if((int)query('SELECT COUNT(*) FROM '.$table)->fetchColumn()!==0) throw new RuntimeException('Import requires an otherwise empty test dataset: '.$table);
            $localUser=query('SELECT * FROM users WHERE id=? AND repository_id=? AND login=?',[$localSeed['user_id'],$localSeed['repository_id'],$localSeed['login']])->fetch();
            if(!$localUser || !query('SELECT 1 FROM roles WHERE id=? AND repository_id=? AND name=?',[$localSeed['role_id'],$localSeed['repository_id'],'Administrator'])->fetchColumn() || !query('SELECT 1 FROM user_roles WHERE user_id=? AND role_id=?',[$localSeed['user_id'],$localSeed['role_id']])->fetchColumn()) throw new RuntimeException('Local test account does not match the installation marker.');
            query('DELETE FROM user_roles WHERE user_id=? AND role_id=?',[$localSeed['user_id'],$localSeed['role_id']]);
            query('DELETE FROM users WHERE id=?',[$localSeed['user_id']]);
            query('DELETE FROM roles WHERE id=?',[$localSeed['role_id']]);
            query('DELETE FROM repositories WHERE id=?',[$localSeed['repository_id']]);
        }
        foreach(IMPORT_TABLES as $table=>$columns) if((int)query('SELECT COUNT(*) FROM '.$table)->fetchColumn()!==0) throw new RuntimeException('Import requires an empty target database. Nonempty table: '.$table);
        foreach(IMPORT_TABLES as $table=>$allowed) foreach($data['tables'][$table] as $row) {
            $columns=array_keys($row); if(!$columns) throw new InvalidArgumentException('Leerer Datensatz.');
            query('INSERT INTO '.$table.' (`'.implode('`,`',$columns).'`) VALUES ('.implode(',',array_fill(0,count($columns),'?')).')',array_values($row));
        }
        if(query('SELECT c.id FROM channels c LEFT JOIN channel_logos cl ON cl.channel_id=c.id AND cl.logo_id=c.active_logo_id LEFT JOIN logos l ON l.id=cl.logo_id WHERE c.active_logo_id IS NOT NULL AND (cl.logo_id IS NULL OR l.suggestion_id IS NOT NULL) LIMIT 1')->fetchColumn()) throw new RuntimeException('Active logo is not approved or is not assigned to the channel.');
        // Old schema has no active-logo column. Choose newest approved logo deterministically.
        query('UPDATE channels AS c SET active_logo_id=(SELECT l.id FROM logos l JOIN channel_logos cl ON cl.logo_id=l.id WHERE cl.channel_id=c.id AND l.suggestion_id IS NULL ORDER BY l.last_modified DESC,l.id LIMIT 1) WHERE c.active_logo_id IS NULL');
        if($localUser!==null) {
            $localUser['repository_id']=repositoryId();
            $columns=array_keys($localUser); query('INSERT INTO users (`'.implode('`,`',$columns).'`) VALUES ('.implode(',',array_fill(0,count($columns),'?')).')',array_values($localUser));
            $adminRole=query("SELECT id FROM roles WHERE name='Administrator' ORDER BY id LIMIT 1")->fetchColumn();
            if(!$adminRole) throw new RuntimeException('Administrator role is missing from the export.');
            query('INSERT INTO user_roles(user_id,role_id) VALUES (?,?)',[$localUser['id'],$adminRole]);
        }
        if($check) throw new ImportCheckComplete();
    });
    foreach($data['tables'] as $table=>$rows) echo $table.': '.count($rows)."\n";
    echo "Import abgeschlossen. Original-IDs wurden erhalten.\n";
    if($localSeed!==null) echo "Additional local test account preserved.\n";
}
class ImportCheckComplete extends RuntimeException {}

