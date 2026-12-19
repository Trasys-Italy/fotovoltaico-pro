<?php
declare(strict_types=1);
function operationalSchema(PDO $pdo):void{
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_operational_auth (account_id BIGINT UNSIGNED PRIMARY KEY,password_hash VARCHAR(255) NOT NULL,totp_cipher TEXT NOT NULL,last_step BIGINT NOT NULL,recovery_hash VARCHAR(255) NOT NULL,activated_at DATETIME NOT NULL,FOREIGN KEY(account_id) REFERENCES twc_pending_accounts(id) ON DELETE CASCADE) ENGINE=InnoDB");
}
function invitationLookup(PDO $pdo,string $hash,bool $lock=false):?array{
 $q=$pdo->prepare("SELECT p.id,p.username,p.email,p.role_id FROM twc_pending_accounts p JOIN twc_account_invites i ON i.account_id=p.id LEFT JOIN twc_operational_auth a ON a.account_id=p.id LEFT JOIN twc_staff_state s ON s.account_id=p.id WHERE COALESCE(s.status,'active')='active' AND i.token_hash=? AND i.delivery='accepted' AND i.expires_at>UTC_TIMESTAMP() AND a.account_id IS NULL".($lock?' FOR UPDATE':''));
 $q->execute([$hash]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function operationalFind(PDO $pdo,int $id):?array{
 $q=$pdo->prepare("SELECT p.id,p.username,p.email,p.role_id,a.password_hash,a.totp_cipher,a.last_step,a.recovery_hash,COALESCE(s.status,'active') status,COALESCE(s.generation,0) generation FROM twc_pending_accounts p JOIN twc_operational_auth a ON a.account_id=p.id LEFT JOIN twc_staff_state s ON s.account_id=p.id WHERE p.id=?");$q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function operationalFingerprint(array $a):string{return hash('sha256',json_encode([$a['id'],$a['username'],$a['email'],$a['role_id'],$a['password_hash'],$a['totp_cipher'],$a['recovery_hash'],(int)($a['generation']??0)],JSON_THROW_ON_ERROR));}
function operationalSessionValid(array $a,array $s):bool{return staffEnabled($a)&&($a['role_id']==='operational_admin'||ordinaryRole($a['role_id']))&&is_string($s['operational_fingerprint']??null)&&hash_equals(operationalFingerprint($a),$s['operational_fingerprint']);}
function activationFormStart():void{echo '<form method="post" action="./"><input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';}
// Use the same registered operational panels and role checks as TPS Core.
function fvpOperationalRuntime(PDO $pdo,string $dir):?TwcRuntime{
 require_once __DIR__.'/plugin-runtime.php';
 try{
  $runtime=new TwcRuntime($dir,__DIR__.'/plugins',$pdo,(string)webCoreSiteDefinition()['version'],TWC_CORE_ACTIONS);
  foreach($runtime->boot() as $id=>$issue)error_log('TPS plugin operativo '.$id.': '.$issue);
  return $runtime;
 }catch(Throwable $e){error_log('TPS runtime operativo '.get_class($e));return null;}
}
function fvpOperationalUser(array $account):array{
 $role=(string)$account['role_id'];
 return ['id'=>(int)$account['id'],'username'=>(string)$account['username'],'role'=>$role,
  'csrf'=>(string)$_SESSION['csrf'],'can'=>static fn(string $permission):bool=>roleAllows($role,$permission)];
}
function operationalDispatch(PDO $pdo,string $dir,array $admin):void{
 $method=$_SERVER['REQUEST_METHOD']??'GET';$act=$_POST['action']??null;
 $workspace=defined('FVP_WORKSPACE')?FVP_WORKSPACE:null;
 $safe=function()use($workspace):void{header('Location: '.($workspace!==null?'/backend/?ritorno='.$workspace:'./'),true,303);exit;};
 if($workspace===null&&$method==='GET'&&fvpWorkspacePath($_GET['ritorno']??null)!==null){
  $_SESSION['workspace_return']=$_GET['ritorno'];
 }
 $reset=function()use($pdo):void{if(isset($_SESSION['operational_id']))staffSessionDrop($pdo,(int)$_SESSION['operational_id'],$_SESSION['staff_session']??null);$_SESSION=[];if(!session_regenerate_id(true))throw new RuntimeException('session rotate');$_SESSION=['csrf'=>bin2hex(random_bytes(32)),'started'=>time(),'seen'=>time()];};
 if($method==='GET'&&isset($_GET['invite'])){
  $token=$_GET['invite'];$hash=is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)?hash('sha256',$token):'';
  $a=$hash!==''?invitationLookup($pdo,$hash):null;
  if(!$a){$message='Invito non valido, revocato, gia utilizzato o scaduto. Richiedi un nuovo invito.';require __DIR__.'/activation-error.php';exit;}
  // Render directly: a cross-site email navigation can lose Strict cookies on redirects.
  // Only a valid invitation may switch an existing authenticated session.
  if(isset($_SESSION['registry_id'])){$q=$pdo->prepare('DELETE FROM twc_security_sessions WHERE id=?');$q->execute([$_SESSION['registry_id']]);}
  $reset();
  $pending=['hash'=>$hash,'until'=>time()+600,'secret'=>bin2hex(random_bytes(20))];
  $_SESSION['activation']=$pending;$message='';
  require __DIR__.'/activation-view.php';exit;
 }
 if(isset($_SESSION['operational_id'])){
  $a=operationalFind($pdo,(int)$_SESSION['operational_id']);
  if(!$a||!operationalSessionValid($a,$_SESSION)||!staffSessionCheck($pdo,$a,$_SESSION['staff_session']??null)){$reset();$safe();}
  if($workspace!==null){
   if(!fvpWorkspaceAllowed($a,$workspace)){http_response_code(403);exit('Area non autorizzata.');}
   fvpWorkspace($pdo,$dir,$workspace,$a);
  }
  if($method==='GET'&&($return=fvpWorkspacePath($_SESSION['workspace_return']??null))!==null){
   unset($_SESSION['workspace_return']);
   if(fvpWorkspaceAllowed($a,trim($return,'/'))){header('Location: '.$return,true,303);exit;}
  }
  // Serve the SEO Manager stylesheet to authorized operational sessions.
  if($method==='GET'&&isset($_GET['plugin_asset'])){
   $asset=$_GET['plugin_asset'];
   if($asset!=='tps-seo-manager/seo.css'){http_response_code(404);exit;}
   if(!operationalSectionAllowed($a['role_id'],'seo')&&!operationalSectionAllowed($a['role_id'],'analytics')){http_response_code(403);exit;}
   require_once __DIR__.'/plugin-runtime.php';
   session_write_close();
   TwcRuntime::serveAsset($dir,__DIR__.'/plugins',$asset);exit;
  }
  // Transitional local adapter: only the verified operational session may enter the official editor.
  $editorReady=is_file($dir.'/tps-editor-enabled')&&!is_link($dir.'/tps-editor-enabled')&&is_file(__DIR__.'/editor/vendor/decap-cms.js');
  if(isset($_GET['editor_api'])||isset($_GET['editor_preview'])){
   if(!$editorReady||(!operationalSectionAllowed($a['role_id'],'posts')&&!operationalSectionAllowed($a['role_id'],'pages'))){http_response_code(403);exit;}
   require_once __DIR__.'/content/editor-http.php';
   if(isset($_GET['editor_api']))contentEditorApi($pdo,$dir,$a);
   if(is_string($_GET['editor_preview']??null))contentEditorPreviewPage($dir,$a,$_GET['editor_preview']);
   http_response_code(400);exit;
  }

  if($method==='POST'&&is_string($act)&&str_starts_with($act,'p_seo_')){
   $section=$_POST['section']??'seo';
   if($section!=='seo'||!operationalSectionAllowed($a['role_id'],'seo')||
      !is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){
    http_response_code(403);exit('Operazione non autorizzata.');
   }
   $runtime=fvpOperationalRuntime($pdo,$dir);
   $action=$runtime?->opActions[$act]??null;
   $user=fvpOperationalUser($a);
   if(!$action||$action['plugin']!=='tps-seo-manager'||!array_filter($action['permissions'],$user['can'])){
    http_response_code(403);exit('Operazione non disponibile.');
   }
   try{
    $result=(array)$runtime->run($action['plugin'],$action['handler'],$_POST,$_FILES,$user);
    $_SESSION['op_plugin_notice']=(string)($result['notice']??'Operazione completata.');
    auditEvent($pdo,$act,'success');
   }catch(Throwable $e){
    $_SESSION['op_plugin_notice']='Operazione non riuscita.';
    auditEvent($pdo,$act,'failure');
   }
   header('Location: ./?section=seo&tab=parole',true,303);exit;
  }
  if($method==='POST'&&is_string($act)&&str_starts_with($act,'blog_')){
   // Editor manuale Blog (sezione Post): stessa sessione operativa verificata,
   // CSRF e permessi posts.* controllati in backend/blog-editor.php.
   if(!operationalSectionAllowed($a['role_id'],'posts')||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){http_response_code(403);exit('Operazione non autorizzata.');}
   require_once __DIR__.'/blog-editor.php';
   try{$_SESSION['blog_notice']=blogEditorHandlePost($pdo,$dir,$a,$act);}
   catch(Throwable $e){error_log('Editor Blog '.$act.': '.get_class($e).' '.$e->getMessage());auditEvent($pdo,'blog_editor','failure');$_SESSION['blog_notice']='Operazione non riuscita: '.$e->getMessage();}
   $slug=is_string($_POST['slug']??null)&&preg_match('/^[a-z0-9-]+$/D',$_POST['slug'])?'&post='.$_POST['slug']:'';
   header('Location: ./?section=posts'.$slug,true,303);exit;
  }
  if($method==='POST'){
   if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])||!in_array($act,['logout','operational_password','operational_mfa_begin','operational_mfa_finish','operational_mfa_cancel','operational_nickname','staff_create','staff_resend','staff_state','staff_revoke','staff_revoke_self','staff_edit','staff_delete','staff_cancel_invite'],true)){http_response_code(403);exit('Operazione non autorizzata.');}
   if(in_array($act,['staff_create','staff_resend','staff_state','staff_revoke','staff_edit','staff_delete','staff_cancel_invite'],true))staffManage($pdo,$dir,$a,$admin);
   if($act==='staff_revoke_self'){
    limitAttempt($dir);$pw=$_POST['current_password']??null;$otp=$_POST['otp']??null;
    $step=is_string($pw)&&strlen($pw)<=256&&is_string($otp)&&password_verify($pw,$a['password_hash'])?otpStep(unseal($a['totp_cipher'],keyRead($dir)),$otp,(int)$a['last_step']):null;
    $done=false;if($step!==null){$pdo->beginTransaction();try{$q=$pdo->prepare('UPDATE twc_operational_auth SET last_step=? WHERE account_id=? AND last_step<? AND BINARY password_hash=BINARY ? AND BINARY totp_cipher=BINARY ?');$q->execute([$step,$a['id'],$step,$a['password_hash'],$a['totp_cipher']]);if($q->rowCount()!==1)throw new RuntimeException('authentication');$q=$pdo->prepare('DELETE FROM twc_staff_sessions WHERE account_id=? AND id<>?');$q->execute([$a['id'],$_SESSION['staff_session']]);$pdo->commit();$done=true;}catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();}}
    if(!$done)$_SESSION['auth_error']=true;$_SESSION['op_notice']=$done?'Altre sessioni revocate.':'Autenticazione errata.';auditEvent($pdo,'staff_self_revoke',$done?'success':'failure');header('Location: ./?section=profile',true,303);exit;
   }
   if($act==='operational_nickname'){
    try{$nickname=nicknameInput($_POST['nickname']??null);nicknameSave($pdo,'operational',(int)$a['id'],$nickname);unset($_SESSION['op_mfa']);auditEvent($pdo,'operational_nickname','success');$_SESSION['op_notice']='Nickname aggiornato.';}catch(InvalidArgumentException $ex){$_SESSION['op_notice']='Nickname non valido: massimo 24 caratteri, lettere, numeri, spazi, punto, trattino o underscore.';}header('Location: ./?section=profile',true,303);exit;
   }
   if(in_array($act,['operational_mfa_begin','operational_mfa_finish','operational_mfa_cancel'],true)){
    $notice='Configurazione annullata.';
    if($act==='operational_mfa_cancel'){unset($_SESSION['op_mfa']);}
    else{
     limitAttempt($dir);
     if($act==='operational_mfa_begin'){
      $pw=$_POST['current_password']??null;$otp=$_POST['otp']??null;
      $step=is_string($pw)&&strlen($pw)<=256&&is_string($otp)&&password_verify($pw,$a['password_hash'])?otpStep(unseal($a['totp_cipher'],keyRead($dir)),$otp,(int)$a['last_step']):null;
      $notice='Autenticazione errata.';$_SESSION['auth_error']=true;
      if($step!==null){
       $q=$pdo->prepare('UPDATE twc_operational_auth SET last_step=? WHERE account_id=? AND last_step<? AND BINARY password_hash=BINARY ? AND BINARY totp_cipher=BINARY ?');$q->execute([$step,$a['id'],$step,$a['password_hash'],$a['totp_cipher']]);
       if($q->rowCount()===1){$_SESSION['op_mfa']=['secret'=>bin2hex(random_bytes(20)),'until'=>time()+600,'fingerprint'=>operationalFingerprint($a)];unset($_SESSION['auth_error']);$notice='Scansiona il nuovo QR Code. Il vecchio Authenticator resta valido fino alla conferma.';}
      }
     }else{
      $pending=$_SESSION['op_mfa']??null;$otp=$_POST['new_otp']??null;
      $notice='Autenticazione errata o configurazione scaduta.';$_SESSION['auth_error']=true;
      if(is_array($pending)&&$pending['until']>=time()&&hash_equals(operationalFingerprint($a),$pending['fingerprint'])&&is_string($otp)){
       $step=otpStep(hex2bin($pending['secret']),$otp);
       if($step!==null){
        $q=$pdo->prepare('UPDATE twc_operational_auth SET totp_cipher=?,last_step=? WHERE account_id=? AND BINARY password_hash=BINARY ? AND BINARY totp_cipher=BINARY ?');$q->execute([seal(hex2bin($pending['secret']),keyRead($dir)),$step,$a['id'],$a['password_hash'],$a['totp_cipher']]);
        if($q->rowCount()===1){auditEvent($pdo,'operational_mfa_change','success');$reset();$_SESSION['profile_notice']=true;$safe();}
       }
      }else{unset($_SESSION['op_mfa']);}
     }
    }
    $_SESSION['op_notice']=$notice;header('Location: ./?section=profile',true,303);exit;
   }
   if($act==='operational_password'){
    limitAttempt($dir);$pw=$_POST['current_password']??null;$new=$_POST['new_password']??null;$otp=$_POST['otp']??null;
    $step=is_string($pw)&&strlen($pw)<=256&&is_string($new)&&strlen($new)<=256&&mb_strlen($new)>=15&&$new===($_POST['confirm_password']??null)&&is_string($otp)&&password_verify($pw,$a['password_hash'])?otpStep(unseal($a['totp_cipher'],keyRead($dir)),$otp,(int)$a['last_step']):null;
    if($step!==null){$q=$pdo->prepare('UPDATE twc_operational_auth SET password_hash=?,last_step=? WHERE account_id=? AND last_step<? AND BINARY password_hash=BINARY ? AND BINARY totp_cipher=BINARY ?');$q->execute([password_hash($new,PASSWORD_ARGON2ID),$step,$a['id'],$step,$a['password_hash'],$a['totp_cipher']]);if($q->rowCount()===1){auditEvent($pdo,'operational_password','success');$reset();$_SESSION['profile_notice']=true;$safe();}}
    auditEvent($pdo,'operational_password','failure');$_SESSION['auth_error']=true;$_SESSION['op_notice']='Autenticazione errata.';header('Location: ./?section=profile',true,303);exit;
   }
   $reset();$safe();
  }
  $section=$_GET['section']??'home';
  if(!is_string($section)||!in_array($section,['home','posts','pages','media','seo','analytics','ai','commerce','profile','users'],true)||!operationalSectionAllowed($a['role_id'],$section)){http_response_code(403);exit('Sezione non autorizzata.');}
  if($editorReady&&in_array($section,['posts','pages','media'],true)){require_once __DIR__.'/content/editor-http.php';contentEditorPage($pdo,$dir,$a,$section);}
  if(isset($_SESSION['op_mfa'])&&($_SESSION['op_mfa']['until']??0)<time())unset($_SESSION['op_mfa']);
  $staffRows=[];$staffReady=false;if($section==='users'&&($staffReady=staffAvailable($pdo)))$staffRows=$pdo->query("SELECT p.id,p.username,p.email,p.role_id,a.activated_at,i.delivery,i.expires_at,COALESCE(s.status,'active') status,COALESCE(f.first_name,'') first_name,COALESCE(f.last_name,'') last_name,COALESCE(n.nickname,'') nickname FROM twc_pending_accounts p LEFT JOIN twc_operational_auth a ON a.account_id=p.id LEFT JOIN twc_account_invites i ON i.account_id=p.id LEFT JOIN twc_staff_state s ON s.account_id=p.id LEFT JOIN twc_staff_profiles f ON f.account_id=p.id LEFT JOIN twc_user_nicknames n ON n.identity_type='operational' AND n.identity_id=p.id WHERE p.role_id<>'operational_admin' ORDER BY p.id")->fetchAll(PDO::FETCH_ASSOC);
  $ownSessions=$section==='profile'?staffSessionList($pdo,$a):[];$staffHistory=[];$targetSessions=[];$revokeHistory=[];
  if($section==='users'&&$staffReady){$id=filter_var($_GET['manage']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id){$target=operationalFind($pdo,$id);if($target&&ordinaryRole($target['role_id']))$targetSessions=staffSessionList($pdo,$target);$q=$pdo->prepare('SELECT h.*,p.username actor_name FROM twc_staff_history h JOIN twc_pending_accounts p ON p.id=h.actor_id WHERE h.target_id=? ORDER BY h.id DESC LIMIT 50');$q->execute([$id]);$staffHistory=$q->fetchAll(PDO::FETCH_ASSOC);$q=$pdo->prepare('SELECT h.changed_at,p.username actor_name FROM twc_staff_session_audit h JOIN twc_pending_accounts p ON p.id=h.actor_id WHERE h.target_id=? ORDER BY h.id DESC LIMIT 50');$q->execute([$id]);$revokeHistory=$q->fetchAll(PDO::FETCH_ASSOC);}}
  $panel=null;
  if($section==='posts'&&!$editorReady){
   // Editor Decap non attivo (marker assente): editor manuale Blog.
   require_once __DIR__.'/blog-editor.php';
   try{$panel=blogEditorPanel($pdo,$a);}
   catch(Throwable $e){error_log('Editor Blog pannello: '.get_class($e).' '.$e->getMessage());$panel='<section class="panel"><h2>Editor Blog</h2><p role="alert">Editor temporaneamente non disponibile.</p></section>';}
  }
  if(in_array($section,['seo','analytics'],true)){
   $runtime=fvpOperationalRuntime($pdo,$dir);
   $registered=$runtime?->opSections[$section]??null;
   if($registered&&$registered['plugin']==='tps-seo-manager'){
    try{$panel=(string)$runtime->run($registered['plugin'],$registered['render'],$_GET,fvpOperationalUser($a));}
    catch(Throwable $e){error_log('TPS pannello '.$section.' '.get_class($e));}
   }
  }
  $panelNotice=$_SESSION['op_plugin_notice']??null;
  unset($_SESSION['op_plugin_notice']);
  $a['nickname']=nicknameRead($pdo,'operational',(int)$a['id']);require __DIR__.'/operational-view.php';exit;
 }
 if(($_SESSION['auth']??false)===true)return;
 if(!isset($_SESSION['activation']))staffRecoveryDispatch($pdo,$dir,$admin,$reset,$safe);
 $pending=$_SESSION['activation']??null;
 if(is_array($pending)){
  $a=invitationLookup($pdo,$pending['hash']);
  if(!$a||$pending['until']<time()){unset($_SESSION['activation']);$message='Sessione di attivazione scaduta o invito non valido. Riapri il link originale se ancora valido.';require __DIR__.'/activation-error.php';exit;}
  $message='';
  if($method==='POST'){
   if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){http_response_code(403);exit;}
   if($act==='activation_cancel'){unset($_SESSION['activation']);$safe();}
   if($act==='activation_verify'&&!isset($pending['key'])){
    limitAttempt($dir);$pw=$_POST['new_password']??null;$otp=$_POST['otp']??null;
    $step=is_string($otp)?otpStep(hex2bin($pending['secret']),$otp):null;
    if(is_string($pw)&&strlen($pw)<=256&&mb_strlen($pw)>=15&&$pw===($_POST['confirm_password']??null)&&$step!==null){
     $_SESSION['activation']['password_hash']=password_hash($pw,PASSWORD_ARGON2ID);$_SESSION['activation']['step']=$step;$_SESSION['activation']['key']=bin2hex(random_bytes(32));$safe();
    }$_SESSION['auth_error']=true;$message='Autenticazione errata.';
   }elseif($act==='activation_download'&&isset($pending['key'])){
    $_SESSION['activation']['downloaded']=true;header('Content-Type: text/plain; charset=UTF-8');header('Content-Disposition: attachment; filename="Recovery-Key.txt"');echo "Utente: ".$a['username']."\nRecovery Key: ".$pending['key']."\nConservare offline.";exit;
   }elseif($act==='activation_commit'&&isset($pending['key'])&&($pending['downloaded']??false)&&($_POST['saved']??null)==='yes'){
    $pdo->beginTransaction();
    try{
     $q=$pdo->prepare('SELECT id FROM twc_pending_accounts WHERE id=? FOR UPDATE');$q->execute([$a['id']]);
     if(!invitationLookup($pdo,$pending['hash'],true))throw new RuntimeException('invite expired');
     $q=$pdo->prepare('INSERT INTO twc_operational_auth (account_id,password_hash,totp_cipher,last_step,recovery_hash,activated_at) VALUES (?,?,?,?,?,UTC_TIMESTAMP())');$q->execute([$a['id'],$pending['password_hash'],seal(hex2bin($pending['secret']),keyRead($dir)),$pending['step'],password_hash($pending['key'],PASSWORD_ARGON2ID)]);
     $q=$pdo->prepare('DELETE FROM twc_account_invites WHERE account_id=?');$q->execute([$a['id']]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    auditEvent($pdo,'operational_activation','success');$reset();$_SESSION['profile_notice']=true;$safe();
   }else{$message='Completa i passaggi richiesti.';}
  }
  require __DIR__.'/activation-view.php';exit;
 }
 if($method==='POST'&&$act==='login'&&is_string($_POST['username']??null)&&!hash_equals($admin['username'],$_POST['username'])){
  if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){http_response_code(403);exit;}
  $q=$pdo->prepare('SELECT id FROM twc_pending_accounts WHERE BINARY username=BINARY ?');$q->execute([$_POST['username']]);$id=$q->fetchColumn();$a=$id?operationalFind($pdo,(int)$id):null;
  if(!$a)return;
  limitAttempt($dir);$pw=$_POST['password']??null;$otp=$_POST['otp']??null;
  $step=is_string($pw)&&strlen($pw)<=256&&is_string($otp)&&password_verify($pw,$a['password_hash'])?otpStep(unseal($a['totp_cipher'],keyRead($dir)),$otp,(int)$a['last_step']):null;
  if($step!==null&&staffEnabled($a)&&($a['role_id']==='operational_admin'||ordinaryRole($a['role_id']))){
   $q=$pdo->prepare('UPDATE twc_operational_auth SET last_step=? WHERE account_id=? AND last_step<? AND BINARY password_hash=BINARY ? AND BINARY totp_cipher=BINARY ?');$q->execute([$step,$a['id'],$step,$a['password_hash'],$a['totp_cipher']]);
   if($q->rowCount()===1){$return=fvpWorkspacePath($_SESSION['workspace_return']??null);$reset();$_SESSION['operational_id']=(int)$a['id'];$_SESSION['operational_fingerprint']=operationalFingerprint($a);$_SESSION['staff_session']=staffSessionRegister($pdo,$a);auditEvent($pdo,'operational_login','success');if($return!==null&&fvpWorkspaceAllowed($a,trim($return,'/'))){header('Location: '.$return,true,303);exit;}$safe();}
  }
  auditEvent($pdo,'operational_login','failure');$_SESSION['auth_error']=true;$_SESSION['activation_error']='Autenticazione errata.';$safe();
 }
}
