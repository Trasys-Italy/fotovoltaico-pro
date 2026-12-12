<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../site-config.php';

if ($argc > 2 || ($argc === 2 && $argv[1] !== '--compare-data')) {
    fwrite(STDERR, "Uso: php fvp-schema-preflight.php [--compare-data]\n");
    exit(64);
}
$compareData = $argc === 2;

try {
    if (!webCoreSiteDefinition()['environments']['staging']['enabled']) {
        throw new RuntimeException('Staging non disponibile');
    }
    $dir = webCorePrivateDir('staging');
    $pdo = webCorePdo(webCoreDatabaseConfig(require $dir.'/config.php', 'staging'));
    $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    $tables = $pdo->query("SELECT TABLE_NAME, TABLE_TYPE, ENGINE FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

    $describe = static function (string $name) use ($pdo, $tables): array {
        if (!isset($tables[$name])) {
            return ['state' => 'missing'];
        }
        if ($tables[$name]['TABLE_TYPE'] !== 'BASE TABLE' || strcasecmp($tables[$name]['ENGINE'] ?? '', 'InnoDB') !== 0) {
            return ['state' => 'unsupported'];
        }
        $definition = $pdo->query("SHOW CREATE TABLE `$name`")->fetch(PDO::FETCH_NUM)[1];
        $definition = preg_replace('/ AUTO_INCREMENT=\d+\b/', '', $definition);
        $definition = preg_replace('/`(?:fvp|twc)_([a-z0-9_]+)`/', '`core_$1`', $definition);
        return [
            'state' => 'present',
            'rows' => (int) $pdo->query("SELECT COUNT(*) FROM `$name`")->fetchColumn(),
            'definition' => hash('sha256', $definition),
        ];
    };

    $digest = static function (string $name) use ($pdo): ?string {
        $key = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = 'PRIMARY'
            ORDER BY SEQ_IN_INDEX");
        $key->execute([$name]);
        $columns = $key->fetchAll(PDO::FETCH_COLUMN);
        $key->closeCursor();
        if ($columns === []) {
            return null;
        }
        $order = implode(', ', array_map(
            static fn (string $column): string => '`'.str_replace('`', '``', $column).'`',
            $columns
        ));
        $hash = hash_init('sha256');
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $rows = $pdo->query("SELECT * FROM `$name` ORDER BY $order");
            try {
                while (($row = $rows->fetch(PDO::FETCH_NUM)) !== false) {
                    hash_update($hash, serialize($row));
                }
            } finally {
                $rows->closeCursor();
            }
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }
        return hash_final($hash);
    };

    $pairs = [];
    foreach (array_keys($tables) as $name) {
        if (!preg_match('/\Afvp_([a-z0-9_]+)\z/', $name, $match)) {
            continue;
        }
        $target = 'twc_'.$match[1];
        $source = $describe($name);
        $destination = $describe($target);
        $sameDefinition = isset($source['definition'], $destination['definition'])
            ? hash_equals($source['definition'], $destination['definition']) : null;
        $sameData = null;
        if ($compareData && $sameDefinition === true) {
            $sameData = $source['rows'] === $destination['rows'];
            if ($sameData) {
                $existing = $digest($name);
                $copied = $digest($target);
                $sameData = $existing === null || $copied === null ? null : hash_equals($existing, $copied);
            }
        }
        $pairs[] = [
            'source' => $name,
            'target' => $target,
            'source_state' => $source['state'],
            'target_state' => $destination['state'],
            'source_rows' => $source['rows'] ?? null,
            'target_rows' => $destination['rows'] ?? null,
            'same_definition' => $sameDefinition,
            'same_data' => $sameData,
        ];
    }
    $pdo->rollBack();
    echo json_encode(['environment' => 'staging', 'pairs' => $pairs], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    $verified = $pairs !== [] && (!$compareData || !in_array(null, array_column($pairs, 'same_data'), true)
        && !in_array(false, array_column($pairs, 'same_data'), true));
    exit($verified ? 0 : 2);
} catch (Throwable) {
    fwrite(STDERR, "Verifica schema staging non completata. Controllare configurazione privata e accesso MySQL.\n");
    exit(1);
}
