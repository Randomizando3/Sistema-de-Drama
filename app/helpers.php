<?php

declare(strict_types=1);

function base_path(string $path = ''): string
{
    return APP_ROOT . ($path ? DIRECTORY_SEPARATOR . ltrim($path, DIRECTORY_SEPARATOR . '/') : '');
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function app_name(): string
{
    return (string) env('APP_NAME', 'DramaFlix PWA');
}

function banner_drama_limit(): int
{
    return 5;
}

function default_checkin_rewards(): array
{
    return [25, 30, 35, 40, 45, 50, 75];
}

function default_reward_missions(): array
{
    return [
        ['id' => 'watch_ep', 'title' => 'Assista um drama', 'subtitle' => 'Ganhe coins ao continuar um video.', 'coins' => 15, 'active' => true],
        ['id' => 'favorite', 'title' => 'Favorite um drama', 'subtitle' => 'Monte sua lista para ver depois.', 'coins' => 10, 'active' => true],
        ['id' => 'premium_week', 'title' => 'Troca rapida', 'subtitle' => 'Converta coins em dias VIP.', 'coins' => 0, 'active' => true],
    ];
}

function default_reward_shop(): array
{
    return [
        ['id' => 'vip_3', 'title' => 'VIP por 3 dias', 'days' => 3, 'cost' => 120, 'active' => true],
        ['id' => 'vip_7', 'title' => 'VIP por 7 dias', 'days' => 7, 'cost' => 260, 'active' => true],
        ['id' => 'vip_30', 'title' => 'VIP por 30 dias', 'days' => 30, 'cost' => 980, 'active' => true],
    ];
}

function install_bonus_settings(?array $database = null): array
{
    $settings = ($database ?? db())['settings']['install_bonus'] ?? [];

    return [
        'enabled' => (bool) ($settings['enabled'] ?? true),
        'minutes' => max(1, (int) ($settings['minutes'] ?? 20)),
    ];
}

function premium_until_timestamp(?array $user): ?int
{
    $premiumUntil = trim((string) ($user['premium_until'] ?? ''));
    if ($premiumUntil === '') {
        return null;
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $premiumUntil) === 1) {
        $premiumUntil .= ' 23:59:59';
    }

    $timestamp = strtotime($premiumUntil);

    return $timestamp !== false ? $timestamp : null;
}

function format_premium_until(?array $user): string
{
    $premiumUntil = trim((string) ($user['premium_until'] ?? ''));
    if ($premiumUntil === '') {
        return '';
    }

    $timestamp = premium_until_timestamp($user);
    if (!$timestamp) {
        return $premiumUntil;
    }

    return str_contains($premiumUntil, ':')
        ? date('d/m/Y H:i', $timestamp)
        : date('d/m/Y', $timestamp);
}

function age_rating_class(mixed $rating): string
{
    $value = trim(strtolower((string) $rating));
    if ($value === '' || $value === 'l' || str_contains($value, 'livre')) {
        return 'age-rating-free';
    }

    if (preg_match('/\d+/', $value, $matches) !== 1) {
        return 'age-rating-18';
    }

    $age = (int) $matches[0];
    if ($age < 12) {
        return 'age-rating-10';
    }

    if ($age < 14) {
        return 'age-rating-12';
    }

    if ($age < 16) {
        return 'age-rating-14';
    }

    if ($age < 18) {
        return 'age-rating-16';
    }

    return 'age-rating-18';
}

function premium_until_date_value(?array $user): string
{
    $timestamp = premium_until_timestamp($user);

    return $timestamp ? date('Y-m-d', $timestamp) : '';
}

function user_can_claim_install_bonus(?array $user, ?array $settings = null): bool
{
    if (!$user || is_admin($user)) {
        return false;
    }

    $settings ??= install_bonus_settings();

    return (bool) ($settings['enabled'] ?? true)
        && empty($user['install_bonus_claimed_at']);
}

function install_bonus_total_seconds(?array $user): int
{
    if (!$user || empty($user['install_bonus_claimed_at'])) {
        return 0;
    }

    $storedTotal = (int) ($user['install_bonus_total_seconds'] ?? 0);
    if ($storedTotal > 0) {
        return $storedTotal;
    }

    return max(0, (int) ($user['install_bonus_minutes'] ?? 0) * 60);
}

