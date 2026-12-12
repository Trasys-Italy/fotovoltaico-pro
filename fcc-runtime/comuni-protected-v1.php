<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/fcc-access-core.php';fccRequireSession();
header('Content-Type: application/json; charset=utf-8');readfile(__DIR__.'/comuni-fsg-v1.json');
