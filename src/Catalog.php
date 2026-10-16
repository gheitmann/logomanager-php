<?php
declare(strict_types=1);

function findLogos(array $names, int $type, string $region): array {
    if (count($names)>500 || !in_array($type,[0,1],true) || strlen($region)>10) throw new InvalidArgumentException('Invalid logo request.');
    foreach($names as $name) if(!is_string($name) || strlen($name)>255) throw new InvalidArgumentException('Invalid channel name.');
    $result=[];
    foreach(array_unique($names, SORT_STRING) as $name) {
        if (!is_string($name) || strlen($name)>255) throw new InvalidArgumentException('Invalid channel name.');
        $id=query('SELECT l.id FROM aliases a JOIN channels c ON c.id=a.channel_id JOIN channel_logos cl ON cl.channel_id=c.id JOIN logos l ON l.id=cl.logo_id WHERE a.name=? AND c.type=? AND a.suggestion_id IS NULL AND c.suggestion_id IS NULL AND l.suggestion_id IS NULL ORDER BY CASE WHEN c.region_code=? THEN 0 ELSE 1 END, c.id, CASE WHEN c.active_logo_id=l.id THEN 0 ELSE 1 END, l.last_modified DESC, l.id LIMIT 1',[$name,$type,$region])->fetchColumn();
        if ($id!==false) $result[$name]=$id;
    }
    return $result;
}
function channelLogo(?string $id, bool $thumb=true): string { return $id ? ($thumb?'/LogoThumbs/':'/Logos/').rawurlencode($id).($thumb?'_48':'').'.png' : ''; }
function storeLogo(array $file): array {
    if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || ($file['size']??0)>5*1024*1024) throw new InvalidArgumentException('Please upload a PNG of up to 5 MB.');
    $size=@getimagesize($file['tmp_name']);
    if (!$size || $size[2]!==IMAGETYPE_PNG || $size[0]<1 || $size[1]<1 || $size[0]>4096 || $size[1]>4096 || $size[0]*$size[1]>8000000) throw new InvalidArgumentException('Invalid PNG or image dimensions exceed the limit.');
    $image=@imagecreatefrompng($file['tmp_name']); if (!$image) throw new InvalidArgumentException('The PNG could not be read.');
    $id=uuid(); $logoDir=config('LOGO_DIR',dirname(__DIR__).'/storage/Logos'); $thumbDir=config('THUMB_DIR',dirname(__DIR__).'/storage/LogoThumbs');
    foreach([$logoDir,$thumbDir] as $dir) if (!is_dir($dir) && !mkdir($dir,0750,true) && !is_dir($dir)) throw new RuntimeException('The image directory is not available.');
    $path=$logoDir.'/'.$id.'.png'; $thumbPath=$thumbDir.'/'.$id.'_48.png';
    try {
        // Re-encode rather than serving arbitrary uploaded bytes.
        imagesavealpha($image,true); if (!imagepng($image,$path)) throw new RuntimeException('The logo could not be saved.');
        $scale=min(1,48/$size[0],48/$size[1]); $w=max(1,(int)floor($size[0]*$scale)); $h=max(1,(int)floor($size[1]*$scale));
        $thumb=imagecreatetruecolor($w,$h); imagealphablending($thumb,false); imagesavealpha($thumb,true);
        imagefill($thumb,0,0,imagecolorallocatealpha($thumb,0,0,0,127));
        imagecopyresampled($thumb,$image,0,0,0,0,$w,$h,$size[0],$size[1]);
        if (!imagepng($thumb,$thumbPath)) throw new RuntimeException('The thumbnail could not be saved.');
        imagedestroy($thumb);
        return ['id'=>$id,'width'=>$size[0],'height'=>$size[1],'size'=>filesize($path),'paths'=>[$path,$thumbPath]];
    } catch(Throwable $ex) { foreach([$path,$thumbPath] as $p) if(is_file($p)) unlink($p); throw $ex; }
    finally { imagedestroy($image); }
}

