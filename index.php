<?php

declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/actions.php';

handle_action();

$page = $_GET['page'] ?? 'home';
if ($page === 'rewards') {
    redirect(url('home'));
}

$allowedPages = [
    'home',
    'drama',
    'watch',
    'login',
    'register',
    'profile',
    // Recompensas/moedas ocultas temporariamente. Reative esta rota quando voltar o sistema de coins.
    // 'rewards',
    'premium',
    'admin',
];

if (!in_array($page, $allowedPages, true)) {
    http_response_code(404);
    $page = 'home';
    flash('Página não encontrada. Voltamos para o catálogo.', 'warning');
}

if ($page === 'admin') {
    require_admin();
}

if (in_array($page, ['profile'], true)) {
    require_login();
}

if ($page === 'watch') {
    require __DIR__ . '/app/views/watch.php';
    exit;
}

$view = __DIR__ . '/app/views/' . $page . '.php';
require __DIR__ . '/app/views/layout.php';
