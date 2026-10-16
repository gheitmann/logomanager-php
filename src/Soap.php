<?php
declare(strict_types=1);

function parseSoapRequest(string $xml): array {
    if (strlen($xml)>1048576 || preg_match('/<!DOCTYPE|<!ENTITY/i',$xml)) throw new InvalidArgumentException('Invalid XML.');
    $doc=new DOMDocument(); $previous=libxml_use_internal_errors(true);
    try { if (!$doc->loadXML($xml,LIBXML_NONET)) throw new InvalidArgumentException('Invalid XML.'); }
    finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    $xp=new DOMXPath($doc); $xp->registerNodeNamespaces=false;
    $xp->registerNamespace('s','http://schemas.xmlsoap.org/soap/envelope/'); $xp->registerNamespace('t','http://tempuri.org/'); $xp->registerNamespace('a','http://schemas.microsoft.com/2003/10/Serialization/Arrays');
    $operations=$xp->query('/s:Envelope/s:Body/*');
    if ($operations->length!==1 || $operations->item(0)->localName!=='GetLogos' || $operations->item(0)->namespaceURI!=='http://tempuri.org/') throw new InvalidArgumentException('Unknown SOAP operation.');
    $names=[]; foreach($xp->query('/s:Envelope/s:Body/t:GetLogos/t:channelsNames/a:string') as $node) $names[]=$node->textContent;
    $type=$xp->evaluate('string(/s:Envelope/s:Body/t:GetLogos/t:type)');
    if (!in_array($type,['','Tv','Radio'],true)) throw new InvalidArgumentException('Invalid channel type.');
    return [$names,$type==='Radio'?1:0,$xp->evaluate('string(/s:Envelope/s:Body/t:GetLogos/t:regionCode)')];
}
function soapResponse(array $logos): string {
    $xml='<?xml version="1.0" encoding="utf-8"?><s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><GetLogosResponse xmlns="http://tempuri.org/"><GetLogosResult xmlns:a="http://schemas.microsoft.com/2003/10/Serialization/Arrays" xmlns:i="http://www.w3.org/2001/XMLSchema-instance">';
    foreach($logos as $name=>$id) $xml.='<a:KeyValueOfstringstring><a:Key>'.htmlspecialchars((string)$name,ENT_XML1|ENT_QUOTES,'UTF-8').'</a:Key><a:Value>'.htmlspecialchars((string)$id,ENT_XML1|ENT_QUOTES,'UTF-8').'</a:Value></a:KeyValueOfstringstring>';
    return $xml.'</GetLogosResult></GetLogosResponse></s:Body></s:Envelope>';
}
function soapFault(string $message, bool $client=true): string {
    return '<?xml version="1.0" encoding="utf-8"?><s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><s:Fault><faultcode>s:'.($client?'Client':'Server').'</faultcode><faultstring>'.htmlspecialchars($message,ENT_XML1|ENT_QUOTES,'UTF-8').'</faultstring></s:Fault></s:Body></s:Envelope>';
}
