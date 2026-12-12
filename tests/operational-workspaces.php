<?php
declare(strict_types=1);
require __DIR__ . '/../backend/rbac-core.php';
require __DIR__ . '/../backend/operational-workspaces.php';
require __DIR__ . '/../tps/plugins/tps-tcrm/src/workspace.php';

function workspaceCheck(bool $valid, string $test): void
{
    if (!$valid) throw new RuntimeException($test);
}

foreach (['tcrm' => '/tcrm/', 'smm' => '/smm/'] as $name => $path) {
    workspaceCheck(fvpWorkspacePath($name) === $path, 'Workspace route');
}
foreach ([null, ['smm'], '//example.invalid', '/backend/', 'tcrm/../smm'] as $destination) {
    workspaceCheck(fvpWorkspacePath($destination) === null, 'Unexpected login destination');
}
foreach ([
    'operational_admin' => [true,true], 'crm_backoffice' => [true,false],
    'salesperson' => [true,false], 'social_media_manager' => [false,true],
    'technical_admin' => [false,false], 'marketing' => [false,false], 'editor' => [false,false],
] as $role => [$crm,$smm]) {
    workspaceCheck(fvpWorkspaceAllowed(['role_id'=>$role], 'tcrm') === $crm, 'CRM role ' . $role);
    workspaceCheck(fvpWorkspaceAllowed(['role_id'=>$role], 'smm') === $smm, 'SMM role ' . $role);
}
workspaceCheck(tpsTcrmFilters(['stato'=>'qualificato','assegnazione'=>'libero'], true)
    === ['stato'=>'qualificato','ingresso'=>'','assegnazione'=>'libero'], 'Backoffice filters');
workspaceCheck(tpsTcrmFilters(['stato'=>['nuovo'],'ingresso'=>'campagna','assegnazione'=>'assegnato'], false)
    === ['stato'=>'','ingresso'=>'campagna','assegnazione'=>''], 'Sales filters');
if (!getenv('LEAD_TEST_DSN')) {
    echo "Workspace routes and role boundaries OK.\n";
    exit;
}
require __DIR__ . '/../backend/lead-capture/core.php';

function operationalFind(PDO $db, int $id): ?array
{
    if ($id === 15) return ['id'=>15, 'role_id'=>'crm_agent'];
    return in_array($id, [11,12], true) ? ['id'=>$id, 'role_id'=>'salesperson'] : null;
}
function staffEnabled(array $account): bool { return true; }

