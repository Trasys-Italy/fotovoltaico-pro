<?php
declare(strict_types=1);
require __DIR__ . '/../backend/rbac-core.php';
require __DIR__ . '/../backend/operational-workspaces.php';

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

// Plugin rows are local to the service. Only its rendered HTML reaches the layout.
$area = $argv[1];
define('FVP_WORKSPACE', $area);
$titled = ['tcrm' => 'Trasys CRM', 'smm' => 'Social Media Management'];
$account = ['role_id' => 'operational_admin'];
$_SESSION = ['csrf' => 'fixture'];
$body = '<section>' . $area . '</section>';
ob_start();
require __DIR__ . '/../backend/operational-workspace-view.php';
$html = ob_get_clean();
if (!str_contains($html, $body) || !str_contains($html, '<h1>' . $titled[$area] . '</h1>')
    || !str_contains($html, 'href="/' . $area . '/" aria-current="page"')) {
    throw new RuntimeException('Workspace rendering failed');
}
echo "Rendered $area\n";
