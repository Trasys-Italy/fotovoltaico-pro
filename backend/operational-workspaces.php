<?php
declare(strict_types=1);

const FVP_TPS_WORKSPACE_BRIDGE = 1;

function fvpWorkspacePath(mixed $area): ?string
{
    return match ($area) {
        'tcrm' => '/tcrm/',
        'smm' => '/smm/',
        default => null,
    };
}

function fvpWorkspaceAllowed(array $account, string $area): bool
{
    $role = $account['role_id'] ?? '';
    return match ($area) {
        'tcrm' => roleAllows($role, 'crm.manage') || roleAllows($role, 'crm.qualify') || roleAllows($role, 'crm.leads'),
        'smm' => $role === 'operational_admin' || roleAllows($role, 'smm.view'),
        default => false,
    };
}

function fvpWorkspace(PDO $pdo, string $dir, string $area, array $account): never
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method !== 'GET' && !($method === 'POST' && $area === 'tcrm')) {
        header('Allow: ' . ($area === 'tcrm' ? 'GET, POST' : 'GET'));
        http_response_code(405);
        exit;
    }
    $id = 'tps-' . $area;
    $runtime = fvpOperationalRuntime($pdo, $dir);
    $service = $runtime?->plugins[$id]['api']?->services[$id . '.workspace'] ?? null;
    if ($service === null) {
        http_response_code(503);
        exit('Plugin non attivo. Verifica lo stato nella Dashboard Tecnica.');
    }
    require_once __DIR__ . '/lead-capture/delivery.php';
    $key = keyRead($dir);
    leadSchema($pdo);

    $titled = ['tcrm' => 'Trasys CRM', 'smm' => 'Social Media Management'];
    ob_start();
    try {
        $runtime->run($id, $service, $key, $account);
        $body = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    require __DIR__ . '/operational-workspace-view.php';
    exit;
}
