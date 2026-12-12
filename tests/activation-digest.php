<?php
declare(strict_types=1);

$source = file_get_contents(__DIR__ . '/../backend/index.php');
$start = strpos($source, 'function validPrivate(');
$end = strpos($source, 'function ', strpos($source, 'function activationDigest(') + 1);
if ($start === false || $end === false) throw new RuntimeException('Activation helpers missing');
eval(substr($source, $start, $end - $start));

$directory = sys_get_temp_dir() . '/fvp-activation-' . bin2hex(random_bytes(6));
mkdir($directory, 0700);
$file = $directory . '/activation.token';
$token = str_repeat('a', 64);
$digest = hash('sha256', $token);
try {
    foreach ([$token, "sha256:$digest"] as $record) {
        file_put_contents($file, $record);
        chmod($file, 0600);
        if (!tokenValid($directory, $token) || activationDigest($directory) !== $digest ||
            tokenValid($directory, $digest)) {
            throw new RuntimeException('Activation format or token verification failed');
        }
    }
    touch($file, time() - 86401);
    clearstatcache(true, $file);
    if (activationDigest($directory) !== null || tokenValid($directory, $token)) {
        throw new RuntimeException('Expired activation token accepted');
    }
} finally {
    unlink($file);
    rmdir($directory);
}
