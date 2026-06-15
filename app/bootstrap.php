<?php

declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';

require __DIR__ . '/env.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/storage.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/payments.php';

date_default_timezone_set(env('APP_TIMEZONE', 'America/Sao_Paulo'));

$sessionName = env('SESSION_NAME', 'dramaflix_session');
if (session_status() === PHP_SESSION_NONE) {
    session_name($sessionName);
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

if (!isset($_SESSION['_csrf'])) {
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));
}