function install_bonus_used_seconds(?array $user): int
{
    return max(0, (int) ($user['install_bonus_used_seconds'] ?? 0));
}

function install_bonus_remaining_seconds(?array $user): int
{
    $total = install_bonus_total_seconds($user);
    if ($total <= 0) {
        return 0;
    }

    return max(0, $total - install_bonus_used_seconds($user));
}

function user_has_install_bonus_access(?array $user): bool
{
    return install_bonus_remaining_seconds($user) > 0;
}

function format_install_bonus_remaining(?array $user): string
{
    $remaining = install_bonus_remaining_seconds($user);
    if ($remaining <= 0) {
        return '0 min';
    }

    $minutes = (int) ceil($remaining / 60);

    return $minutes . ' min';
}

function reward_settings(?array $database = null): array
{
    $settings = ($database ?? db())['settings'] ?? [];
    $rewardSettings = array_merge([
        'enabled' => true,
        'checkin_days' => default_checkin_rewards(),
    ], $settings['rewards'] ?? []);

    $checkinDays = array_values(array_map(
        static fn (mixed $value): int => max(0, (int) $value),
        (array) ($rewardSettings['checkin_days'] ?? [])
    ));

    if (!$checkinDays && isset($settings['checkin_reward'])) {
        $checkinDays = [(int) $settings['checkin_reward']];
    }

    $checkinDays = array_slice(array_pad($checkinDays, 7, 0), 0, 7);
    $defaults = default_checkin_rewards();
    foreach ($checkinDays as $index => $value) {
        if ($value <= 0) {
            $checkinDays[$index] = $defaults[$index] ?? 0;
        }
    }

    $missionRows = $settings['missions'] ?? [];
    if (!$missionRows) {
        $missionRows = default_reward_missions();
    }
    $missions = array_values(array_map(static function (array $mission): array {
        $mission['coins'] = max(0, (int) ($mission['coins'] ?? 0));
        $mission['active'] = (bool) ($mission['active'] ?? true);

        return $mission;
    }, $missionRows));

    $shopRows = $settings['reward_shop'] ?? [];
    if (!$shopRows) {
        $shopRows = default_reward_shop();
    }
    $shop = array_values(array_map(static function (array $item): array {
        $item['cost'] = max(0, (int) ($item['cost'] ?? 0));
        $item['days'] = max(1, (int) ($item['days'] ?? 1));
        $item['active'] = (bool) ($item['active'] ?? true);

        return $item;
    }, $shopRows));

    return [
        'enabled' => (bool) ($rewardSettings['enabled'] ?? true),
        'checkin_days' => $checkinDays,
        'missions' => $missions,
        'reward_shop' => $shop,
    ];
}

function url(string $page = 'home', array $params = []): string
{
    $query = array_merge(['page' => $page], $params);
    if ($page === 'home' && empty($params)) {
        return 'index.php';
    }

    return 'index.php?' . http_build_query($query);
}

function action_url(string $action, array $params = []): string
{
    return 'index.php?' . http_build_query(array_merge(['action' => $action], $params));
}

function asset(string $path): string
{
    $path = ltrim($path, '/');
    $fullPath = base_path($path);
    $version = is_file($fullPath) ? filemtime($fullPath) : time();

    return $path . '?v=' . $version;
}

function csrf_token(): string
{
    return $_SESSION['_csrf'] ?? '';
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(csrf_token(), (string) $token)) {
        http_response_code(419);
        exit('Sessão expirada. Atualize a página e tente novamente.');
    }
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function back_url(string $fallback = 'index.php'): string
{
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    if ($referer !== '' && str_contains($referer, $_SERVER['HTTP_HOST'] ?? '')) {
        return $referer;
    }

    return $fallback;
}

function flash(?string $message = null, string $type = 'success'): array
{
    if ($message !== null) {
        $_SESSION['_flash'][] = ['message' => $message, 'type' => $type];
    }

    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);

    return $messages;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function wants_json_response(): bool
{
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $requestedWith = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));

    return str_contains($accept, 'application/json')
        || $requestedWith === 'xmlhttprequest'
        || (string) ($_POST['_ajax'] ?? '') === '1';
}

function money(float|int|string $value): string
{
    return 'R$ ' . number_format((float) $value, 2, ',', '.');
}

