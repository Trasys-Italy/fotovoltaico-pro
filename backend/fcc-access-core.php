<?php
declare(strict_types=1);
// FVP local FCC access adapter; no changes to master TPS Security.
require_once __DIR__.'/site-config.php';
function fccEnvironment():string{
 $env=webCoreEnvironmentFor($_SERVER);
 if($env===null)throw new RuntimeException('environment');
 if(defined('WEB_CORE_ENVIRONMENT')&&WEB_CORE_ENVIRONMENT!==$env)throw new RuntimeException('environment mismatch');
 return $env;
}
function fccPrivateRoot():string{return webCorePrivateDir(fccEnvironment());}
function fccOrigin():string{return 'https://'.webCoreHost(fccEnvironment());}
function fccPrivateOk(string $path,int $mode):bool{return !is_link($path)&&realpath($path)===$path&&(fileperms($path)&0777)===$mode;}
function fccPasswordHash(string $root):?string{
 if(!fccPrivateOk($root,0700))throw new RuntimeException('private root');
 $p=$root.'/fcc-access.hash';if(!file_exists($p)&&!is_link($p))return null;
 if(!fccPrivateOk($p,0600)||!is_file($p)||filesize($p)>512)throw new RuntimeException('private hash');
 $hash=trim((string)file_get_contents($p));if(password_get_info($hash)['algoName']!=='argon2id')throw new RuntimeException('invalid hash');return $hash;
}
function fccValidatePassword(mixed $pw,mixed $confirm):void{
 if(!is_string($pw)||!is_string($confirm)||strlen($pw)<12||strlen($pw)>256)throw new InvalidArgumentException('length');
 if(!hash_equals($pw,$confirm))throw new InvalidArgumentException('mismatch');
}
function fccSavePassword(string $root,mixed $pw,mixed $confirm):void{
 fccValidatePassword($pw,$confirm);
 fccPasswordHash($root);$hash=password_hash($pw,PASSWORD_ARGON2ID);$tmp=$root.'/.fcc-access-'.bin2hex(random_bytes(16));$fp=fopen($tmp,'xb');if(!$fp)throw new RuntimeException('write');
 try{chmod($tmp,0600);if(fwrite($fp,$hash)!==strlen($hash)||!fflush($fp))throw new RuntimeException('write');fclose($fp);$fp=null;if(!rename($tmp,$root.'/fcc-access.hash'))throw new RuntimeException('rename');clearstatcache(true,$root.'/fcc-access.hash');$stored=fccPasswordHash($root);if($stored===null||!hash_equals($hash,$stored)||!password_verify($pw,$stored))throw new RuntimeException('readback');}finally{if(is_resource($fp))fclose($fp);if(is_file($tmp))unlink($tmp);}
}
function fccRate(string $root):bool{
 $p=$root.'/fcc-access-rate';if(is_link($p))throw new RuntimeException('rate');$fp=fopen($p,'c+');if(!$fp||!flock($fp,LOCK_EX))throw new RuntimeException('rate');
 try{chmod($p,0600);if(!fccPrivateOk($p,0600))throw new RuntimeException('rate');$now=time();$rows=json_decode(stream_get_contents($fp,65536),true);$rows=is_array($rows)?array_values(array_filter($rows,fn($t)=>is_int($t)&&$t>$now-900)):[];if(count($rows)>=20)return false;$rows[]=$now;rewind($fp);ftruncate($fp,0);$s=json_encode($rows);if(fwrite($fp,$s)!==strlen($s)||!fflush($fp))throw new RuntimeException('rate');return true;}finally{flock($fp,LOCK_UN);fclose($fp);}
}
function fccSessionStart():void{
 if(session_status()===PHP_SESSION_ACTIVE)throw new RuntimeException('session conflict');
 ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');ini_set('session.gc_maxlifetime','28800');
 session_name('__Secure-FVPfcc');session_set_cookie_params(['lifetime'=>0,'path'=>'/fcc/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
 if(!session_start())throw new RuntimeException('session');
}
function fccSessionValid(?string $hash,array $session,int $now):bool{
 return $hash!==null&&is_string($session['fingerprint']??null)&&is_int($session['expires']??null)&&$session['expires']>$now&&hash_equals(hash('sha256',$hash),$session['fingerprint']);
}
function fccRequireEnvironment():void{
 header('Cache-Control: no-store, private');header('X-Robots-Tag: noindex, nofollow');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');
 try{fccEnvironment();}catch(Throwable $e){http_response_code(403);exit;}
}
function fccRequireSession():void{
 fccRequireEnvironment();
 try{fccSessionStart();$ok=fccSessionValid(fccPasswordHash(fccPrivateRoot()),$_SESSION,time());session_write_close();if($ok)return;}catch(Throwable $e){}
 http_response_code(401);header('Content-Type: application/json; charset=utf-8');echo '{"message":"Accedi al configuratore commerciale."}';exit;
}
