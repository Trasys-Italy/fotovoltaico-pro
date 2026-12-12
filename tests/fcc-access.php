<?php
declare(strict_types=1);
require __DIR__.'/../backend/fcc-access-core.php';
$root=sys_get_temp_dir().'/fcc-access-test-'.bin2hex(random_bytes(8));mkdir($root,0700);
function ck(bool $b):void{if(!$b)throw new RuntimeException('assertion failed');}
try{ck(fccPasswordHash($root)===null);ck(!fccSessionValid(null,[],time()));try{fccSavePassword($root,'short','short');throw new RuntimeException('accepted short');}catch(InvalidArgumentException $e){}
fccSavePassword($root,'test-only-long-password','test-only-long-password');$h=fccPasswordHash($root);ck(password_verify('test-only-long-password',$h));ck(!password_verify('incorrect',$h));ck((fileperms($root.'/fcc-access.hash')&0777)===0600);
try{fccSavePassword($root,'different-password-one','different-password-two');throw new RuntimeException('accepted mismatch');}catch(InvalidArgumentException $e){ck($e->getMessage()==='mismatch');}ck(fccPasswordHash($root)===$h);ck(password_verify('test-only-long-password',fccPasswordHash($root)));
$s=['fingerprint'=>hash('sha256',$h),'expires'=>time()+28800];ck(fccSessionValid($h,$s,time()));ck(!fccSessionValid($h,$s,time()+28801));fccSavePassword($root,'new-test-only-password','new-test-only-password');ck(!fccSessionValid(fccPasswordHash($root),$s,time()));for($i=0;$i<20;$i++)ck(fccRate($root));ck(!fccRate($root));echo "FCC access tests passed\n";
}finally{foreach(glob($root.'/*') as $f)unlink($f);rmdir($root);}
