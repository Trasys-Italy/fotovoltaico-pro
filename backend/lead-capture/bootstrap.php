<?php
declare(strict_types=1);

require_once __DIR__ . '/core.php';
require_once dirname(__DIR__) . '/site-config.php';
require_once dirname(__DIR__) . '/backup/backup-core.php';
require_once dirname(__DIR__) . '/smtp-core.php';
require_once dirname(__DIR__) . '/plugins/tps-security/src/TpsSecurity.php';

function leadServices(string $environment): array
{
    $dir = webCorePrivateDir($environment);
    bkpPrivate($dir . '/config.php');
    ob_start();
    try {
        $config = require $dir . '/config.php';
    } finally {
        ob_end_clean();
    }
    $db = webCorePdo(webCoreDatabaseConfig($config, $environment));
    return [$db, $dir, bkpKey($dir)];
}

function leadSmtp(string $dir, string $key): array
{
    if (!file_exists($dir . '/smtp.enc') && !is_link($dir . '/smtp.enc')) {
        throw new RuntimeException('smtp missing');
    }
    return smtpValidate(json_decode(bkpUnseal(bkpPrivate($dir . '/smtp.enc'), $key), true, 16, JSON_THROW_ON_ERROR));
}

function leadCrmConfig(string $dir): ?array
{
    if (!file_exists($dir . '/lead-crm.json') && !is_link($dir . '/lead-crm.json')) return null;
    $config = json_decode(bkpPrivate($dir . '/lead-crm.json'), true, 8, JSON_THROW_ON_ERROR);
    $url = $config['url'] ?? '';
    $token = $config['token'] ?? '';
    if (!is_string($url) || !preg_match('~^https://([a-z0-9.-]+)/api/v1/leads$~D', $url)
        || !is_string($token) || !preg_match('@^[A-Za-z0-9._~+/-]{16,512}$@D', $token)) {
        throw new RuntimeException('lead CRM settings');
    }
    return ['url' => $url, 'token' => $token];
}