$db = new PDO(getenv('LEAD_TEST_DSN'), 'lead_test', 'lead_test', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
workspaceCheck($db->query('SELECT DATABASE()')->fetchColumn() === 'lead_test', 'Isolated database');
leadSchema($db);
tpsTcrmSchema($db);
$id = leadUuid();
$db->prepare("INSERT INTO fvp_leads (id,created_at,source_page,payload,fingerprint,request_key)
    VALUES (?,UTC_TIMESTAMP(),'direct','',?,?)")->execute([$id, bin2hex(random_bytes(32)), bin2hex(random_bytes(32))]);

$backoffice = ['id'=>10,'role_id'=>'crm_backoffice'];
$sales = ['id'=>11,'role_id'=>'salesperson'];
tpsTcrmUpdate($db, $backoffice, ['lead'=>$id,'state'=>'qualificato','assigned'=>'11']);
try {
    tpsTcrmUpdate($db, ['id'=>12,'role_id'=>'salesperson'], ['lead'=>$id,'state'=>'contattato']);
    throw new RuntimeException('An unrelated salesperson updated the lead');
} catch (DomainException) {}
tpsTcrmUpdate($db, $sales, ['lead'=>$id,'state'=>'appuntamento','appointment'=>'2026-12-10T10:30','assigned'=>'12']);
workspaceCheck((int)$db->query('SELECT account_id FROM twc_p_tps_tcrm_assignment')->fetchColumn() === 11, 'Unauthorized reassign');
$history = $db->query('SELECT state, appointment_at FROM twc_p_tps_tcrm_history ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
workspaceCheck(count($history) === 2 && $history[1]['state'] === 'appuntamento'
    && $history[1]['appointment_at'] === '2026-12-10 09:30:00', 'Appointment audit');
tpsTcrmUpdate($db, $backoffice, ['lead'=>$id,'state'=>'contattato','assigned'=>'12']);
try {
    tpsTcrmUpdate($db, $sales, ['lead'=>$id,'state'=>'chiuso_vinto']);
    throw new RuntimeException('Former assignee updated the lead');
} catch (DomainException) {}
echo "CRM assignment, reassignment, history and access checks OK.\n";

require __DIR__ . '/../tps/plugins/tps-tcrm/src/lead-import.php';
$key = random_bytes(32);
$csv = fopen('php://temp', 'w+b');
fputcsv($csv, TPS_TCRM_NATIVE_COLUMNS, ',', '"', '');
$fixture = ['fb-autoconsumo-ads', bin2hex(random_bytes(6)), '2026-12-01T10:00:00+01:00',
    'meta-informativa-1', 'yes', 'Azienda sintetica', 'Bergamo', 'BG', 'Referente test', 'demo@example.invalid', '0000000000'];
fputcsv($csv, $fixture, ',', '"', '');
rewind($csv);
workspaceCheck(tpsTcrmNativeImport($db, $key, $csv) === [1,0], 'Import campaign lead');
rewind($csv);
workspaceCheck(tpsTcrmNativeImport($db, $key, $csv) === [0,1], 'Import is idempotent');
$q = $db->query("SELECT * FROM fvp_leads WHERE source_page='native_form' ORDER BY created_at DESC LIMIT 1");
$row = $q->fetch(PDO::FETCH_ASSOC);
$q->closeCursor();
$payload = leadDecode($row['payload'], $key);
workspaceCheck($row['smtp_state'] === 'pending' && $row['created_at'] === '2026-12-01 09:00:00'
    && $payload['privacy']['notice_version'] === 'meta-informativa-1'
    && $payload['campaign']['code'] === 'fb-autoconsumo-ads', 'Native acquisition metadata');
ftruncate($csv, 0);
rewind($csv);
fputcsv($csv, TPS_TCRM_NATIVE_COLUMNS, ',', '"', '');
$fixture[1] = 'new-fixture';
fputcsv($csv, $fixture, ',', '"', '');
$fixture[4] = 'no';
fputcsv($csv, $fixture, ',', '"', '');
rewind($csv);
try {
    tpsTcrmNativeImport($db, $key, $csv);
    throw new RuntimeException('Imported a file with undocumented privacy evidence.');
} catch (InvalidArgumentException $expected) {
    workspaceCheck(str_contains($expected->getMessage(), 'Riga 3'), 'CSV error line');
}
workspaceCheck((int)$db->query("SELECT COUNT(*) FROM fvp_leads WHERE source_page='native_form'")->fetchColumn() === 1,
    'Reject entire file on invalid row');
fclose($csv);
echo "Native funnel campaign attribution, import validation and deduplication OK.\n";


$manual = [
    'origin'=>'agent', 'agent'=>'15', 'request_id'=>bin2hex(random_bytes(16)),
    'privacy_notice'=>'fvp-ref-1', 'privacy'=>'yes',
    'company'=>'Azienda agente', 'municipality'=>'Seriate', 'province'=>'BG',
    'full_name'=>'Referente Uno', 'email'=>'uno@example.invalid', 'phone'=>'0000000000',
    'referents'=>[['full_name'=>'Referente Due','email'=>'due@example.invalid','phone'=>'0000000001']],
];
workspaceCheck(tpsTcrmManualLead($db, $key, $backoffice, $manual), 'Manual agent lead');
workspaceCheck(!tpsTcrmManualLead($db, $key, $backoffice, $manual), 'Manual replay');
$row = $db->query("SELECT payload,commercial_state FROM fvp_leads WHERE source_page='manual_agent'")->fetch(PDO::FETCH_ASSOC);
$record = leadDecode($row['payload'], $key);
workspaceCheck($row['commercial_state'] === 'nuovo' && $record['acquisition']['agent_id'] === 15
    && $record['acquisition']['operator_id'] === $backoffice['id']
    && count($record['referents']) === 1 && $record['privacy']['acknowledged_at'] === null, 'Manual data and Core ids');
try {
    tpsTcrmManualLead($db, $key, $sales, $manual);
    throw new RuntimeException('Unexpected manual entry by the salesperson');
} catch (DomainException) {}
try {
    tpsTcrmManualLead($db, $key, $backoffice, array_replace($manual, ['agent'=>'11']));
    throw new RuntimeException('Accepted a non-agent as referral agent');
} catch (InvalidArgumentException) {}
echo "Manual acquisition, contact validation, role and Core agent reference OK.\n";

require __DIR__ . '/../backend/plugin-runtime.php';
$fixtureRoot = sys_get_temp_dir() . '/fvp-plugins-' . bin2hex(random_bytes(6));
mkdir($fixtureRoot, 0700);
mkdir($fixtureRoot . '/private', 0700);
mkdir($fixtureRoot . '/plugins', 0700);
$sourceRoot = __DIR__ . '/../tps/plugins';
foreach (['tps-tcrm', 'tps-smm'] as $name) {
    $from = $sourceRoot . '/' . $name;
    $to = $fixtureRoot . '/plugins/' . $name;
    mkdir($to, 0700);
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = substr($file->getPathname(), strlen($from) + 1);
        $parent = dirname($to . '/' . $path);
        if (!is_dir($parent)) mkdir($parent, 0700, true);
        copy($file->getPathname(), $to . '/' . $path);
        $files[$path] = hash_file('sha256', $to . '/' . $path);
    }
    file_put_contents($to . '/.twc-files.json', json_encode(['files'=>$files], JSON_THROW_ON_ERROR));
}
$db->exec('CREATE TABLE fvp_crm_assignment LIKE twc_p_tps_tcrm_assignment');
$db->exec('CREATE TABLE fvp_crm_history LIKE twc_p_tps_tcrm_history');
$db->exec("INSERT INTO fvp_crm_assignment VALUES ('81c6da33-fd77-4f90-bd7a-8d28a7996731',12)");
$db->exec("INSERT INTO fvp_crm_history (id,lead_id,actor_id,state,created_at)
    VALUES (999,'81c6da33-fd77-4f90-bd7a-8d28a7996731',10,'qualificato',UTC_TIMESTAMP())");
$runtime = new TwcRuntime($fixtureRoot . '/private', $fixtureRoot . '/plugins', $db, '0.1.4', []);
workspaceCheck($runtime->discover()['tps-tcrm']['status'] === 'disabled', 'Technical plugin discovery');
$runtime->activate('tps-tcrm');
$runtime->activate('tps-smm');
workspaceCheck($runtime->boot() === [] && isset($runtime->services['tps-tcrm.workspace'], $runtime->services['tps-smm.workspace']), 'Runtime services');
workspaceCheck((int)$db->query('SELECT COUNT(*) FROM twc_p_tps_tcrm_history WHERE id=999')->fetchColumn() === 1, 'Legacy history copied');
tpsTcrmMigrate($db);
workspaceCheck((int)$db->query('SELECT COUNT(*) FROM twc_p_tps_tcrm_history WHERE id=999')->fetchColumn() === 1, 'Migration replay');
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixtureRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
    if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname());
}
rmdir($fixtureRoot);
echo "Plugin discovery, activation, registration and legacy migration OK.\n";