function app_icon_src(string $name): string
{
    $icons = [
        'admin' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAADIAAAAyCAYAAAAeP4ixAAAACXBIWXMAAAsTAAALEwEAmpwYAAADRUlEQVR4nNWay29PQRTHP6UJokJESLziUSpUUH+BZ1KPHdJqCBskYlWvhTReGxJBEKl4hIVHaSphQ+1ZVNpUiRWiC6Kx8Kyq9sokp0lzc2fuzH397u+TnKT5dWbO+d47c+bM/H6QDjOB48BL4JtYG3AMmEERMAs4D/QCnsb+AreAeeSQ2cANoN8gwG/90kf1LThzgSvylG0FBL2hRhkrc5bL9HB5A2E2ADwCVqcd/DSgHmhPMHidtYuvqUkFXw7sAZ7JE/Mytn9AK7BbYrFmClALXAU+FCBwL8TeS2w1EqsWr8hMy58cBOdZmtqrtHzNQYCepfWYhHTnIEDPYb1oeZuDAD1L6zIJaUvAQR9wV7JfBTBWrEI+uydt4vp5YRLSGnPwB8AcwlHlSHNMX49NDhpjbFxqJ/YzHVgPrALGBfx/f4yN9pxJyKGIg/pFjJBicniQ74DtQImv7YGIPveZhGyKOJ38bHMMoCWC32qTkCrHwfo0a+K2oc/TgPblERLAfJOQMpnvtoOp7BREs6MQRZOD3+9AKSG4lOkqnQZxytBHnQqDqHPw+wQLLibweg8b+hzR9FH7jK3fBhshtQ4DBqVUxXVDn2uaPmosW78rba9y4gpZBvwKaK8+WxpTSK9UClZ0xpxaugWv0iwxp1YLDjTEXOzIvZW/faWhve1i3+oiZKHloKoA1FEa0F6ldx33LaeVbjpr6bIYuM9wH7UooL3acNFsiDZ3Y2q6OlNv+Vb8g48BdgGfNae6vQFP9aGlrxVRhEwAflg6UFXsECeBQUNbVUgeHdb+oKWPDmJwydLJgFSxQywGLgCvJeX+BF4BZyU7DRdhW8bvjCOkwvG80GJ5kVbuMJ084CMwipjcdHDoyaJtknS6QDJVmfxdJ9nJ9dJ7Bwnd+f52dJykdQIjSYjTBRRSTYKML9Cd1x1SYF3GInqAyaSE68KPY1tIEbUjv8lAxGUyoFI2uLREdEiZkwm1IWVIVPskX3Fnim2N5HIzUkWBOJOQCHXOWEsBKUlAjDrTbCQnnIgoQv1GZQ05o0Zzc6KzbrltySVL5NY9TMTzsK+X88Ak+SlGkIBBOayNpojYDHzx7REbKFImyhFAZTZVQafGf+6n/7a/B3Q2AAAAAElFTkSuQmCC',
        'bell' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAB4AAAAeCAYAAAA7MK6iAAAACXBIWXMAAAsTAAALEwEAmpwYAAABKUlEQVR4nO3VsUrDQBgH8N/kpGMjDlpX0U18CEF8taLiA4hvoSDFQhXpIIq6aEFFX6CiS6USuCGUpkmTtDj0D98Q7rhfvtxxYZ550rOJAzzgCz94xBG2sI9PvGNXBVnAMX4xSKl47Dvx/FYWXURzDJhWH2XQJbQKoHHne0XRZbQLoHH1sVEE3Ql7NChRjUnAdZxmHKK8dZeFXaKDCGt4qQCNq5cF34SJ9xXjvSy4Fj5LPPkJK1jFc0n4Ns/eRqHjKjtv5IGrxvvhejVr/HAStCq8Ge72iVPHdWKhSfBWuNsLpTliwTx4uwwq/GcHGXh3aOw1jJXK+dCiVyl73k2c4G0VpI6z0PlFQKIx+IkpJ0rB4xedemojrteZJUp0Hv9gzBrvhIM3z//LH3nYHtCPpqDFAAAAAElFTkSuQmCC',
        'gear' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABgAAAAYCAYAAADgdz34AAAACXBIWXMAAAsTAAALEwEAmpwYAAABaklEQVR4nOWVzUoDMRSFv40KVfocbhy78WdpuxAfoG70bQQXRSzWbpS+iGA3WrBg8Q26VBF9AGWqVAIncEnTmbFINz0QJpP7c5KT5AYWCStAHxgApf9IuAl0gbr+94Cxmus7HMsnmYXgRMlSoAMMDcFQY6n+G7MQ1EzCvOZ8C8tyClSBGwV/ARfAjkm4C7RkG8u3pthMuW6DmT0DG8buxz0S+diYXhZB3ej6GZlNSOBJ/Epc7FGeTB05O1k8loBzQ3CmMY+Wxl3sVCxLe39atozNJrckHtvmdFWVawL9IMGqsX1ECN6NfS2wuVwTGEwhWAdGEYKRbDGCpxhBKZBoH2iaTY+1VD4HRSQKN/lH32/gWpq/qbmbeyWb9c3cZIfDYMaPQCXDvyIfuyJfu6LoBhK85NxMd/Nfg5i7LIJEy7elIgUuVR7Kaq7fNqv1paIRHO/5F7u5lusEuC/w4PT+Ikvek/mgS+T6C4Jf3My4Xa0ADhUAAAAASUVORK5CYII=',
        'home' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAADIAAAAyCAYAAAAeP4ixAAAACXBIWXMAAAsTAAALEwEAmpwYAAABkElEQVR4nO2WvytFYRiAHxIpv1IMMthYlMWmDErZbGxMZht/gtVoNSklJaPURUpksshikUhRuoNfr0593+30dW/3nOvc830n71NP3brd73uf4bzngpKIEeDYGH0uJHPACyDGV2CeAtECrAHfsQjrD7ABtBI4PcBelQDXQ6CfQJkA7hJEWO+BSecMqWFuLAHlFBHWsvmtZRX48BHSAWw2EOC6DXSaM6eAhzxDhoHzDCKsV7EVPQAc5REyDTxmGGF9BmbNHW1mw0Wbrmmr9asJEdbo7HVzV8RC1hHdwG4TA1wPgL6sI8aAmxwjxHgLjGcVsQi8e4iQ2Ipe/kuAfdgkELeA9rQRg876C8VTYChpRLUXUkg+ATP1IlZq/EUIzU/zGrArukIXsBPAgJLSfaA3HnJhvngLYDhJqJ01mr3CGXANjAYwoCQ0mvUSKNV6TqQg1sX3gKIhDr4HFA1x8D2gaIiD7wElhJC0aAi+D9cQNAQNSYGG4PtwDUFD0JAUaAi+D9cQ/nHISQFCSg3cpSg0wC/mcYEJAAUURgAAAABJRU5ErkJggg==',
        'overview' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAADIAAAAyCAYAAAAeP4ixAAAACXBIWXMAAAsTAAALEwEAmpwYAAADd0lEQVR4nO2aT08UQRDFfwSENRiRhRWPcjQY5VMoRFTghuJNgxeRoFeVm4ieSEj4HBpC0KghUSP+QbmoKJwED0a8uUDQjKn4JunEmYWdnd0dCC+ZZHeqp7prurq6+tXALnYu0kAncBeYAD4BP4F1Xfb7o2TW5ixQT0KQAi4AD4E/gJfn9RuYAnqBmnIYsBe4BnxzBrUGPAFuaGaO6I3v0VWveya7CTzVM/7zy8CgXk5JcApYdAbwGrgI1EXQdQC4BLxx9C0A7RQR9qbGnQ7fAidi1N8GvHP0jxVjdg5p4NbBL+AKUBl3J/zTeRXIOrPdFJfyZk23p6hzlOLjGDCvPr9oDAUh4yh8BTRSOtQDz9T3orwiElKOO70Aaik9aoGXjptFWjPjjjvZZpcvqoE7CtEWWod1L180OF5hASDvEOsv7KhrYjhgA7R7UddMVjosum15s/P3CYtOUbEcYIjdi4oBZ/FvycWuO/tEZYIMqQLeS48ZlRMpJ+0odLMLcq3bBepsl56lzXKzXidCFIpqGbNc4GJ3UeFE0nPkwCM1stwpqejTGCfDGqSVVq9FTABLuVGuAxth4+ySpY9JPqY11tNBwnsS2nki6RjSWEeChBMSnomho7ATYVzokr77QcLPEtopLumGtEif8QL/YUXCKHlVGIplSKP0fQ8SrktYaKwvhSE1Dk+wcw1Z2UaulcnlWnEudh9lWewTEhoDmHRDunOFX39DNPIs6YYM5doQOyU0tjDphkxLX0dYMuYnjcYAJtWQtJM07g9rNKUOjcZMqiGXpcvWdCjOq5FxsUk0pAKYla6ezTaaJTU8mUBDOqTn61bKEINqPBsDvxunIVXAnPT0b+WBlMP1GqEcZ/ZbiEGDenY+n6KQz1ZkRY6V25BWYDUquzPmvAGjLcuFjEg5G8toFAUp0UKeiORykNj7gBmNYaaQOmNGiZlfVrD/pUIaeK6+F+Io+DQ7U2tudpzio9Xp07Lyw3EpbnLcLCvu1cJh3KhSdFp13Olg3J2knADgiVCOq/paoVLGnKN/tNi19zZn2j1xsX0Rv2JIK3fy0w5PrhRntXjT2Rlw0hlPGaml17fEO7UobFfralDRqFttph2ewE87+sv1BUSNWPFJHQG8PK8NZbE95TIgCHXiYu3U9kC1xx/ORzX2+4OOpyNqG3qe2AXbHH8BUFp9NS4UzQMAAAAASUVORK5CYII=',
        'play-cta' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAADIAAAAyCAYAAAAeP4ixAAAACXBIWXMAAAsTAAALEwEAmpwYAAABKUlEQVR4nO2ZoW4CURBFTwgChavAgqsgobIoPgDJL2CR/YX+AooEub+AryhYQlXbrCVZh4CEnabJkDRodumdvJNcteoku2/vm4FEIpFwnoAv4BuYAk1EWQD2J1tgjCDZlcglb8CQACIGlP68h7iIeU7AHHhAXMQ8BfACtBAXMU/uJ1wDcRHzbIARAUTMswL6EUQMOANLoKMuYp4D8Aq01UXMswdmdVaerCKRSz6ASQQRq6vyZDWJ/KbSylOniFVZee4hYlVUnnuK2C0rz38QMc878BhBxPy4DiGyiyCyVn+1cvWPvVA/fk/qP8QyQkWRL43yNX6vfrE6qF91zxGGDyv1cdBafUCXq49MC/Uh9lF9rVD68y7iq7dnhFhEWYYOgM8I6+lEIoE+PyghJTykBZhiAAAAAElFTkSuQmCC',
        'profile-area' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAB4AAAAeCAYAAAA7MK6iAAAACXBIWXMAAAsTAAALEwEAmpwYAAAAcElEQVR4nO3WMQ6AIAxG4XcPPZCN1/VE1HvUyYQBgwOUKH3JP38J6QBEs7QDJ2ANp4DUYG2M3ks12DruNXwAC05ZttUL5eFpXA7OCrDLwVkBdjk4C5iACZhvwzoKlgx3hUvNB+uo75B0wBOw1eDoH11YYPGBHSrtlAAAAABJRU5ErkJggg==',
        'rewards' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAB4AAAAeCAYAAAA7MK6iAAAACXBIWXMAAAsTAAALEwEAmpwYAAABT0lEQVR4nNWWvUoDQRSFPwMRC/8bsUghMYi1IFiIWOgLCDZJreADKMRGSOMr+AAq2IiFtvoAClrbpBbEdCqiKwM3MITZZefO7kAOnO6e+8HdO7MDQ6hRcXQ9APexoQvAH5AA9ZjgI4EaH8YEP1ngx1jQugXtuxEDfOwAt2OAXxzg57KhSw5o38tlAMeAGaCTAe5IjanNrU3gDehlNA51TxgbNngR6JYITcRd14UzBVyVCL0BZrPGvgd8Fwj8kZtuJM83XwFeCxrtms+yGU0ClwHQa9lytQ5kXD6jNZlgzQG/HmBTO18EeF8xZrOgwbpTgG9DoePApwL8Jcup1m7GAp2I0xbPZNW6SDmb61bNasqZP9dCq8DHQDNzpU47aieAM8dPQfX83R5o0syR2QHerdyWBnwqYfN2rnnkapJJpIe3GkALqCiyFclGeQQyFPoHEw8YhVQOh/EAAAAASUVORK5CYII=',
        'vip' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAADAAAAAwCAYAAABXAvmHAAAACXBIWXMAAAsTAAALEwEAmpwYAAACDElEQVR4nO1YMUscQRj9Iuz3aZB0AbGQC9inSJcqTULEXxCrraySOpBK/AsJeFsFUiT/wWa+yYlYWKSwFAUVCSm1MiE+8bjb827Xvdvd2b0smQevm/nmvdn3plgiDw8PD49/EYhoFW06wxadIqIVahpwK7xN6PGEmgY03kBEKz0TJ2jTa2oiYOUVVF42snwAPYDKPlR+ADRTmx44yi40WIMVdGmCN4XnbOXU48IA9imA5cPYgPIRDojrMRCVLx+MvIvFD/i20KyohB6obGKX5nLtMTQPyz8TBpR/YY8e5Zp1QAzlD7lEDw1Q/twtYmd2aeI9VjZSbr/PjYnn7MwtwvLurYbiBqyE8e0ZeTF2/ff5x1C5yDBwCfNwYfy5s8+hfN7bExY3YKR15/A/UH6fuV75U4b4fpQ+Zs+QdahcDV4waRU20B1o+XhYBH9J6wWsPBk6+F4D8htGllPzbjkaOeu4lPi4B0kRiV5A5dtY8QN+Tc27TXyt4vlP9CDtVen1Ap3gKVT+TmxA5Rqd4FlK3kcZljcw3INRIVfdzFreznH7/XhsJ/I+yrL5v78HdZDL5z+zB1VTHeR/bA+qZejOQFYPqqJxlP/p9IDd5X8qPVCH+Z9SD0L3BursgXGc/3p7wO7zX2sPtIL819yDsDoDdfTAVJT/2MTgD0ElpKrhDbS9gf/cgIeHh4cH3cENrrw6gQYc+Y8AAAAASUVORK5CYII=',
    ];

    return $icons[$name] ?? '';
}

