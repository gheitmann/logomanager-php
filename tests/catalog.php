<?php
declare(strict_types=1);
// Isolated SQLite fixture for portable behavioural tests, not a replacement for MariaDB integration tests.
putenv('DB_DSN=sqlite::memory:'); putenv('DB_USER='); putenv('DB_PASSWORD=');
require dirname(__DIR__).'/src/bootstrap.php';
db()->exec('CREATE TABLE channels(id TEXT PRIMARY KEY,name TEXT,region_code TEXT,type INTEGER,suggestion_id TEXT,active_logo_id TEXT); CREATE TABLE aliases(id TEXT PRIMARY KEY,channel_id TEXT,name TEXT,suggestion_id TEXT); CREATE TABLE logos(id TEXT PRIMARY KEY,last_modified TEXT,suggestion_id TEXT); CREATE TABLE channel_logos(channel_id TEXT,logo_id TEXT)');
foreach([['de','DE',0,null,'new'],['at','AT',0,null,null],['radio','DE',1,null,null],['pending','DE',0,'suggestion',null]] as $c) query('INSERT INTO channels(id,region_code,type,suggestion_id,active_logo_id) VALUES (?,?,?,?,?)',$c);
foreach([['a','de','Shared',null],['b','at','Shared',null],['c','radio','Shared',null],['d','pending','Pending',null],['e','de','Unapproved alias','suggestion'],['f','de','Shared',null]] as $a) query('INSERT INTO aliases(id,channel_id,name,suggestion_id) VALUES (?,?,?,?)',$a);
foreach([['old','2020-01-01',null],['new','2021-01-01',null],['newest-pending','2025-01-01','suggestion'],['austria','2022-01-01',null],['radio-logo','2022-01-01',null],['pending-logo','2022-01-01',null]] as $l) query('INSERT INTO logos(id,last_modified,suggestion_id) VALUES (?,?,?)',$l);
foreach([['de','old'],['de','new'],['de','newest-pending'],['at','austria'],['radio','radio-logo'],['pending','pending-logo']] as $link) query('INSERT INTO channel_logos(channel_id,logo_id) VALUES (?,?)',$link);
$checks=0;
function expect(array $actual,array $expected,string $name): void { global $checks; if($actual!==$expected) throw new RuntimeException($name.': '.json_encode($actual)); $checks++; }
expect(findLogos(['Shared'],0,'DE'),['Shared'=>'new'],'Prefer region and active approved logo');
expect(findLogos(['Shared'],0,'AT'),['Shared'=>'austria'],'Other matching region');
expect(findLogos(['Shared'],1,'DE'),['Shared'=>'radio-logo'],'TV/radio separation');
expect(findLogos(['Shared','Shared'],0,'AT'),['Shared'=>'austria'],'Duplicate input names');
expect(findLogos(['Shared'],0,'CH'),['Shared'=>'austria'],'Stable fallback region');
expect(findLogos(['Missing','Pending','Unapproved alias'],0,'DE'),[],'Exclude missing, pending sender and pending alias');
expect(findLogos([],0,''),[],'Empty input');
foreach([[array_fill(0,501,'Shared'),0,'DE'],[['Shared'],2,'DE'],[[['bad']],0,'DE'],[['Shared'],0,str_repeat('X',11)]] as $request) {
    try { findLogos(...$request); throw new RuntimeException('Invalid request accepted'); } catch(InvalidArgumentException $ex) { $checks++; }
}
echo "$checks catalogue checks passed.\n";
