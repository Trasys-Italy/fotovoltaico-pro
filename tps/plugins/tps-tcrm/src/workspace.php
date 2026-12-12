<?php
declare(strict_types=1);
require_once __DIR__ . '/manual-lead.php';

function tpsTcrmCanAssign(array $account): bool
{
    return roleAllows($account['role_id'], 'crm.manage') || roleAllows($account['role_id'], 'crm.qualify');
}

const TPS_TCRM_STATES = [
    'nuovo' => 'Nuovo', 'qualificato' => 'Qualificato', 'contattato' => 'Contattato',
    'appuntamento' => 'Appuntamento', 'chiuso_vinto' => 'Chiuso con esito positivo',
    'chiuso_perso' => 'Chiuso senza esito',
];

function tpsTcrmSchema(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS twc_p_tps_tcrm_assignment (
        lead_id CHAR(36) CHARACTER SET ascii NOT NULL PRIMARY KEY, account_id BIGINT UNSIGNED NOT NULL,
        INDEX (account_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS twc_p_tps_tcrm_history (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, lead_id CHAR(36) CHARACTER SET ascii NOT NULL,
        actor_id BIGINT UNSIGNED NOT NULL, state VARCHAR(24) NOT NULL,
        assigned_account BIGINT UNSIGNED NULL, appointment_at DATETIME NULL,
        created_at DATETIME NOT NULL, INDEX (lead_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function tpsTcrmMigrate(PDO $db): void
{
    tpsTcrmSchema($db);
    $exists = $db->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $db->beginTransaction();
    try {
        $exists->execute(['fvp_crm_assignment']);
        if ($exists->fetchColumn()) {
            $db->exec('INSERT INTO twc_p_tps_tcrm_assignment (lead_id,account_id)
                SELECT lead_id,account_id FROM fvp_crm_assignment ON DUPLICATE KEY UPDATE account_id=twc_p_tps_tcrm_assignment.account_id');
        }
        $exists->execute(['fvp_crm_history']);
        if ($exists->fetchColumn()) {
            $db->exec('INSERT INTO twc_p_tps_tcrm_history (id,lead_id,actor_id,state,assigned_account,appointment_at,created_at)
                SELECT id,lead_id,actor_id,state,assigned_account,appointment_at,created_at FROM fvp_crm_history
                ON DUPLICATE KEY UPDATE id=twc_p_tps_tcrm_history.id');
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function tpsTcrmUpdate(PDO $db, array $account, array $input): void
{
    $id = $input['lead'] ?? '';
    $state = $input['state'] ?? '';
    $canAssign = tpsTcrmCanAssign($account);
    $sales = roleAllows($account['role_id'], 'crm.leads');
    if ((!$canAssign && !$sales) || !is_string($id) || !preg_match('/^[a-f0-9-]{36}$/D', $id)
        || !is_string($state) || !isset(TPS_TCRM_STATES[$state])) {
        throw new InvalidArgumentException('Dati della richiesta non validi.');
    }
    $appointment = null;
    if ($state === 'appuntamento') {
        $raw = $input['appointment'] ?? '';
        $date = is_string($raw) ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw, new DateTimeZone('Europe/Rome')) : false;
        if (!$date || $date->format('Y-m-d\TH:i') !== $raw) {
            throw new InvalidArgumentException('Indica data e ora dell’appuntamento in sede.');
        }
        $appointment = $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT commercial_state FROM fvp_leads WHERE id=? AND is_test=0 FOR UPDATE');
        $q->execute([$id]);
        if ($q->fetchColumn() === false) throw new DomainException('Lead non accessibile.');
        $q = $db->prepare('SELECT account_id FROM twc_p_tps_tcrm_assignment WHERE lead_id=?');
        $q->execute([$id]);
        $assigned = (int) $q->fetchColumn();
        if (!$canAssign && $assigned !== (int) $account['id']) throw new DomainException('Lead non accessibile.');
        if ($canAssign) {
            $target = filter_var($input['assigned'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($target === false) throw new InvalidArgumentException('Seleziona un commerciale valido.');
            if ($target > 0) {
                $user = operationalFind($db, $target);
                if (!$user || !staffEnabled($user) || $user['role_id'] !== 'salesperson') {
                    throw new InvalidArgumentException('Il commerciale selezionato non è attivo.');
                }
                $db->prepare('INSERT INTO twc_p_tps_tcrm_assignment VALUES (?,?) ON DUPLICATE KEY UPDATE account_id=?')
                    ->execute([$id, $target, $target]);
            } else {
                $db->prepare('DELETE FROM twc_p_tps_tcrm_assignment WHERE lead_id=?')->execute([$id]);
            }
            $assigned = $target;
        }
        $db->prepare('UPDATE fvp_leads SET commercial_state=? WHERE id=?')->execute([$state, $id]);
        $db->prepare('INSERT INTO twc_p_tps_tcrm_history (lead_id,actor_id,state,assigned_account,appointment_at,created_at)
            VALUES (?,?,?,?,?,UTC_TIMESTAMP())')->execute([$id, $account['id'], $state, $assigned ?: null, $appointment]);
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function tpsTcrmFilters(array $input, bool $canAssign): array
{
    $state = $input['stato'] ?? '';
    $assigned = $input['assegnazione'] ?? '';
    $entry = $input['ingresso'] ?? '';
    return [
        'stato' => is_string($state) && isset(TPS_TCRM_STATES[$state]) ? $state : '',
        'ingresso' => in_array($entry, ['sito', 'campagna', 'manuale'], true) ? $entry : '',
        'assegnazione' => $canAssign && in_array($assigned, ['libero', 'assegnato'], true) ? $assigned : '',
    ];
}

function fvpTcrmPage(PDO $pdo, string $key, array $account): void
{
    $rows = [];
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $page = filter_var($_GET['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
    $canAssign = tpsTcrmCanAssign($account);
    $canManageNotifications = roleAllows($account['role_id'], 'crm.manage');
    $filters = tpsTcrmFilters($_GET, $canAssign);
    $pageUrl = static fn(int $number): string => '?' . http_build_query([...array_filter($filters), 'pagina' => $number]);
    if ($method === 'POST') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
            http_response_code(403);
            exit('Operazione non autorizzata.');
        }
        try {
            if (($_POST['action'] ?? '') === 'save_notifications') {
                if (!$canManageNotifications) throw new DomainException();
                leadSaveNotificationRecipient($pdo, $_POST['notification_email'] ?? null);
                $_SESSION['crm_notice'] = 'Destinatario delle notifiche salvato.';
            } elseif (($_POST['action'] ?? '') === 'test_notification') {
                if (!$canManageNotifications) throw new DomainException();
                try {
                    $smtp = leadSmtp(webCorePrivateDir(WEB_CORE_ENVIRONMENT), $key);
                    smtpSendText($smtp, leadNotificationRecipient($pdo), '[TEST] Trasys CRM - Notifiche lead',
                        'Messaggio di prova richiesto dalle opzioni di Trasys CRM.');
                    $_SESSION['crm_notice'] = 'Email di prova accettata dal server SMTP. Verifica la ricezione nella casella.';
                } catch (Throwable $error) {
                    $_SESSION['crm_notice'] = smtpSafeError($error);
                }
            } elseif (($_POST['action'] ?? '') === 'import_native') {
                if (!$canAssign) throw new DomainException();
                $file = $_FILES['leads'] ?? [];
                if (($file['error'] ?? null) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 500000
                    || !is_uploaded_file($file['tmp_name'])) {
                    throw new InvalidArgumentException('Seleziona un CSV valido, fino a 500 kB.');
                }
                require_once __DIR__ . '/lead-import.php';
                $csv = fopen($file['tmp_name'], 'rb');
                if ($csv === false) throw new InvalidArgumentException('Il file non è leggibile.');
                try {
                    [$added, $duplicates] = tpsTcrmNativeImport($pdo, $key, $csv);
                } finally {
                    fclose($csv);
                }
                $_SESSION['crm_notice'] = "$added richieste importate, $duplicates già presenti.";
            } elseif (($_POST['action'] ?? '') === 'create_manual') {
                $added = tpsTcrmManualLead($pdo, $key, $account, $_POST);
                $_SESSION['crm_notice'] = $added ? 'Lead inserito.' : 'Lead già inserito.';
            } else {
                tpsTcrmUpdate($pdo, $account, $_POST);
                $_SESSION['crm_notice'] = 'Richiesta aggiornata.';
            }
        } catch (LeadInputError $error) {
            $_SESSION['crm_notice'] = implode(' ', array_unique($error->fields));
        } catch (InvalidArgumentException $error) {
            $_SESSION['crm_notice'] = $error->getMessage();
        } catch (DomainException $error) {
            http_response_code(403);
            exit('Richiesta non accessibile.');
        }
        header('Location: /tcrm/' . $pageUrl($page), true, 303);
        exit;
    }
    if ($canManageNotifications) {
        $notificationEmail = leadNotificationRecipient($pdo);
        $notificationStates = $pdo->query("SELECT smtp_state, COUNT(*) FROM fvp_leads
            WHERE is_test=0 AND smtp_state IN ('pending','failed','sent') GROUP BY smtp_state")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    $notice = $_SESSION['crm_notice'] ?? null;
    unset($_SESSION['crm_notice']);
    $staff = [];
    $agents = [];
    if ($canAssign) {
        $ids = $pdo->query("SELECT id FROM twc_pending_accounts WHERE role_id IN ('salesperson','crm_agent')")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $person = operationalFind($pdo, (int) $id);
            if (!$person || !staffEnabled($person)) continue;
            if ($person['role_id'] === 'crm_agent') $agents[(int) $id] = $person['username'];
            else $staff[(int) $id] = $person['username'];
        }
    }
    $offset = ($page - 1) * 25;
    $conditions = ['l.is_test=0'];
    $params = [];
    if (!$canAssign) {
        $conditions[] = 'a.account_id=?';
        $params[] = (int) $account['id'];
    }
    if ($filters['stato'] !== '') {
        $conditions[] = 'l.commercial_state=?';
        $params[] = $filters['stato'];
    }
    if ($filters['ingresso'] !== '') {
        $conditions[] = match ($filters['ingresso']) {
            'campagna' => "l.source_page='native_form'",
            'manuale' => "LEFT(l.source_page,7)='manual_'",
            'sito' => "l.source_page<>'native_form' AND LEFT(l.source_page,7)<>'manual_'",
        };
    }
    if ($filters['assegnazione'] !== '') {
        $conditions[] = $filters['assegnazione'] === 'libero' ? 'a.account_id IS NULL' : 'a.account_id IS NOT NULL';
    }
    $query = $pdo->prepare("SELECT l.id, l.payload, l.commercial_state, a.account_id FROM fvp_leads l
        LEFT JOIN twc_p_tps_tcrm_assignment a ON a.lead_id=l.id
        WHERE " . implode(' AND ', $conditions) . " ORDER BY l.created_at DESC, l.id DESC LIMIT 26 OFFSET $offset");
    $query->execute($params);
    $history = $pdo->prepare('SELECT state, assigned_account, appointment_at, created_at
        FROM twc_p_tps_tcrm_history WHERE lead_id=? ORDER BY id DESC LIMIT 10');
    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
        $history->execute([$row['id']]);
        $rows[] = [leadDecode($row['payload'], $key), $row, $history->fetchAll(PDO::FETCH_ASSOC)];
    }
    $more = count($rows) > 25;
    $rows = array_slice($rows, 0, 25);
    require __DIR__ . '/view.php';
}
