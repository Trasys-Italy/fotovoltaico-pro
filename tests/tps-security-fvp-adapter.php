<?php
declare(strict_types=1);
require __DIR__.'/../backend/plugins/tps-security/src/TpsSecurity.php';
require __DIR__.'/../backend/rbac-core.php';
if(TpsSecurity::VERSION!=='1.0.1'||backendActionPermission('tps_security_activate')!=='security.manage'||roleAllows('operational_admin','security.manage'))throw new RuntimeException('adapter version/permission');
$h='<input type="checkbox" name="service_login" value="1"><input type="checkbox" name="service_smtp" value="1">';
$out=preg_replace('/(<input type="checkbox" name="service_(?!smtp")[a-z_]+"[^>]*)(>)/','$1 disabled$2',$h);
if(!str_contains($out,'name="service_login" value="1" disabled')||str_contains($out,'name="service_smtp" value="1" disabled'))throw new RuntimeException('service controls');
echo "FVP adapter checks passed\n";
