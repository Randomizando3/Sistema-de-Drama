<?php

declare(strict_types=1);

function current_user(): ?array
{
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        return null;
    }

    return db_find_user((string) $userId);
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(?array $user = null): bool
{
    $user ??= current_user();

    return ($user['role'] ?? '') === 'admin';
}

function require_login(): void
{
    if (!is_logged_in()) {
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => 'Entre com sua conta para continuar.'], 401);
        }

        $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? url('home');
        flash('Entre com sua conta para continuar.', 'warning');
        redirect(url('login'));
    }
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => 'Acesso restrito ao admin.'], 403);
        }

        http_response_code(403);
        exit('Acesso restrito ao admin.');
    }
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
}

function logout_user(): void
{
    unset($_SESSION['user_id']);
    session_regenerate_id(true);
}

function user_is_premium(?array $user = null): bool
{
    $user ??= current_user();
    if (!$user) {
        return false;
    }

    if (($user['role'] ?? '') === 'admin') {
        return true;
    }

    $premiumUntil = premium_until_timestamp($user);
    if (!$premiumUntil) {
        return false;
    }

    return $premiumUntil >= time();
}

function episode_unlocked(array $episode, ?array $user): bool
{
    if (($episode['is_free'] ?? false) === true) {
        return true;
    }

    return user_is_premium($user) || user_has_install_bonus_access($user);
}
