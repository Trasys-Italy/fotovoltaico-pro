<?php
// Local project configuration. No credentials in Git.
return [
 'project'=>'Fotovoltaico Pro','slug'=>'fotovoltaico-pro','owner'=>'Trasys S.r.l.',
 'domain'=>'fotovoltaicopro.it','version'=>'0.1.4','session_prefix'=>'FVP',
 'private_dir'=>'fotovoltaicopro-private',
 'release'=>['repository'=>'Trasys-it/fotovoltaico-pro','branch'=>'feature/fvp-tps-public-20261204','workflow'=>'tps-release.yml'],
 'environments'=>[
  'staging'=>['host'=>'staging.fotovoltaicopro.it','enabled'=>true,'db_name_pattern'=>'/^[a-z0-9]+_fv_stage$/D','sections_off'=>['commerce','logistics','products','stock']],
  // Production remains disabled until independent provisioning and acceptance.
  'production'=>['host'=>'fotovoltaicopro.it','enabled'=>false,'db_name_pattern'=>'/^[a-z0-9]+_fv_prod$/D','sections_off'=>['commerce','logistics','products','stock']],
 ],
];
