<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/bootstrap.php';
$passed=0;
function check(bool $condition,string $message): void { global $passed; if(!$condition) throw new RuntimeException($message); $passed++; }
$xml='<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><GetLogos xmlns="http://tempuri.org/"><channelsNames xmlns:a="http://schemas.microsoft.com/2003/10/Serialization/Arrays"><a:string>Das Erste HD</a:string><a:string>A&amp;B</a:string></channelsNames><type>Tv</type><regionCode>DE</regionCode></GetLogos></s:Body></s:Envelope>';
check(parseSoapRequest($xml)===[['Das Erste HD','A&B'],0,'DE'],'WCF request must parse correctly');
check(parseSoapRequest(str_replace('<type>Tv</type>','<type>Radio</type>',$xml))[1]===1,'Radio enum');
foreach(['<!DOCTYPE x [<!ENTITY x SYSTEM "file:///etc/passwd">]>'.$xml, '<broken>', str_replace('GetLogos','DeleteEverything',$xml), str_replace('<type>Tv</type>','<type>Unknown</type>',$xml), str_replace('http://schemas.xmlsoap.org/soap/envelope/','wrong',$xml)] as $bad) {
    try { parseSoapRequest($bad); throw new RuntimeException('Invalid SOAP accepted'); } catch(InvalidArgumentException $ex) { $passed++; }
}
$response=soapResponse(['A&B'=>'12345678-1234-1234-1234-123456789abc']); $doc=new DOMDocument(); check($doc->loadXML($response),'Response must be valid XML');
$xp=new DOMXPath($doc); $xp->registerNamespace('a','http://schemas.microsoft.com/2003/10/Serialization/Arrays');
check($xp->evaluate('string(//a:Key)')==='A&B','XML escaping'); check($xp->evaluate('string(//a:Value)')==='12345678-1234-1234-1234-123456789abc','Original logo ID');
check(str_contains(soapResponse([]),'<GetLogosResult '),'Empty dictionary contract');
$legacy=strtoupper(implode('-',str_split(md5(' legacy password '),2)));
check(passwordMatches(' legacy password ',$legacy),'Legacy .NET MD5 format'); check(!passwordMatches('wrong',$legacy),'Legacy password rejection');
$hash=password_hash('modern-password',PASSWORD_DEFAULT); check(passwordMatches('modern-password',$hash),'Modern password'); check(!passwordMatches('wrong',$hash),'Modern password rejection');
check(validId(uuid()),'New IDs are GUIDs'); check(!validId('../../etc/passwd'),'Reject path traversal IDs');
$_POST['password']=' whitespace password '; check(input('password',1024,false)===' whitespace password ','Keep password whitespace during form parsing');
$settings=parse_ini_file(dirname(__DIR__).'/.env.example',false,INI_SCANNER_RAW); check($settings['DB_DSN']==='mysql:host=DB_HOST;port=3306;dbname=logomanager;charset=utf8mb4','Example configuration preserves full MySQL DSN');
echo "$passed checks passed.\n";
