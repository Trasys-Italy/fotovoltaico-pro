<?php
declare(strict_types=1);

require_once __DIR__.'/backup-core.php';

/** Adattatore del pannello legacy alle impostazioni OAuth del TPS Core. */
function fvpBackupDriveAction(PDO $pdo, string $dir, array $admin, string $action): never
{
    limitAttempt($dir);
    $password = $_POST['current_password'] ?? null;
    $otp = $_POST['otp'] ?? null;
    $step = is_string($password) && strlen($password) <= 256 && is_string($otp)
        && password_verify($password, $admin['password_hash'])
        ? otpStep(unseal($admin['totp_cipher'], keyRead($dir)), $otp, (int)$admin['last_step'])
        : null;
    $success = false;
    $notice = 'Autenticazione amministratore non riuscita.';
    if ($step !== null) {
        $statement = $pdo->prepare('UPDATE twc_admin SET last_step=? WHERE id=1 AND last_step<? AND BINARY password_hash=BINARY ? AND BINARY totp_cipher=BINARY ?');
        $statement->execute([$step, $step, $admin['password_hash'], $admin['totp_cipher']]);
        if ($statement->rowCount() === 1) {
            try {
                $settings = bkpSettings($dir);
                if ($action === 'backup_drive_save') {
                    $client = $_POST['client_id'] ?? '';
                    $secret = $_POST['oauth_secret'] ?? '';
                    if (!is_string($client) || !is_string($secret)
                        || !preg_match('/^[0-9]{6,30}-[a-z0-9]{10,64}\.apps\.googleusercontent\.com$/D', $client)
                        || !preg_match('/^[\x21-\x7e]{10,200}$/D', $secret)) {
                        throw new InvalidArgumentException('Dati OAuth non validi.');
                    }
                    if (($settings['client_id'] ?? '') !== $client) {
                        unset($settings['refresh_token'], $settings['folder_id']);
                    }
                    unset($settings['client_from']);
                    $settings['client_id'] = $client;
                    $settings['oauth_secret'] = $secret;
                    bkpSettingsSave($dir, $settings);
                    unset($_SESSION['backup_auth_url']);
                    $notice = 'Impostazioni Google salvate.';
                } else {
                    if (($settings['client_id'] ?? '') === '' || ($settings['oauth_secret'] ?? '') === '') {
                        throw new InvalidArgumentException('Salva prima le impostazioni Google.');
                    }
                    $_SESSION['backup_auth_url'] = [
                        'url' => bkpOauthStart($dir, $settings['client_id'], webCoreHost(WEB_CORE_ENVIRONMENT)),
                        'until' => time() + 600,
                    ];
                    $notice = 'Apri Google e autorizza il collegamento.';
                }
                $success = true;
            } catch (InvalidArgumentException $exception) {
                $notice = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('FVP Backup OAuth: '.get_class($exception));
                $notice = 'Impossibile aggiornare il collegamento Google Drive.';
            }
        }
    }
    auditEvent($pdo, $action, $success ? 'success' : 'failure');
    $_SESSION['backup_notice'] = $notice;
    header('Location: ./?section=backup', true, 303);
    exit;
}
