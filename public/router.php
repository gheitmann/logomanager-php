<?php
// Development server only: never expose the application root.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH) ?: '/';
if(preg_match('~^/(Logos|LogoThumbs)/([a-f0-9-]{36}(?:_48)?\.png)$~iD',$path,$m)) {
    require_once dirname(__DIR__).'/src/bootstrap.php';
    $dir=config($m[1]==='Logos'?'LOGO_DIR':'THUMB_DIR',dirname(__DIR__).'/storage/'.$m[1]);
    $file=$dir.'/'.$m[2]; if(is_file($file)) { header('Content-Type: image/png'); header('X-Content-Type-Options: nosniff'); readfile($file); exit; }
    http_response_code(404); exit;
}
if($path==='/assets/style.css') return false;
require __DIR__.'/index.php';
