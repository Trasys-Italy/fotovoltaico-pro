<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/fcc-access-core.php';fccRequireSession();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
function fail(int $status): never { http_response_code($status); echo '{"error":"Dati solari non disponibili"}'; exit; }
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')fail(403);
$code=$_GET['code']??null;if(!is_string($code)||!preg_match('/^[0-9]{6}$/D',$code))fail(400);
$rows=json_decode((string)file_get_contents(__DIR__.'/comuni-fsg-v1.json'),true);$town=null;
foreach($rows??[] as $r)if($r['code']===$code){$town=$r;break;}
if(!$town||!is_numeric($town['lat'])||!is_numeric($town['lon']))fail(404);
$params=['lat'=>$town['lat'],'lon'=>$town['lon'],'peakpower'=>1,'loss'=>14,'pvtechchoice'=>'crystSi','mountingplace'=>'free','raddatabase'=>'PVGIS-SARAH3','outputformat'=>'json','usehorizon'=>1];
$suffix='optimal';
if(isset($_GET['tilt'])||isset($_GET['az'])){
 $tilt=$_GET['tilt']??null;$az=$_GET['az']??null;
 if(!is_string($tilt)||!is_string($az)||!is_numeric($tilt)||!is_numeric($az)||(float)$tilt<0||(float)$tilt>90||(float)$az<0||(float)$az>360)fail(400);
 $tilt=(int)round((float)$tilt);$az=(int)round((float)$az)%360;
 $params['angle']=$tilt;$params['aspect']=$az-180;$suffix=$tilt.'-'.$az;
}else $params['optimalangles']=1;
$root=fccPrivateRoot();
if(is_link($root)||realpath($root)!==$root||(fileperms($root)&0777)!==0700)fail(503);
$dir=$root.'/fcc-solar-v1';
if(!is_dir($dir)&&!@mkdir($dir,0700)&&!is_dir($dir))fail(503);
if(is_link($dir)||realpath($dir)!==$dir||(fileperms($dir)&0777)!==0700)fail(503);
$file=$dir.'/'.$code.'-'.$suffix.'.json';
function cached(string $file): bool {if(!is_file($file)||is_link($file)||time()-filemtime($file)>31536000)return false;$d=json_decode((string)file_get_contents($file),true);if(!is_array($d)||!isset($d['annual'],$d['monthly'],$d['date']))return false;$d['cached']=true;echo json_encode($d,JSON_THROW_ON_ERROR);return true;}
if(cached($file))exit;
$lock=fopen($dir.'/.lock','c+');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))fail(429);
try{
 if(cached($file))exit;
 $last=(float)stream_get_contents($lock);if(microtime(true)-$last<1)fail(429);
 rewind($lock);ftruncate($lock,0);fwrite($lock,(string)microtime(true));fflush($lock);
 if(!function_exists('curl_init'))fail(503);
 $ch=curl_init('https://re.jrc.ec.europa.eu/api/v5_3/PVcalc?'.http_build_query($params,'','&',PHP_QUERY_RFC3986));
 curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>18,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
 $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
 if($status!==200||!is_string($raw)||strlen($raw)>1000000)fail(502);
 $d=json_decode($raw,true);$annual=$d['outputs']['totals']['fixed']['E_y']??null;$angle=$d['inputs']['mounting_system']['fixed']['slope']['value']??null;$aspect=$d['inputs']['mounting_system']['fixed']['azimuth']['value']??null;
 $months=$d['outputs']['monthly']['fixed']??[];$monthly=[];foreach($months as $m){if(!is_numeric($m['E_m']??null)||($m['E_m']??-1)<0)fail(502);$monthly[]=(float)$m['E_m'];}
 if(!is_numeric($annual)||$annual<=0||$annual>3000||!is_numeric($angle)||$angle<0||$angle>90||!is_numeric($aspect)||abs($aspect)>180||count($monthly)!==12)fail(502);
 $out=['annual'=>(float)$annual,'tilt'=>(float)$angle,'az'=>fmod((float)$aspect+180,360),'monthly'=>$monthly,'date'=>gmdate('Y-m-d'),'cached'=>false];
 $json=json_encode($out,JSON_THROW_ON_ERROR);$tmp=tempnam($dir,'solar-');if($tmp===false)fail(503);chmod($tmp,0600);if(file_put_contents($tmp,$json)===false||!rename($tmp,$file)){@unlink($tmp);fail(503);}echo $json;
}finally{flock($lock,LOCK_UN);fclose($lock);}