function app_icon_img(string $name, string $class = 'ui-icon', string $alt = ''): string
{
    $src = app_icon_src($name);
    if ($src === '') {
        return '';
    }

    return '<img class="' . e($class) . '" src="' . e($src) . '" alt="' . e($alt) . '"' . ($alt === '' ? ' aria-hidden="true"' : '') . '>';
}

function search_icon_svg(string $class = 'ui-icon search-icon'): string
{
    return '<svg class="' . e($class) . '" xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128" aria-hidden="true"><path d="M 56.599609 21.599609 C 34.099609 21.599609 15.800781 40.100781 15.800781 62.800781 C 15.800781 85.600781 34.099609 104 56.599609 104 C 66.899609 104 76.3 100.09922 83.5 93.699219 L 85.800781 96 L 83.699219 98.199219 C 82.499219 99.399219 82.499219 101.3 83.699219 102.5 L 101.69922 120.69922 C 102.29922 121.29922 103.00078 121.59961 103.80078 121.59961 C 104.60078 121.59961 105.40039 121.29922 105.90039 120.69922 L 113.90039 112.59961 C 115.00039 111.39961 115.00078 109.50039 113.80078 108.40039 L 95.800781 90.199219 C 95.200781 89.599219 94.499219 89.300781 93.699219 89.300781 C 92.899219 89.300781 92.099609 89.599219 91.599609 90.199219 L 89.5 92.400391 L 87.199219 90 C 93.499219 82.7 97.400391 73.200781 97.400391 62.800781 C 97.400391 40.100781 79.099609 21.599609 56.599609 21.599609 z M 56.599609 27.699219 C 75.799609 27.699219 91.400391 43.500391 91.400391 62.900391 C 91.400391 82.300391 75.799609 98 56.599609 98 C 37.399609 98 21.800781 82.300391 21.800781 62.900391 C 21.800781 43.500391 37.399609 27.699219 56.599609 27.699219 z M 56.699219 40.199219 C 47.199219 40.199219 38.7 46.300781 35.5 55.300781 C 35 56.600781 35.699609 58.199609 37.099609 58.599609 C 37.399609 58.699609 37.7 58.800781 38 58.800781 C 39.1 58.800781 40.1 58.1 40.5 57 C 42.9 50.1 49.499219 45.400391 56.699219 45.400391 C 58.099219 45.400391 59.300781 44.200781 59.300781 42.800781 C 59.300781 41.400781 58.099219 40.199219 56.699219 40.199219 z M 37.699219 64.900391 C 36.299219 64.900391 35.099609 66 35.099609 67.5 L 35.099609 67.900391 C 35.199609 69.300391 36.300781 70.5 37.800781 70.5 C 39.200781 70.5 40.400391 69.300391 40.400391 67.900391 L 40.400391 67.599609 C 40.400391 66.099609 39.300781 64.900391 37.800781 64.900391 L 37.699219 64.900391 z M 93.800781 96.599609 L 107.59961 110.59961 L 103.80078 114.40039 L 90 100.40039 L 93.800781 96.599609 z"></path></svg>';
}

