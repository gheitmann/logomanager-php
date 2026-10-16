<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/bootstrap.php';
header_remove('X-Powered-By');
ob_start();
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH) ?: '/';
$legacy=['/Default.aspx'=>'/','/ListChannels.aspx'=>'/','/FindLogo.aspx'=>'/','/ListProviders.aspx'=>'/providers','/ListSuggestions.aspx'=>'/suggestions','/SuggestionDetail.aspx'=>'/suggestion','/Suggest.aspx'=>'/suggest','/Login.aspx'=>'/login','/Register.aspx'=>'/register','/EditChannel.aspx'=>'/channel','/ImportMappingFile.aspx'=>'/import'];
$path=$legacy[$path]??$path;
header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
if($path==='/ChannelManager.svc') {
    header('Content-Type: text/xml; charset=utf-8');
    if($_SERVER['REQUEST_METHOD']==='GET') {
        if(isset($_GET['wsdl'])) { echo str_replace('https://logomanager.example.invalid',rtrim(config('APP_URL','https://logomanager.example.invalid'),'/'),file_get_contents(dirname(__DIR__).'/resources/ChannelManager.wsdl')); exit; }
        $schemas=['xsd0'=>'ChannelManager.xsd','xsd1'=>'ChannelManager2.xsd','xsd2'=>'ChannelManager1.xsd','xsd3'=>'ChannelManager3.xsd'];
        if(is_string($_GET['xsd']??null) && isset($schemas[$_GET['xsd']])) { echo str_replace('https://logomanager.example.invalid',rtrim(config('APP_URL','https://logomanager.example.invalid'),'/'),file_get_contents(dirname(__DIR__).'/resources/'.$schemas[$_GET['xsd']])); exit; }
        http_response_code(405); header('Allow: POST, GET'); echo soapFault('A SOAP POST or ?wsdl request is required.'); exit;
    }
    if($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); echo soapFault('POST is required.'); exit; }
    try { $request=parseSoapRequest(file_get_contents('php://input',false,null,0,1048577)); echo soapResponse(findLogos(...$request)); }
    catch(InvalidArgumentException $ex) { http_response_code(500); echo soapFault($ex->getMessage()); }
    catch(Throwable $ex) { error_log((string)$ex); http_response_code(500); echo soapFault('The service is temporarily unavailable.',false); }
    exit;
}
if($path==='/api/logos') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); header('Allow: POST'); echo '{"error":"POST required"}'; exit; }
        $body=json_decode(file_get_contents('php://input',false,null,0,1048577),true,32,JSON_THROW_ON_ERROR);
        if(!is_array($body) || !is_array($body['names']??null) || !is_int($body['type']??null) || !is_string($body['region']??null)) throw new InvalidArgumentException('names, type and region are required.');
        echo json_encode((object)findLogos($body['names'],$body['type'],$body['region']),JSON_THROW_ON_ERROR);
    } catch(InvalidArgumentException|JsonException $ex) { http_response_code(400); echo json_encode(['error'=>$ex->getMessage()]); }
    catch(Throwable $ex) { error_log((string)$ex); http_response_code(503); echo '{"error":"Service unavailable"}'; } exit;
}
ini_set('session.use_strict_mode','1'); ini_set('session.use_only_cookies','1'); session_name('LOGOMANAGER');
session_set_cookie_params(['httponly'=>true,'secure'=>config('SESSION_SECURE','1')==='1','samesite'=>'Lax','path'=>'/']); session_start();
header("Content-Security-Policy: default-src 'self'; img-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Cache-Control: no-store');
if($path==='/captcha.png') renderCaptcha();
$error=null;
try {
    $currentUser=user(); $isModerator=moderator();
    if($_SERVER['REQUEST_METHOD']==='POST') {
        checkCsrf(); $action=input('action',30);
        match($action) {
            'login'=>loginAction(), 'register'=>registerAction(), 'password-change'=>changePasswordAction(), 'suggest'=>saveSuggestion(), 'approve'=>moderateSuggestion(true),
            'decline'=>moderateSuggestion(false), 'channel'=>saveChannel(), 'message'=>saveMessage(), 'provider'=>addProvider(),
            'user-role','user-delete'=>userAdminAction(),
            'notification-preferences'=>saveNotificationPreferences(),
            'logout'=>(function(){ $_SESSION=[]; session_regenerate_id(true); redirect('/'); })(),
            default=>throw new InvalidArgumentException('Unknown action.'),
        };
    }
} catch(InvalidArgumentException $ex) { $error=$ex->getMessage(); http_response_code(422); }
catch(RuntimeException $ex) {
    if(in_array($ex->getCode(),[403,429],true)) { $error=$ex->getMessage(); http_response_code($ex->getCode()); }
    else { error_log((string)$ex); $error='The database is not available or has not been configured.'; http_response_code(503); }
} catch(Throwable $ex) { error_log((string)$ex); $error='Your changes could not be saved.'; http_response_code(500); }
try { require dirname(__DIR__).'/src/views.php'; }
catch(Throwable $ex) { error_log((string)$ex); http_response_code(503); echo '<p class="notice">The database has not been configured. Please follow the installation guide.</p></main></body></html>'; }

