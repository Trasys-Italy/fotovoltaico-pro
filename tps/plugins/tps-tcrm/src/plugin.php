<?php
declare(strict_types=1);

if (!function_exists('fvpTcrmPage')) require_once __DIR__ . '/workspace.php';

return static function (TwcPluginApi $api): void {
    $api->migrate(1, static function (PDO $db): void {
        if (!defined('FVP_TPS_WORKSPACE_BRIDGE')) throw new RuntimeException('Installa prima l’adattatore delle aree TPS.');
        tpsTcrmMigrate($db);
    });
    $api->service('tps-tcrm.workspace', static function (string $key, array $account) use ($api): void {
        fvpTcrmPage($api->db(), $key, $account);
    });
};