function coin_icon(string $class = 'coin-icon'): string
{
    return '<img class="' . e($class) . '" src="' . e(asset('assets/icons/dramacoin.png')) . '" alt="" aria-hidden="true">';
}

function coin_amount(mixed $amount, string $class = 'coin-amount'): string
{
    return '<span class="' . e($class) . '">' . coin_icon() . '<span class="coin-value">' . e((int) $amount) . '</span><span class="sr-only"> coins</span></span>';
}

function user_liked_drama(?array $user, string $dramaId): bool
{
    return $user !== null && in_array($dramaId, $user['liked_dramas'] ?? [], true);
}

function user_liked_episode(?array $user, string $episodeId): bool
{
    return $user !== null && in_array($episodeId, $user['liked_episodes'] ?? [], true);
}

function user_avatar_url(?array $user): string
{
    return trim((string) ($user['avatar_url'] ?? ''));
}

function notifications_for_user(?array $user): array
{
    if (!$user) {
        return [];
    }

    $notifications = array_values(array_filter(db()['notifications'] ?? [], static fn (array $note): bool => ($note['target'] ?? 'all') === 'all' || ($note['target'] ?? '') === ($user['id'] ?? '')));
    usort($notifications, static fn (array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

    return $notifications;
}

function unseen_notifications(array $notifications, ?array $user): array
{
    $seen = $user['seen_notifications'] ?? [];

    return array_values(array_filter($notifications, static fn (array $note): bool => !in_array((string) ($note['id'] ?? ''), $seen, true)));
}

function continue_items_for_user(?array $user): array
{
    if (!$user) {
        return [];
    }

    $items = [];
    foreach (($user['progress'] ?? []) as $episodeId => $progress) {
        $seconds = (int) ($progress['seconds'] ?? 0);
        $duration = (int) ($progress['duration'] ?? 0);
        if ($seconds <= 0) {
            continue;
        }

        if ($duration > 0 && $seconds >= max(5, (int) floor($duration * 0.94))) {
            continue;
        }

        $found = db_find_episode((string) $episodeId);
        if (!$found) {
            continue;
        }

        $items[] = [
            'drama' => $found['drama'],
            'episode' => $found['episode'],
            'progress' => $progress,
        ];
    }

    usort($items, static function (array $a, array $b): int {
        return strcmp((string) ($b['progress']['updated_at'] ?? ''), (string) ($a['progress']['updated_at'] ?? ''));
    });

    return $items;
}

function mission_claim_key(string $missionId, ?string $date = null): string
{
    return ($date ?? today()) . ':' . $missionId;
}

function user_completed_mission_today(?array $user, string $missionId): bool
{
    return $user !== null && in_array(mission_claim_key($missionId), $user['completed_missions'] ?? [], true);
}

function user_checkin_streak(?array $user): int
{
    if (!$user) {
        return 0;
    }

    $lastCheckin = (string) ($user['last_checkin'] ?? '');
    if ($lastCheckin === '') {
        return 0;
    }

    if ($lastCheckin === today()) {
        return max(1, min(7, (int) ($user['checkin_streak'] ?? 1)));
    }

    if ($lastCheckin === date('Y-m-d', strtotime('-1 day'))) {
        return max(0, min(7, (int) ($user['checkin_streak'] ?? 0)));
    }

    return 0;
}

function mission_requirement_met(?array $user, string $missionId): bool
{
    if (!$user) {
        return false;
    }

    return match ($missionId) {
        'watch_ep' => count($user['progress'] ?? []) > 0,
        'favorite' => count($user['favorites'] ?? []) > 0,
        'premium_week' => user_is_premium($user),
        default => true,
    };
}

function today(): string
{
    return date('Y-m-d');
}

function now_iso(): string
{
    return date(DATE_ATOM);
}

function slugify(string $text): string
{
    $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
    $text = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $text));
    $text = trim($text, '-');

    return $text !== '' ? $text : 'item-' . bin2hex(random_bytes(3));
}

