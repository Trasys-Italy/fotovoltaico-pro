<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/fcc-access-core.php';fccRequireSession();
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(403);exit;}
try{require_once __DIR__.'/../backend/plugins/tps-security/src/TpsSecurity.php';$sec=TpsSecurity::forInstall(fccPrivateRoot(),[webCoreHost(fccEnvironment())]);echo json_encode(['siteKey'=>$sec->publicSiteKey('smtp')]);}catch(Throwable $e){http_response_code(503);echo '{"siteKey":null}';}
