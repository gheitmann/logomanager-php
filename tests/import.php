<?php
declare(strict_types=1);
putenv('DB_DSN=sqlite::memory:'); putenv('DB_USER='); putenv('DB_PASSWORD=');
require dirname(__DIR__).'/src/bootstrap.php'; require dirname(__DIR__).'/src/Import.php';
// Portable transaction tests. Run the same import additionally against native MariaDB before deployment.
db()->exec('PRAGMA foreign_keys=ON');
$schema=file_get_contents(dirname(__DIR__).'/database/schema.sql');
$schema=str_replace([' ENGINE=InnoDB','INDEX channel_lookup(type,region_code), ','INDEX alias_name(name),','INDEX notification_queue(status,available_at),'],'',$schema);
db()->exec($schema);
$tables=[]; foreach(IMPORT_TABLES as $table=>$cols) $tables[$table]=[];
$repo='AAAAAAAA-0000-0000-0000-000000000001'; $channel='AAAAAAAA-0000-0000-0000-000000000002'; $logo='AAAAAAAA-0000-0000-0000-000000000003';
$tables['repositories']=[['id'=>$repo]];
$tables['channels']=[['id'=>$channel,'repository_id'=>$repo,'name'=>'Import Test','region_code'=>'DE','type'=>0]];
$tables['logos']=[['id'=>$logo,'repository_id'=>$repo,'name'=>'Test','width'=>48,'height'=>48,'size_in_bytes'=>100,'last_modified'=>'2026-01-01 00:00:00']];
$tables['channel_logos']=[['channel_id'=>$channel,'logo_id'=>$logo]];
$tables['aliases']=[['id'=>'AAAAAAAA-0000-0000-0000-000000000004','channel_id'=>$channel,'name'=>'Import Test','created'=>'2026-01-01 00:00:00']];
$data=['format'=>'logomanager-v1','tables'=>$tables]; $checks=0;
try { importData($data,true); throw new RuntimeException('Check did not roll back'); } catch(ImportCheckComplete $ex) { $checks++; }
if(query('SELECT COUNT(*) FROM repositories')->fetchColumn()!=0) throw new RuntimeException('Dry-run left data'); $checks++;
$invalid=$data; $invalid['tables']['aliases'][0]['channel_id']='AAAAAAAA-0000-0000-0000-000000000099';
try { importData($invalid); throw new RuntimeException('Broken relation accepted'); } catch(PDOException $ex) { $checks++; }
if(query('SELECT COUNT(*) FROM repositories')->fetchColumn()!=0) throw new RuntimeException('Failed import left data'); $checks++;
ob_start(); importData($data); ob_end_clean();
if(query('SELECT id FROM channels')->fetchColumn()!==strtolower($channel)) throw new RuntimeException('ID was not preserved'); $checks++;
if(query('SELECT active_logo_id FROM channels')->fetchColumn()!==strtolower($logo)) throw new RuntimeException('Active logo not assigned'); $checks++;
try { importData($data); throw new RuntimeException('Nonempty target accepted'); } catch(RuntimeException $ex) { if(!str_contains($ex->getMessage(),'empty target database')) throw $ex; $checks++; }
$invalid=$data; $invalid['tables']['repositories'][0]['id']='../../etc/passwd';
try { importData($invalid); throw new RuntimeException('Invalid ID accepted'); } catch(InvalidArgumentException $ex) { $checks++; }
echo "$checks import checks passed.\n";

