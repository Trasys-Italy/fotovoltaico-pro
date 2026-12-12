<?php
declare(strict_types=1);
ini_set('display_errors','0');
require_once __DIR__.'/../backend/fcc-access-core.php';
fccRequireEnvironment();
header('Content-Type: text/html; charset=utf-8');
$notice='';$ready=false;
try{
 fccSessionStart();$root=fccPrivateRoot();$hash=fccPasswordHash($root);$ready=$hash!==null;
 $_SESSION['csrf']??=bin2hex(random_bytes(32));
 if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
  if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])||!in_array($_SERVER['HTTP_ORIGIN']??'',['','null',fccOrigin()],true)){http_response_code(403);exit('Sessione o richiesta non valida. Riaprire /fcc/index.php e riprovare.');}
  if(($_POST['action']??'')==='logout'){$_SESSION=[];session_regenerate_id(true);header('Location: /fcc/index.php',true,303);exit;}
  $pw=$_POST['password']??null;
  if(!$ready)$notice='Accesso non ancora configurato. Contattare l’amministratore.';
  elseif(!fccRate($root)){$notice='Troppi tentativi. Riprovare più tardi.';http_response_code(429);}
  elseif(is_string($pw)&&strlen($pw)<=256&&password_verify($pw,$hash)){session_regenerate_id(true);$_SESSION=['fingerprint'=>hash('sha256',$hash),'expires'=>time()+28800,'csrf'=>bin2hex(random_bytes(32))];header('Location: /fcc/index.php',true,303);exit;}
  else{$notice='Password non corretta.';http_response_code(403);}
 }
 if(fccSessionValid($hash,$_SESSION,time())){
  $csrf=htmlspecialchars($_SESSION['csrf'],ENT_QUOTES,'UTF-8');session_write_close();
  define('FCC_APP_RENDER',true);ob_start();require __DIR__.'/fcc-app.inc.php';$html=ob_get_clean();if(!is_string($html)){http_response_code(503);exit;}
  $logout='<form method="post" action="/fcc/index.php" style="text-align:right;margin:0 0 12px"><input type="hidden" name="csrf" value="'.$csrf.'"><button type="submit" name="action" value="logout">Esci dal configuratore</button></form>';
  echo str_replace('<body><main>','<body><main>'.$logout,$html);exit;
 }
 $csrf=htmlspecialchars($_SESSION['csrf'],ENT_QUOTES,'UTF-8');session_write_close();
}catch(Throwable $e){http_response_code(503);$ready=false;$notice='Accesso temporaneamente non disponibile.';$csrf='';}
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
?><!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Accesso al configuratore commerciale | Fotovoltaico Pro</title><style>*{box-sizing:border-box}body{margin:0;background:#eef3f5;color:#153e50;font:16px system-ui,sans-serif;line-height:1.55}main{max-width:480px;margin:6vh auto;padding:16px}article{background:white;border:1px solid #cbd9df;border-radius:16px;padding:clamp(20px,5vw,36px)}img{width:64px;height:64px}h1{font-size:26px;margin:8px 0}label{display:block;font-weight:650}input,button{width:100%;min-height:48px;font:inherit;border:1px solid #879eaa;border-radius:8px;padding:12px;margin:8px 0}button{background:#153e50;color:white;font-weight:700;cursor:pointer}input:focus-visible,button:focus-visible{outline:3px solid #b77900;outline-offset:3px}.notice{color:#8f211c;background:#fff0ed;padding:12px;border-radius:8px}small{color:#49616d}</style></head><body><main><article><img src="/favicon.svg" alt="Fotovoltaico Pro"><h1>Area commerciale riservata</h1><p>Accedi al configuratore commerciale con la password fornita dall’amministratore.</p><?php if($notice!==''):?><p class="notice" role="alert"><?=htmlspecialchars($notice,ENT_QUOTES,'UTF-8')?></p><?php endif;?><?php if($ready):?><form method="post" action="/fcc/index.php"><input type="hidden" name="csrf" value="<?=$csrf?>"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" maxlength="256" required><button type="submit">Accedi al configuratore</button></form><?php else:?><p>Configuratore non ancora abilitato. Contatta l’amministratore.</p><?php endif;?><small>Fotovoltaico Pro · Accesso riservato</small></article></main></body></html>
