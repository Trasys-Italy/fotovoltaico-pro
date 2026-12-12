<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/fcc-access-core.php';fccRequireSession();
// FCC authenticated endpoint; environment validated by fccRequireSession().
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
function respond(int $code,string $message):never{http_response_code($code);echo json_encode(['message'=>$message],JSON_UNESCAPED_UNICODE);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||($_SERVER['HTTP_ORIGIN']??'')!==fccOrigin()||($_SERVER['HTTP_X_FCC_REQUEST']??'')!=='send-proposal')respond(403,'Richiesta non consentita.');
// Explicit server authentication, not an application/backend login.
// FCC session is mandatory; outer staging authentication remains managed by hosting.
if(!preg_match('~^application/json(?:;.*)?$~i',$_SERVER['CONTENT_TYPE']??'')||(int)($_SERVER['CONTENT_LENGTH']??0)>64000)respond(413,'Richiesta non valida.');
$raw=file_get_contents('php://input',false,null,0,64001);if(!is_string($raw)||strlen($raw)>64000)respond(413,'Richiesta troppo grande.');
$data=json_decode($raw,true);
function emailAddress(mixed $v):string{if(!is_string($v)||strlen($v)>254||!filter_var($v,FILTER_VALIDATE_EMAIL)||preg_match('/[\x00-\x20\x7f]/',$v))throw new InvalidArgumentException('email');return $v;}
function fccPdf(array $lines):string{
 if(count($lines)<10||count($lines)>500||!in_array($lines[0]??'', ['FOTOVOLTAICO PRO - CONFIGURATORE COMMERCIALE','FOTOVOLTAICO PRO - FCC 0.3.33'], true))throw new InvalidArgumentException('report');
 $all=[];foreach($lines as $line){if(!is_string($line)||strlen($line)>1000||preg_match('/[\x00-\x1f\x7f]/',$line))throw new InvalidArgumentException('line');
 $line=strtr($line,['€'=>'EUR','–'=>'-','—'=>'-','’'=>"'",'±'=>'+/-','²'=>'2','·'=>' / ']);
 $line=preg_replace('/[^\x20-\x7e]/u','?',$line);if(!is_string($line))throw new InvalidArgumentException('encoding');
 foreach(explode("\n",wordwrap($line,86,"\n",true)) as $part)$all[]=$part;}
 if(count($all)>1000)throw new InvalidArgumentException('report size');
 $objs=['<< /Type /Catalog /Pages 2 0 R >>','','<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];$kids=[];
 foreach(array_chunk($all,46) as $page){$id=count($objs)+1;$kids[]=$id.' 0 R';$stream="BT /F1 10 Tf 14 TL 44 790 Td ";
 foreach($page as $s){$color=str_starts_with($s,'Vantaggio mensile')?'0.06 0.29 0.16':(preg_match('/GSE|CER/i',$s)?'0.08 0.43 0.23':(preg_match('/risparmio/i',$s)?'0.63 0.15 0.12':'0 0 0'));$stream.=$color.' rg ('.str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$s).") Tj T*\n";}
 $stream.='ET';$objs[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.($id+1).' 0 R >>';$objs[]='<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";}
 $objs[1]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';$pdf="%PDF-1.4\n";$offsets=[];
 foreach($objs as $i=>$obj){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$obj."\nendobj\n";}$xref=strlen($pdf);$pdf.="xref\n0 ".(count($objs)+1)."\n0000000000 65535 f \n";foreach($offsets as $off)$pdf.=sprintf("%010d 00000 n \n",$off);return $pdf."trailer\n<< /Size ".(count($objs)+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
}
function validPrivate(string $path,int $mode):bool{return !is_link($path)&&realpath($path)===$path&&(fileperms($path)&0777)===$mode;}
function keyRead(string $dir):string{$p=$dir.'/app.key';if(!is_file($p)||!validPrivate($p,0600))throw new RuntimeException('key');$k=file_get_contents($p);if(strlen($k)!==SODIUM_CRYPTO_SECRETBOX_KEYBYTES)throw new RuntimeException('key');return $k;}
function seal(string $s,string $k):string{$n=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);return base64_encode($n.sodium_crypto_secretbox($s,$n,$k));}
function unseal(string $s,string $k):string{$v=base64_decode($s,true);if($v===false||strlen($v)<=24)throw new RuntimeException('crypto');$p=sodium_crypto_secretbox_open(substr($v,24),substr($v,0,24),$k);if($p===false)throw new RuntimeException('crypto');return $p;}

function reserveSend(string $root,string $recipient):void{
 $path=$root.'/fcc-mail-rate-v1';if(is_link($path))throw new RuntimeException('rate');$fp=fopen($path,'c+');if(!$fp||!flock($fp,LOCK_EX))throw new RuntimeException('rate');
 try{chmod($path,0600);if(!validPrivate($path,0600))throw new RuntimeException('rate');$now=time();$old=json_decode(stream_get_contents($fp,65536),true);$rows=is_array($old)?array_values(array_filter($old,fn($r)=>is_array($r)&&is_int($r['t']??null)&&$r['t']>$now-86400)):[];$key=hash_hmac('sha256',strtolower($recipient),keyRead($root));$recent=0;$same=0;foreach($rows as $row){if($row['t']>$now-60)$recent++;if(($row['k']??'')===$key&&$row['t']>$now-3600)$same++;}if(count($rows)>=40||$recent>=3||$same>=2)respond(429,'Limite temporaneo di invio raggiunto.');$rows[]=['t'=>$now,'k'=>$key];rewind($fp);ftruncate($fp,0);if(fwrite($fp,json_encode($rows,JSON_THROW_ON_ERROR))===false||!fflush($fp))throw new RuntimeException('rate');}finally{flock($fp,LOCK_UN);fclose($fp);}
}
try{
 if(!is_array($data)||!is_array($data['lines']??null))throw new InvalidArgumentException('data');
 $to=emailAddress($data['to']??null);$cc=emailAddress($data['cc']??null);$pdf=fccPdf($data['lines']);
}catch(InvalidArgumentException $e){respond(400,'Verificare email cliente, email agente e proposta.');}
try{
 $root=fccPrivateRoot();if(!validPrivate($root,0700))throw new RuntimeException('private');
 require __DIR__.'/../backend/smtp-core.php';
 $cfg=smtpLoad($root);if(!$cfg)throw new RuntimeException('smtp missing');
 require_once __DIR__.'/../backend/plugins/tps-security/src/TpsSecurity.php';
 $sec=TpsSecurity::forInstall($root,[webCoreHost(fccEnvironment())]);
 if(!$sec->enabled('smtp'))respond(503,'Attivare TPS Security SMTP nel backend.');
 $token=$data['token']??null;if(!is_string($token))respond(422,'Controllo anti-spam necessario.');
 reserveSend($root,$to);
 $verified=$sec->verify('smtp',$token,(string)($_SERVER['REMOTE_ADDR']??''));
 if(!$verified->allowed)respond(422,'Controllo anti-spam non superato. Riprovare.');
 $ips=gethostbynamel($cfg['host']);if(!$ips)throw new RuntimeException('dns');foreach($ips as $ip)if(!smtpPublicIp($ip))throw new RuntimeException('destination');
 $boundary='fcc-'.bin2hex(random_bytes(24));$ccHeader=strcasecmp($to,$cc)===0?'':"Cc: <".$cc.">\r\n";
 $message="Gentile cliente,\n\nin allegato trova la proposta commerciale preliminare elaborata con Fotovoltaico Pro.\nPer informazioni puo contattare il suo agente di riferimento.\n\nFotovoltaico Pro\nhttps://fotovoltaicopro.it/\n";
 $body=smtpFromHeader($cfg)."\r\nTo: <".$to.">\r\n".$ccHeader.($cfg['reply']!==''?"Reply-To: <".$cfg['reply'].">\r\n":"")."Subject: Fotovoltaico Pro - Proposta commerciale\r\nDate: ".gmdate('D, d M Y H:i:s +0000')."\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"".$boundary."\"\r\n\r\n--".$boundary."\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($message))."--".$boundary."\r\nContent-Type: application/pdf; name=\"Fotovoltaico-Pro-proposta-commerciale.pdf\"\r\nContent-Disposition: attachment; filename=\"Fotovoltaico-Pro-proposta-commerciale.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($pdf))."--".$boundary."--\r\n";
 $stream=fopen('php://memory','w+');fwrite($stream,$body);rewind($stream);$scheme=$cfg['port']==='465'?'smtps':'smtp';$ch=curl_init($scheme.'://'.$cfg['host'].':'.$cfg['port']);
 try{if(!curl_setopt_array($ch,[CURLOPT_PROTOCOLS=>CURLPROTO_SMTP|CURLPROTO_SMTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_RESOLVE=>[$cfg['host'].':'.$cfg['port'].':'.$ips[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,CURLOPT_USE_SSL=>CURLUSESSL_ALL,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSLVERSION=>CURL_SSLVERSION_TLSv1_2,CURLOPT_USERNAME=>$cfg['username'],CURLOPT_PASSWORD=>$cfg['password'],CURLOPT_MAIL_FROM=>'<'.$cfg['from'].'>',CURLOPT_MAIL_RCPT=>array_values(array_unique(['<'.$to.'>','<'.$cc.'>'])),CURLOPT_UPLOAD=>true,CURLOPT_INFILE=>$stream,CURLOPT_INFILESIZE=>strlen($body),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25]))throw new RuntimeException('smtp setup');if(curl_exec($ch)===false)throw new RuntimeException('smtp transport');}finally{curl_close($ch);fclose($stream);}
 respond(200,'Proposta accettata dal server SMTP.');
}catch(Throwable $e){respond(503,'Invio non riuscito. Verificare configurazione SMTP o riprovare.');}
