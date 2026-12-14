<?php if (!defined('FVP_WORKSPACE') || !isset($titled, $area, $account, $body) || FVP_WORKSPACE !== $area || !is_string($body)) { http_response_code(404); exit; } ?>
<!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titled[$area]) ?> · Fotovoltaico Pro</title>
<link rel="stylesheet" href="/backend/operational-workspaces.css">
</head>
<body>
<header>
<nav aria-label="Aree operative">
<a href="/backend/">Pannello operativo</a>
<?php if (fvpWorkspaceAllowed($account, 'tcrm')): ?><a href="/tcrm/"<?= $area === 'tcrm' ? ' aria-current="page"' : '' ?>>Trasys CRM</a><?php endif; ?>
<?php if (fvpWorkspaceAllowed($account, 'smm')): ?><a href="/smm/"<?= $area === 'smm' ? ' aria-current="page"' : '' ?>>Social Media Management</a><?php endif; ?>
</nav>
<form method="post" action="/backend/">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
<button name="action" value="logout">Esci</button>
</form>
</header>
<main>
<h1><?= e($titled[$area]) ?></h1>
<?= $body ?>
</main>
</body>
</html>
