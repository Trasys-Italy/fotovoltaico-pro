<?php
declare(strict_types=1);

if (!function_exists('fvpSmmPage')) require_once __DIR__ . '/workspace.php';

return static function (TwcPluginApi $api): void {
    $api->service('tps-smm.workspace', static function (string $key, array $account) use ($api): void {
        fvpSmmPage($api->db(), $key, $account);
    });
};
