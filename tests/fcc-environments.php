<?php
declare(strict_types=1);
require __DIR__.'/../backend/fcc-access-core.php';
function checkEnv(bool $ok):void{if(!$ok)throw new RuntimeException('assertion');}
$_SERVER=['HTTPS'=>'on','HTTP_HOST'=>'staging.fotovoltaicopro.it'];
checkEnv(fccEnvironment()==='staging');
checkEnv(fccOrigin()==='https://staging.fotovoltaicopro.it');
checkEnv(webCorePrivateDir('staging','/home/test')==='/home/test/fotovoltaicopro-private/staging');
checkEnv(webCorePrivateDir('production','/home/test')==='/home/test/fotovoltaicopro-private/production');
checkEnv(webCoreEnvironmentFor(['HTTPS'=>'on','HTTP_HOST'=>'fotovoltaicopro.it'])===null);
checkEnv(webCoreEnvironmentFor(['HTTPS'=>'off','HTTP_HOST'=>'staging.fotovoltaicopro.it'])===null);
checkEnv(webCoreEnvironmentFor(['HTTPS'=>'on','HTTP_HOST'=>'example.invalid'])===null);
$cfg=['environment'=>'staging','database'=>['name'=>'test_fv_stage','user'=>'test_fv_stage','password'=>'synthetic-only','host'=>'localhost']];
checkEnv(webCoreDatabaseConfig($cfg,'staging')['name']==='test_fv_stage');
try{webCoreDatabaseConfig($cfg,'production');throw new LogicException('cross environment accepted');}catch(RuntimeException $e){}
$cfg['environment']='production';
try{webCoreDatabaseConfig($cfg,'production');throw new LogicException('cross database accepted');}catch(RuntimeException $e){}
echo "FCC environment checks passed\n";
