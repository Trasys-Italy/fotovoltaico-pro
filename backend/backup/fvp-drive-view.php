<?php
declare(strict_types=1);

if (!isset($view, $backendRole) || $view !== 'dashboard' || ($_SESSION['auth'] ?? false) !== true
    || !roleAllows($backendRole, 'backup.manage')) {
    http_response_code(404);
    exit;
}
require_once __DIR__.'/backup-core.php';
try {
    $backupSettings = bkpSettings($dir);
} catch (Throwable $exception) {
    error_log('FVP Backup settings: '.get_class($exception));
    echo '<section class="panel"><p>Impostazioni del backup non disponibili.</p></section>';
    return;
}
$hasClient = ($backupSettings['client_id'] ?? '') !== '' && ($backupSettings['oauth_secret'] ?? '') !== '';
$driveLinked = ($backupSettings['refresh_token'] ?? '') !== '';
$authorization = $_SESSION['backup_auth_url'] ?? [];
$notice = $_SESSION['backup_notice'] ?? null;
unset($_SESSION['backup_notice']);
?>
<?php if (is_string($notice)): ?><p role="status"><?=e($notice)?></p><?php endif; ?>
<section class="panel profile-forms">
<h2>Google Drive</h2>
<p><?= $driveLinked ? 'Collegato' : ($hasClient ? 'Impostazioni salvate. Autorizzazione Google da completare.' : 'Da configurare') ?></p>
<p>URI di reindirizzamento OAuth <code><?=e(bkpRedirectUri(webCoreHost(WEB_CORE_ENVIRONMENT)))?></code></p>
<?php formStart(); ?>
<label>Client ID<input name="client_id" required maxlength="200" value="<?=e((string)($backupSettings['client_id'] ?? ''))?>"></label>
<?php
field('oauth_secret','Client secret','password');
field('current_password','Password attuale','password','current-password');
field('otp','Codice Authenticator attuale','text','one-time-code');
action('backup_drive_save','Salva impostazioni Google');
if ($hasClient):
 if (($authorization['until'] ?? 0) >= time() && is_string($authorization['url'] ?? null)): ?>
<p><a href="<?=e($authorization['url'])?>" rel="noreferrer">Apri Google e autorizza</a></p>
<?php endif;
 formStart();
 field('current_password','Password attuale','password','current-password');
 field('otp','Codice Authenticator attuale','text','one-time-code');
 action('backup_drive_connect',$driveLinked ? 'Ricollega Google Drive' : 'Collega Google Drive');
endif; ?>
</section>