function normalize_tags(string $tags): array
{
    return array_values(array_filter(array_map(
        static fn (string $tag): string => trim($tag),
        explode(',', $tags)
    )));
}

function normalize_embed_url(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    if (preg_match('/src=["\']([^"\']+)["\']/i', $value, $match)) {
        $value = trim($match[1]);
    }

    $parts = parse_url($value);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $path = trim((string) ($parts['path'] ?? ''), '/');

    if ($host === 'youtu.be' && $path !== '') {
        return 'https://www.youtube.com/embed/' . rawurlencode(explode('/', $path)[0]);
    }

    if (str_contains($host, 'youtube.com')) {
        parse_str((string) ($parts['query'] ?? ''), $query);
        if (!empty($query['v'])) {
            return 'https://www.youtube.com/embed/' . rawurlencode((string) $query['v']);
        }

        if (str_starts_with($path, 'shorts/')) {
            return 'https://www.youtube.com/embed/' . rawurlencode((string) substr($path, 7));
        }

        if (str_starts_with($path, 'embed/')) {
            return $value;
        }
    }

    if (str_contains($host, 'vimeo.com')) {
        $segments = array_values(array_filter(explode('/', $path)));
        $videoId = end($segments);
        if ($videoId && ctype_digit((string) $videoId)) {
            return 'https://player.vimeo.com/video/' . rawurlencode((string) $videoId);
        }
    }

    return $value;
}

