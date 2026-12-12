<?php
declare(strict_types=1);
ini_set('display_errors','0');
require_once __DIR__.'/../backend/fcc-access-core.php';fccRequireSession();
require_once __DIR__.'/../backend/fcc-catalog.php';
header('Content-Type: application/json; charset=utf-8');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);exit;}
try{
 $pdo=fccCatalogDb();
 if(($_GET['action']??'')==='products'){
  $q=$pdo->prepare("SELECT p.kwp,p.assistance,l.version,l.id AS list_id FROM fcc_products p JOIN fcc_price_lists l ON l.id=p.list_id WHERE l.id=(SELECT MAX(id) FROM fcc_price_lists WHERE supplier=?) ORDER BY p.kwp");
  $q->execute(['AF Fotovoltaico - DLL']);echo json_encode(['products'=>$q->fetchAll(PDO::FETCH_ASSOC)],JSON_THROW_ON_ERROR);exit;
 }
 if(($_GET['action']??'')==='price'){
  $kw=$_GET['kwp']??'';if(!is_string($kw)||!preg_match('/^\d{1,4}(?:\.\d{1,2})?$/D',$kw)){http_response_code(400);exit;}
  $q=$pdo->prepare("SELECT p.kwp,p.price,p.assistance FROM fcc_products p JOIN fcc_price_lists l ON l.id=p.list_id WHERE l.id=(SELECT MAX(id) FROM fcc_price_lists WHERE supplier=?) AND p.kwp=? LIMIT 1");$q->execute(['AF Fotovoltaico - DLL',$kw]);echo json_encode(['quote'=>$q->fetch(PDO::FETCH_ASSOC)?:null],JSON_THROW_ON_ERROR);exit;
 }
 $kw=$_GET['kwp']??'';$method=$_GET['method']??'';$period=$_GET['period']??'';
 if(!is_string($kw)||!preg_match('/^\d{1,4}(?:\.\d{1,2})?$/D',$kw)||!in_array($method,['lease','rental'],true)||!in_array($period,['monthly','quarterly'],true)){http_response_code(400);exit;}
 $q=$pdo->prepare("SELECT l.id AS list_id,l.version,p.kwp,p.price,p.assistance,p.fee,f.amount,f.payments,f.fiscal_reference FROM fcc_price_lists l JOIN fcc_products p ON p.list_id=l.id JOIN fcc_financing f ON f.list_id=p.list_id AND f.kwp=p.kwp WHERE l.id=(SELECT MAX(id) FROM fcc_price_lists WHERE supplier=?) AND f.method=? AND f.period=? AND p.kwp=? LIMIT 1");
 $q->execute(['AF Fotovoltaico - DLL',$method,$period,$kw]);$row=$q->fetch(PDO::FETCH_ASSOC);echo json_encode(['quote'=>$row?:null],JSON_THROW_ON_ERROR);
}catch(Throwable $e){http_response_code(503);echo '{"quote":null}';}
