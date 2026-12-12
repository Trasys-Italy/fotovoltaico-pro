<?php
declare(strict_types=1);
function fccCatalogDb():PDO{
 $dir=fccPrivateRoot();if(!fccPrivateOk($dir,0700)||!fccPrivateOk($dir.'/config.php',0600))throw new RuntimeException('config');
 ob_start();try{$cfg=require $dir.'/config.php';}finally{ob_end_clean();}
 $env=fccEnvironment();$db=webCoreDatabaseConfig($cfg,$env);
 if($db['user']!==$db['name'])throw new RuntimeException('database user mismatch');
 return webCorePdo($db);
}
function fccCatalogSchema(PDO $pdo):void{
 $pdo->exec("CREATE TABLE IF NOT EXISTS fcc_price_lists (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, supplier VARCHAR(80) NOT NULL, version VARCHAR(40) NOT NULL, digest CHAR(64) NOT NULL UNIQUE, imported_at DATETIME NOT NULL, INDEX(supplier,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS fcc_products (list_id BIGINT UNSIGNED NOT NULL, kwp DECIMAL(8,2) NOT NULL, nominal_yield INT UNSIGNED NOT NULL, price DECIMAL(12,2) NOT NULL, assistance TINYINT NOT NULL, fee DECIMAL(10,2) NOT NULL, PRIMARY KEY(list_id,kwp), FOREIGN KEY(list_id) REFERENCES fcc_price_lists(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS fcc_financing (list_id BIGINT UNSIGNED NOT NULL, kwp DECIMAL(8,2) NOT NULL, method VARCHAR(8) NOT NULL, period VARCHAR(10) NOT NULL, payments SMALLINT UNSIGNED NOT NULL, amount DECIMAL(12,2) NOT NULL, fiscal_reference DECIMAL(12,2) NOT NULL, PRIMARY KEY(list_id,kwp,method,period), FOREIGN KEY(list_id,kwp) REFERENCES fcc_products(list_id,kwp)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function fccCatalogParse(string $raw):array{
 if(strlen($raw)>50000)throw new InvalidArgumentException('File troppo grande.');
 $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
 if(!is_array($data)||($data['supplier']??'')!=='AF Fotovoltaico - DLL'||!is_string($data['version']??null)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$data['version'])||!is_array($data['rows']??null)||count($data['rows'])<1||count($data['rows'])>100)throw new InvalidArgumentException('Formato listino non valido.');
 $seen=[];foreach($data['rows'] as $row){
  if(!is_array($row)||count($row)!==13)throw new InvalidArgumentException('Riga non valida.');
  foreach($row as $n)if(!is_int($n)&&!is_float($n)||!is_finite((float)$n)||$n<0||$n>999999999||abs($n*100-round($n*100))>0.0001)throw new InvalidArgumentException('Importo non valido.');
  if($row[0]<=0||$row[0]>5000||$row[1]<=0||$row[2]<=0||!in_array($row[3],[0,1],true)||$row[4]<=0||isset($seen[(string)$row[0]]))throw new InvalidArgumentException('Configurazione duplicata o non valida.');
  $seen[(string)$row[0]]=true;foreach([5,7,9,11] as $i)if($row[$i]<=0)throw new InvalidArgumentException('Rata non valida.');
 }
 return $data;
}
function fccCatalogImport(PDO $pdo,string $raw):int{
 $data=fccCatalogParse($raw);fccCatalogSchema($pdo);$digest=hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));$pdo->beginTransaction();
 try{
  $q=$pdo->prepare('INSERT INTO fcc_price_lists(supplier,version,digest,imported_at) VALUES (?,?,?,UTC_TIMESTAMP())');$q->execute([$data['supplier'],$data['version'],$digest]);$id=(int)$pdo->lastInsertId();
  $prod=$pdo->prepare('INSERT INTO fcc_products(list_id,kwp,nominal_yield,price,assistance,fee) VALUES (?,?,?,?,?,?)');
  $fin=$pdo->prepare('INSERT INTO fcc_financing(list_id,kwp,method,period,payments,amount,fiscal_reference) VALUES (?,?,?,?,?,?,?)');
  foreach($data['rows'] as $row){$prod->execute([$id,...array_slice($row,0,5)]);foreach([['rental','monthly',84,5],['rental','quarterly',28,7],['lease','monthly',84,9],['lease','quarterly',28,11]] as [$m,$p,$n,$i])$fin->execute([$id,$row[0],$m,$p,$n,$row[$i],$row[$i+1]]);}
  $pdo->commit();return count($data['rows']);
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