function bool_from_post(string $key): bool
{
    return isset($_POST[$key]) && in_array($_POST[$key], ['1', 'on', 'true', 'yes'], true);
}

function clamp_int(mixed $value, int $min, int $max): int
{
    return max($min, min($max, (int) $value));
}

function cover_url(array $drama): string
{
    return $drama['cover_url'] ?: 'assets/icons/icon.svg';
}

function backdrop_url(array $drama): string
{
    return $drama['backdrop_url'] ?: cover_url($drama);
}

function route_is(string $page): bool
{
    return ($_GET['page'] ?? 'home') === $page;
}

function user_initial(array $user): string
{
    $name = trim((string) ($user['name'] ?? 'U'));
    if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        return mb_strtoupper(mb_substr($name, 0, 1));
    }

    return strtoupper(substr($name, 0, 1));
}

function selected(bool $condition): string
{
    return $condition ? ' selected' : '';
}

function checked(bool $condition): string
{
    return $condition ? ' checked' : '';
}

function request_page(string $key): int
{
    return max(1, (int) ($_GET[$key] ?? 1));
}

function paginate_items(array $items, int $page, int $perPage = 12): array
{
    $total = count($items);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $pages));
    $offset = ($page - 1) * $perPage;

    return [
        'items' => array_slice($items, $offset, $perPage),
        'page' => $page,
        'pages' => $pages,
        'per_page' => $perPage,
        'total' => $total,
        'from' => $total === 0 ? 0 : $offset + 1,
        'to' => min($offset + $perPage, $total),
    ];
}

function pagination_url(string $pageParam, int $page): string
{
    $params = $_GET;
    $params[$pageParam] = $page;

    return 'index.php?' . http_build_query($params);
}

function pagination_html(array $pagination, string $pageParam): string
{
    if (($pagination['pages'] ?? 1) <= 1) {
        return '';
    }

    $current = (int) $pagination['page'];
    $pages = (int) $pagination['pages'];
    $html = '<nav class="pagination" aria-label="Paginação">';
    $html .= '<span>' . e($pagination['from']) . '-' . e($pagination['to']) . ' de ' . e($pagination['total']) . '</span>';

    $prev = max(1, $current - 1);
    $next = min($pages, $current + 1);
    $html .= $current > 1
        ? '<a href="' . e(pagination_url($pageParam, $prev)) . '">Anterior</a>'
        : '<em>Anterior</em>';

    $start = max(1, $current - 2);
    $end = min($pages, $current + 2);
    for ($i = $start; $i <= $end; $i++) {
        $html .= $i === $current
            ? '<strong>' . e($i) . '</strong>'
            : '<a href="' . e(pagination_url($pageParam, $i)) . '">' . e($i) . '</a>';
    }

    $html .= $current < $pages
        ? '<a href="' . e(pagination_url($pageParam, $next)) . '">Próxima</a>'
        : '<em>Próxima</em>';
    $html .= '</nav>';

    return $html;
}
