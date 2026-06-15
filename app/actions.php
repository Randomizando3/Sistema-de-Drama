<?php

declare(strict_types=1);

function handle_action(): void
{
    $action = $_GET['action'] ?? $_POST['action'] ?? null;
    if (!$action) {
        return;
    }

    $getAllowedActions = ['payment_return', 'mercado_pago_webhook'];
    $csrfExemptActions = ['progress', 'payment_return', 'mercado_pago_webhook'];

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !in_array($action, $getAllowedActions, true)) {
        redirect(url('home'));
    }

    if (!in_array($action, $csrfExemptActions, true)) {
        verify_csrf();
    }

    match ($action) {
        'login' => action_login(),
        'register' => action_register(),
        'logout' => action_logout(),
        'favorite' => action_favorite(),
        'like' => action_like(),
        'update_profile' => action_update_profile(),
        'mark_notifications_seen' => action_mark_notifications_seen(),
        'claim_install_bonus' => action_claim_install_bonus(),
        'checkin' => action_checkin(),
        'claim_mission' => action_claim_mission(),
        'redeem_reward' => action_redeem_reward(),
        'premium_checkout' => action_premium_checkout(),
        'payment_return' => action_payment_return(),
        'mercado_pago_webhook' => action_mercado_pago_webhook(),
        'progress' => action_progress(),
        'admin_save_drama' => action_admin_save_drama(),
        'admin_save_banner_dramas' => action_admin_save_banner_dramas(),
        'admin_delete_drama' => action_admin_delete_drama(),
        'admin_save_episode' => action_admin_save_episode(),
        'admin_delete_episode' => action_admin_delete_episode(),
        'admin_save_user' => action_admin_save_user(),
        'admin_save_plan' => action_admin_save_plan(),
        'admin_delete_plan' => action_admin_delete_plan(),
        'admin_save_rewards' => action_admin_save_rewards(),
        'admin_save_install_bonus' => action_admin_save_install_bonus(),
        'admin_save_gateway' => action_admin_save_gateway(),
        'admin_save_smtp' => action_admin_save_smtp(),
        'admin_save_pixel' => action_admin_save_pixel(),
        'admin_save_scripts' => action_admin_save_scripts(),
        'admin_save_ads' => action_admin_save_ads(),
        'admin_send_notification' => action_admin_send_notification(),
        default => redirect(url('home')),
    };
}

function action_login(): never
{
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $user = db_find_user_by_email($email);

    if (!$user || !password_verify($password, $user['password_hash'] ?? '')) {
        flash('Email ou senha inválidos.', 'error');
        redirect(url('login'));
    }

    login_user($user);
    flash('Login realizado com sucesso.');
    $intended = $_SESSION['intended_url'] ?? url('home');
    unset($_SESSION['intended_url']);
    redirect((string) $intended);
}

function action_register(): never
{
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
        flash('Preencha nome, email válido e senha com no mínimo 6 caracteres.', 'error');
        redirect(url('register'));
    }

    if (db_find_user_by_email($email)) {
        flash('Já existe uma conta com esse email.', 'error');
        redirect(url('register'));
    }

    $userId = db_next_id('user');
    db_mutate(static function (array &$database) use ($userId, $name, $email, $password): void {
        $database['users'][] = [
            'id' => $userId,
            'name' => $name,
            'username' => slugify($name),
            'avatar_url' => '',
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'user',
            'coins' => 0,
            'premium_until' => null,
            'install_bonus_claimed_at' => null,
            'favorites' => [],
            'liked_dramas' => [],
            'liked_episodes' => [],
            'seen_notifications' => [],
            'completed_missions' => [],
            'progress' => [],
            'last_checkin' => null,
            'checkin_streak' => 0,
            'created_at' => now_iso(),
        ];
    });

    $user = db_find_user($userId);
    if ($user) {
        login_user($user);
    }

    $bonus = install_bonus_settings();
    flash('Conta criada. Toque no botao + e adicione o app para ganhar ' . (int) $bonus['minutes'] . ' minutos de video VIP gratis.');
    redirect(url('home'));
}

function action_claim_install_bonus(): never
{
    require_login();

    $user = current_user();
    $settings = install_bonus_settings();
    if (!($settings['enabled'] ?? true)) {
        json_response(['ok' => false, 'message' => 'Bonus de instalacao desativado no momento.'], 422);
    }

    if (!$user || is_admin($user)) {
        json_response(['ok' => false, 'message' => 'Bonus disponivel para contas de usuarios.'], 403);
    }

    $minutes = max(1, (int) ($settings['minutes'] ?? 20));
    $totalSeconds = $minutes * 60;
    $remainingSeconds = 0;
    $alreadyClaimed = false;

    db_mutate(static function (array &$database) use ($user, $minutes, $totalSeconds, &$remainingSeconds, &$alreadyClaimed): void {
        foreach ($database['users'] as &$row) {
            if (($row['id'] ?? '') !== ($user['id'] ?? '')) {
                continue;
            }

            if (!empty($row['install_bonus_claimed_at'])) {
                $alreadyClaimed = true;
                if (install_bonus_total_seconds($row) <= 0) {
                    $row['install_bonus_total_seconds'] = $totalSeconds;
                    $row['install_bonus_used_seconds'] = 0;
                }
                $remainingSeconds = install_bonus_remaining_seconds($row);
                break;
            }

            $row['install_bonus_claimed_at'] = now_iso();
            $row['install_bonus_minutes'] = $minutes;
            $row['install_bonus_total_seconds'] = $totalSeconds;
            $row['install_bonus_used_seconds'] = 0;
            $remainingSeconds = $totalSeconds;
            break;
        }
        unset($row);
    });

    $freshUser = current_user();

    json_response([
        'ok' => true,
        'claimed' => !$alreadyClaimed,
        'minutes' => $minutes,
        'bonus_remaining_seconds' => $remainingSeconds,
        'bonus_remaining_label' => format_install_bonus_remaining($freshUser),
        'message' => $alreadyClaimed
            ? 'Este bonus ja foi ativado nesta conta.'
            : 'Reconhecemos a adicao do app. Voce ganhou ' . $minutes . ' minutos para assistir.',
    ]);
}

function action_logout(): never
{
    logout_user();
    flash('Você saiu da conta.');
    redirect(url('home'));
}

function action_favorite(): never
{
    require_login();
    $user = current_user();
    $dramaId = (string) ($_POST['drama_id'] ?? '');

    if ($dramaId === '' || !db_find_drama($dramaId)) {
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => 'Serie nao encontrada.'], 404);
        }

        flash('Serie nao encontrada.', 'error');
        redirect(back_url(url('home')));
    }

    $result = db_mutate(static function (array &$database) use ($user, $dramaId): array {
        $favorited = false;
        $coins = 0;
        $userFavoriteCount = 0;
        $favoriteTotal = 0;
        foreach ($database['users'] as &$row) {
            if (($row['id'] ?? '') !== ($user['id'] ?? '')) {
                continue;
            }

            $favorites = $row['favorites'] ?? [];
            if (in_array($dramaId, $favorites, true)) {
                $row['favorites'] = array_values(array_diff($favorites, [$dramaId]));
            } else {
                $row['favorites'][] = $dramaId;
                $row['coins'] = (int) ($row['coins'] ?? 0) + 10;
                $favorited = true;
            }
            $coins = (int) ($row['coins'] ?? 0);
            $userFavoriteCount = count($row['favorites'] ?? []);
            break;
        }
        unset($row);

        foreach ($database['users'] as $row) {
            if (in_array($dramaId, $row['favorites'] ?? [], true)) {
                $favoriteTotal++;
            }
        }

        return [
            'favorited' => $favorited,
            'coins' => $coins,
            'drama_id' => $dramaId,
            'favorite_count' => $userFavoriteCount,
            'favorite_total' => $favoriteTotal,
        ];
    });

    if (wants_json_response()) {
        json_response([
            'ok' => true,
            'message' => $result['favorited'] ? 'Drama favoritado!' : 'Drama removido dos favoritos.',
            ...$result,
        ]);
    }

    flash($result['favorited'] ? 'Drama favoritado!' : 'Drama removido dos favoritos.');
    redirect(back_url(url('home')));
}

function action_like(): never
{
    require_login();
    $user = current_user();
    $type = (string) ($_POST['type'] ?? 'drama');
    $dramaId = (string) ($_POST['drama_id'] ?? '');
    $episodeId = (string) ($_POST['episode_id'] ?? '');

    if ($type === 'episode') {
        if ($episodeId === '' || !db_find_episode($episodeId)) {
            if (wants_json_response()) {
                json_response(['ok' => false, 'message' => 'Episodio nao encontrado.'], 404);
            }

            flash('Episodio nao encontrado.', 'error');
            redirect(back_url(url('home')));
        }
    } elseif ($dramaId === '' || !db_find_drama($dramaId)) {
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => 'Serie nao encontrada.'], 404);
        }

        flash('Serie nao encontrada.', 'error');
        redirect(back_url(url('home')));
    }

    $result = db_mutate(static function (array &$database) use ($user, $type, $dramaId, $episodeId): array {
        $liked = false;
        $newLiked = false;
        $likes = 0;
        $targetDramaId = $dramaId;
        foreach ($database['users'] as &$row) {
            if (($row['id'] ?? '') !== ($user['id'] ?? '')) {
                continue;
            }

            $key = $type === 'episode' ? 'liked_episodes' : 'liked_dramas';
            $targetId = $type === 'episode' ? $episodeId : $dramaId;
            $row[$key] = array_values($row[$key] ?? []);
            $liked = in_array($targetId, $row[$key], true);
            if ($liked) {
                $row[$key] = array_values(array_diff($row[$key], [$targetId]));
            } else {
                $row[$key][] = $targetId;
                $newLiked = true;
            }
            break;
        }
        unset($row);

        foreach ($database['dramas'] as &$drama) {
            if ($type === 'drama' && ($drama['id'] ?? '') === $dramaId) {
                $drama['likes'] = max(0, (int) ($drama['likes'] ?? 0) + ($liked ? -1 : 1));
                $likes = (int) $drama['likes'];
                break;
            }

            if ($type !== 'episode') {
                continue;
            }

            foreach ($drama['episodes'] as &$episode) {
                if (($episode['id'] ?? '') === $episodeId) {
                    $episode['likes'] = max(0, (int) ($episode['likes'] ?? 0) + ($liked ? -1 : 1));
                    $likes = (int) $episode['likes'];
                    $targetDramaId = (string) ($drama['id'] ?? $targetDramaId);
                    break 2;
                }
            }
        }

        if (!$liked) {
            $database['analytics_events'][] = [
                'id' => db_next_id('event'),
                'type' => $type === 'episode' ? 'episode_like' : 'drama_like',
                'drama_id' => $targetDramaId,
                'episode_id' => $type === 'episode' ? $episodeId : null,
                'user_id' => (string) ($user['id'] ?? ''),
                'created_at' => now_iso(),
            ];
        }

        return [
            'liked' => $newLiked,
            'likes' => $likes,
            'type' => $type,
        ];
    });

    if (wants_json_response()) {
        json_response([
            'ok' => true,
            'message' => '❤️❤️❤️❤️❤️',
            ...$result,
        ]);
    }

    flash('❤️❤️❤️❤️❤️');
    redirect(back_url(url('home')));
}

function uploaded_profile_avatar_path(string $userId): ?string
{
    if (!isset($_FILES['avatar']) || !is_array($_FILES['avatar'])) {
        return null;
    }

    $file = $_FILES['avatar'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
        flash('Nao foi possivel enviar a foto.', 'error');
        redirect(url('profile'));
    }

    if ((int) ($file['size'] ?? 0) > 3 * 1024 * 1024) {
        flash('Envie uma foto com ate 3MB.', 'error');
        redirect(url('profile'));
    }

    $imageInfo = @getimagesize((string) $file['tmp_name']);
    $mime = (string) ($imageInfo['mime'] ?? '');
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    if (!isset($extensions[$mime])) {
        flash('Use uma foto JPG, PNG, WEBP ou GIF.', 'error');
        redirect(url('profile'));
    }

    $directory = base_path('assets/uploads');
    if (!is_dir($directory)) {
        mkdir($directory, 0775, true);
    }

    $filename = 'avatar-' . slugify($userId) . '-' . time() . '.' . $extensions[$mime];
    $target = $directory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file((string) $file['tmp_name'], $target)) {
        flash('Nao foi possivel salvar a foto.', 'error');
        redirect(url('profile'));
    }

    return 'assets/uploads/' . $filename;
}

function save_uploaded_asset(string $field, string $directory, array $allowedExtensions): string
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }

    if (($_FILES[$field]['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($_FILES[$field]['tmp_name'] ?? ''))) {
        throw new RuntimeException('Falha ao enviar o arquivo.');
    }

    $extension = strtolower(pathinfo((string) ($_FILES[$field]['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedExtensions, true)) {
        throw new RuntimeException('Formato de arquivo nao permitido.');
    }

    $uploadDir = base_path('storage/uploads/' . trim($directory, '/'));
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $fileName = slugify($field) . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
    $target = $uploadDir . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file((string) ($_FILES[$field]['tmp_name'] ?? ''), $target)) {
        throw new RuntimeException('Nao foi possivel salvar o arquivo enviado.');
    }

    return 'storage/uploads/' . trim($directory, '/') . '/' . $fileName;
}

function save_uploaded_image(string $field): string
{
    return save_uploaded_asset($field, 'images', ['jpg', 'jpeg', 'png', 'webp', 'gif']);
}

function save_uploaded_subtitle(string $field): string
{
    return save_uploaded_asset($field, 'subtitles', ['vtt']);
}

function save_uploaded_drama_subtitle(): string
{
    return save_uploaded_subtitle('drama_subtitle_file');
}

function save_uploaded_drama_video(): string
{
    return save_uploaded_asset('drama_video_file', 'videos', ['mp4', 'mov', 'avi']);
}

function save_uploaded_ad_media(): string
{
    return save_uploaded_asset('ad_media_file', 'ads', ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'mov', 'webm']);
}

function sync_full_drama_episode(array $drama): array
{
    $videoUrl = trim((string) ($drama['video_url'] ?? ''));
    if ($videoUrl === '') {
        return $drama;
    }

    $episodes = array_values($drama['episodes'] ?? []);
    $existing = is_array($episodes[0] ?? null) ? $episodes[0] : [];
    $drama['episodes'] = [array_merge($existing, [
        'id' => (string) ($existing['id'] ?? ('ep-' . slugify((string) ($drama['id'] ?? 'drama') . '-completo'))),
        'number' => 1,
        'title' => 'Drama completo',
        'description' => trim((string) ($drama['description'] ?? '')),
        'media_type' => 'video',
        'video_url' => $videoUrl,
        'embed_url' => '',
        'subtitle_url' => trim((string) ($drama['subtitle_url'] ?? ($existing['subtitle_url'] ?? ''))),
        'duration' => trim((string) ($drama['duration_text'] ?? '')),
        'is_free' => false,
        'published' => (bool) ($drama['published'] ?? false),
        'likes' => (int) ($existing['likes'] ?? 0),
        'views' => (int) ($existing['views'] ?? 0),
    ])];

    return $drama;
}

function normalized_username(string $value, string $fallback): string
{
    $username = strtolower(trim($value));
    $username = preg_replace('/[^a-z0-9._-]+/', '', $username) ?: '';

    return $username !== '' ? $username : slugify($fallback);
}

function action_update_profile(): never
{
    require_login();
    $current = current_user();
    $userId = (string) ($current['id'] ?? '');
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $username = normalized_username((string) ($_POST['username'] ?? ''), $name !== '' ? $name : (string) ($current['name'] ?? 'usuario'));
    $avatarUrl = array_key_exists('avatar_url', $_POST)
        ? trim((string) $_POST['avatar_url'])
        : (string) ($current['avatar_url'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('Informe nome e email validos.', 'error');
        redirect(url('profile'));
    }

    if (!preg_match('/^[a-z0-9._-]{3,32}$/', $username)) {
        flash('Username deve ter de 3 a 32 caracteres.', 'error');
        redirect(url('profile'));
    }

    if ($avatarUrl !== '' && !filter_var($avatarUrl, FILTER_VALIDATE_URL) && !str_starts_with($avatarUrl, 'assets/')) {
        flash('Informe uma URL valida para a foto ou envie um arquivo.', 'error');
        redirect(url('profile'));
    }

    if ($password !== '' && (strlen($password) < 6 || $password !== $passwordConfirm)) {
        flash('A nova senha deve ter no minimo 6 caracteres e confirmar igual.', 'error');
        redirect(url('profile'));
    }

    foreach (db()['users'] ?? [] as $candidate) {
        if (($candidate['id'] ?? '') === $userId) {
            continue;
        }

        if (strtolower((string) ($candidate['email'] ?? '')) === $email) {
            flash('Ja existe outro usuario com esse email.', 'error');
            redirect(url('profile'));
        }

        if (strtolower((string) ($candidate['username'] ?? '')) === $username) {
            flash('Ja existe outro usuario com esse username.', 'error');
            redirect(url('profile'));
        }
    }

    $uploadedAvatar = uploaded_profile_avatar_path($userId);
    $finalAvatar = $uploadedAvatar ?? $avatarUrl;

    db_mutate(static function (array &$database) use ($userId, $name, $email, $username, $finalAvatar, $password): void {
        foreach ($database['users'] as &$row) {
            if (($row['id'] ?? '') !== $userId) {
                continue;
            }

            $row['name'] = $name;
            $row['email'] = $email;
            $row['username'] = $username;
            $row['avatar_url'] = $finalAvatar;

            if ($password !== '') {
                $row['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            }
            break;
        }
    });

    flash('Perfil atualizado.');
    redirect(url('profile'));
}

function action_mark_notifications_seen(): never
{
    require_login();
    $user = current_user();
    $userId = (string) ($user['id'] ?? '');
    $ids = array_values(array_filter(array_map(
        static fn (array $note): string => (string) ($note['id'] ?? ''),
        notifications_for_user($user)
    )));

    db_mutate(static function (array &$database) use ($userId, $ids): void {
        foreach ($database['users'] as &$row) {
            if (($row['id'] ?? '') !== $userId) {
                continue;
            }

            $row['seen_notifications'] = array_values(array_unique(array_merge($row['seen_notifications'] ?? [], $ids)));
            break;
        }
    });

    json_response(['ok' => true, 'unseen' => 0]);
}

function action_checkin(): never
{
    require_login();
    $user = current_user();
    $settings = reward_settings();
    if (!$settings['enabled']) {
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => 'Recompensas desativadas no momento.'], 422);
        }

        flash('Recompensas desativadas no momento.', 'warning');
        redirect(url('rewards'));
    }

    $checkinDays = $settings['checkin_days'];
    $already = false;
    $reward = 0;
    $streak = 0;
    $coins = (int) ($user['coins'] ?? 0);

    db_mutate(static function (array &$database) use ($user, $checkinDays, &$already, &$reward, &$streak, &$coins): void {
        foreach ($database['users'] as &$row) {
            if (($row['id'] ?? '') !== ($user['id'] ?? '')) {
                continue;
            }

            if (($row['last_checkin'] ?? '') === today()) {
                $already = true;
                $streak = user_checkin_streak($row);
                $coins = (int) ($row['coins'] ?? 0);
                break;
            }

            $lastCheckin = (string) ($row['last_checkin'] ?? '');
            $currentStreak = max(0, min(7, (int) ($row['checkin_streak'] ?? 0)));
            $yesterday = date('Y-m-d', strtotime('-1 day'));
            $streak = $lastCheckin === $yesterday && $currentStreak > 0 && $currentStreak < 7
                ? $currentStreak + 1
                : 1;
            $reward = (int) ($checkinDays[$streak - 1] ?? $checkinDays[0] ?? 0);
            $row['last_checkin'] = today();
            $row['coins'] = (int) ($row['coins'] ?? 0) + $reward;
            $row['checkin_streak'] = $streak;
            $coins = (int) $row['coins'];
            break;
        }
    });

    if (wants_json_response()) {
        json_response([
            'ok' => true,
            'already' => $already,
            'message' => $already ? 'Check-in de hoje ja foi coletado.' : 'Check-in coletado. Coins adicionados!',
            'coins' => $coins,
            'reward' => $reward,
            'streak' => $streak,
        ]);
    }

    flash($already ? 'Check-in de hoje já foi coletado.' : 'Check-in coletado. Coins adicionados!');
    redirect(url('rewards'));
}

function action_claim_mission(): never
{
    require_login();
    $user = current_user();
    $settings = reward_settings();
    if (!$settings['enabled']) {
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => 'Recompensas desativadas no momento.'], 422);
        }

        flash('Recompensas desativadas no momento.', 'warning');
        redirect(url('rewards'));
    }

    $missionId = (string) ($_POST['mission_id'] ?? '');
    $mission = null;

    foreach ($settings['missions'] as $candidate) {
        if (($candidate['id'] ?? '') === $missionId && (bool) ($candidate['active'] ?? true)) {
            $mission = $candidate;
            break;
        }
    }

    if (!$mission) {
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => 'Missao nao encontrada.'], 404);
        }

        flash('Missao nao encontrada.', 'error');
        redirect(url('rewards'));
    }

    if (user_completed_mission_today($user, $missionId)) {
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => 'Essa missao ja foi coletada hoje.'], 409);
        }

        flash('Essa missao ja foi coletada hoje.', 'warning');
        redirect(url('rewards'));
    }

    if (!mission_requirement_met($user, $missionId)) {
        $message = match ($missionId) {
            'watch_ep' => 'Assista um episodio antes de coletar essa missao.',
            'favorite' => 'Salve um drama antes de coletar essa missao.',
            'premium_week' => 'Ative o Premium antes de concluir essa missao.',
            default => 'Complete a missao antes de coletar.',
        };
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => $message], 422);
        }

        flash($message, 'warning');
        redirect(url('rewards'));
    }

    $reward = max(0, (int) ($mission['coins'] ?? 0));
    $claimKey = mission_claim_key($missionId);
    $userId = (string) ($user['id'] ?? '');

    $coins = (int) ($user['coins'] ?? 0);
    db_mutate(static function (array &$database) use ($userId, $reward, $claimKey, &$coins): void {
        foreach ($database['users'] as &$row) {
            if (($row['id'] ?? '') !== $userId) {
                continue;
            }

            $row['completed_missions'] = array_values(array_unique(array_merge($row['completed_missions'] ?? [], [$claimKey])));
            $row['coins'] = (int) ($row['coins'] ?? 0) + $reward;
            $coins = (int) $row['coins'];
            break;
        }
    });

    if (wants_json_response()) {
        json_response([
            'ok' => true,
            'message' => $reward > 0 ? 'Missao coletada. Coins adicionados!' : 'Missao concluida.',
            'mission_id' => $missionId,
            'coins' => $coins,
            'reward' => $reward,
        ]);
    }

    flash($reward > 0 ? 'Missao coletada. Coins adicionados!' : 'Missao concluida.');
    redirect(url('rewards'));
}

function action_redeem_reward(): never
{
    require_login();
    $shopId = (string) ($_POST['shop_id'] ?? '');
    $settings = reward_settings();
    if (!$settings['enabled']) {
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => 'Recompensas desativadas no momento.'], 422);
        }

        flash('Recompensas desativadas no momento.', 'warning');
        redirect(url('rewards'));
    }

    $shop = $settings['reward_shop'];
    $item = null;
    foreach ($shop as $candidate) {
        if (($candidate['id'] ?? '') === $shopId && (bool) ($candidate['active'] ?? true)) {
            $item = $candidate;
            break;
        }
    }

    if (!$item) {
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => 'Recompensa nao encontrada.'], 404);
        }

        flash('Recompensa não encontrada.', 'error');
        redirect(url('rewards'));
    }

    $user = current_user();
    $cost = (int) ($item['cost'] ?? 0);
    if ((int) ($user['coins'] ?? 0) < $cost) {
        if (wants_json_response()) {
            json_response(['ok' => false, 'message' => 'Voce ainda nao tem coins suficientes.'], 422);
        }

        flash('Você ainda não tem coins suficientes.', 'warning');
        redirect(url('rewards'));
    }

    $coins = (int) ($user['coins'] ?? 0);
    db_mutate(static function (array &$database) use ($user, $cost, &$coins): void {
        foreach ($database['users'] as &$row) {
            if (($row['id'] ?? '') === ($user['id'] ?? '')) {
                $row['coins'] = max(0, (int) ($row['coins'] ?? 0) - $cost);
                $coins = (int) $row['coins'];
                break;
            }
        }
    });
    add_premium_days((string) $user['id'], (int) ($item['days'] ?? 0));

    if (wants_json_response()) {
        $freshUser = db_find_user((string) ($user['id'] ?? '')) ?? $user;
        json_response([
            'ok' => true,
            'message' => 'Troca concluida. Dias VIP adicionados a conta.',
            'coins' => $coins,
            'premium_until' => $freshUser['premium_until'] ?? null,
        ]);
    }

    flash('Troca concluída. Dias VIP adicionados à conta.');
    redirect(url('rewards'));
}

function action_premium_checkout(): never
{
    require_login();
    $user = current_user();
    $planId = (string) ($_POST['plan_id'] ?? '');
    $plan = db_plan($planId);
    if (!$plan || !($plan['active'] ?? true)) {
        flash('Plano não encontrado.', 'error');
        redirect(url('premium'));
    }

    $checkoutUrl = create_mercado_pago_preference($plan, $user);
    if ($checkoutUrl) {
        redirect($checkoutUrl);
    }

    flash('Configure o Mercado Pago no admin para ativar o checkout.', 'warning');
    redirect(url('premium'));
}

function action_payment_return(): never
{
    require_login();

    $paymentId = (string) ($_GET['payment_id'] ?? $_GET['collection_id'] ?? '');
    if ($paymentId === '' || $paymentId === 'null') {
        flash('Pagamento retornou sem identificador do Mercado Pago.', 'warning');
        redirect(url('premium'));
    }

    $result = sync_mercado_pago_payment($paymentId, 'return');
    flash((string) $result['message'], ($result['approved'] ?? false) ? 'success' : 'warning');
    redirect(url('profile'));
}

function action_mercado_pago_webhook(): never
{
    $settings = mercado_pago_settings();
    $expectedSecret = (string) ($settings['webhook_secret'] ?? '');
    if ($expectedSecret !== '' && $expectedSecret !== 'change-me' && !hash_equals($expectedSecret, (string) ($_GET['secret'] ?? ''))) {
        json_response(['ok' => false], 403);
    }

    $raw = file_get_contents('php://input');
    $body = json_decode((string) $raw, true);
    if (!is_array($body)) {
        $body = [];
    }

    $type = (string) ($_GET['type'] ?? $_GET['topic'] ?? $body['type'] ?? $body['topic'] ?? '');
    $paymentId = (string) (
        $_GET['id']
        ?? $_GET['data_id']
        ?? ($body['data']['id'] ?? null)
        ?? ($body['resource'] ?? '')
    );

    if ($type !== '' && !str_contains($type, 'payment')) {
        json_response(['ok' => true, 'ignored' => true]);
    }

    $paymentId = basename($paymentId);
    if ($paymentId === '') {
        json_response(['ok' => false, 'message' => 'missing payment id'], 422);
    }

    $result = sync_mercado_pago_payment($paymentId, 'webhook');
    json_response($result, $result['ok'] ? 200 : 422);
}

function action_progress(): never
{
    if (!is_logged_in()) {
        json_response(['ok' => false], 401);
    }

    $raw = file_get_contents('php://input');
    $input = json_decode((string) $raw, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $token = $input['_csrf'] ?? '';
    if (!hash_equals(csrf_token(), (string) $token)) {
        json_response(['ok' => false], 419);
    }

    $episodeId = (string) ($input['episode_id'] ?? '');
    $dramaId = (string) ($input['drama_id'] ?? '');
    $seconds = max(0, (int) ($input['seconds'] ?? 0));
    $duration = max(0, (int) ($input['duration'] ?? 0));
    $watchDelta = clamp_int($input['watch_delta'] ?? 0, 0, 30);
    $user = current_user();
    $shouldTrackView = false;
    $bonusRemainingSeconds = install_bonus_remaining_seconds($user);
    $bonusExpired = false;

    db_mutate(static function (array &$database) use ($user, $episodeId, $dramaId, $seconds, $duration, $watchDelta, &$shouldTrackView, &$bonusRemainingSeconds, &$bonusExpired): void {
        $requiresBonusConsumption = false;
        foreach ($database['dramas'] ?? [] as $drama) {
            foreach ($drama['episodes'] ?? [] as $episode) {
                if (($episode['id'] ?? '') === $episodeId) {
                    $requiresBonusConsumption = !((bool) ($episode['is_free'] ?? false));
                    break 2;
                }
            }
        }

        foreach ($database['users'] as &$row) {
            if (($row['id'] ?? '') !== ($user['id'] ?? '')) {
                continue;
            }

            $previousProgress = $row['progress'][$episodeId] ?? null;
            $previousUpdate = strtotime((string) ($previousProgress['updated_at'] ?? '')) ?: 0;
            $shouldTrackView = $previousProgress === null || (time() - $previousUpdate) > 1800;
            $row['progress'][$episodeId] = [
                'drama_id' => $dramaId,
                'seconds' => $seconds,
                'duration' => $duration,
                'updated_at' => now_iso(),
            ];

            if ($watchDelta > 0 && $requiresBonusConsumption && !user_is_premium($row)) {
                $total = install_bonus_total_seconds($row);
                if ($total > 0) {
                    $used = min($total, install_bonus_used_seconds($row) + $watchDelta);
                    $row['install_bonus_total_seconds'] = $total;
                    $row['install_bonus_used_seconds'] = $used;
                    $bonusRemainingSeconds = max(0, $total - $used);
                    $bonusExpired = $bonusRemainingSeconds <= 0;
                }
            }
            break;
        }
        unset($row);

        if (!$shouldTrackView) {
            return;
        }

        foreach ($database['dramas'] as &$drama) {
            if (($drama['id'] ?? '') !== $dramaId) {
                continue;
            }

            $drama['views'] = (int) ($drama['views'] ?? 0) + 1;
            foreach ($drama['episodes'] as &$episode) {
                if (($episode['id'] ?? '') === $episodeId) {
                    $episode['views'] = (int) ($episode['views'] ?? 0) + 1;
                    break;
                }
            }
            break;
        }

        $database['analytics_events'][] = [
            'id' => db_next_id('event'),
            'type' => 'watch',
            'drama_id' => $dramaId,
            'episode_id' => $episodeId,
            'user_id' => (string) ($user['id'] ?? ''),
            'created_at' => now_iso(),
        ];
    });

    json_response([
        'ok' => true,
        'bonus_remaining_seconds' => $bonusRemainingSeconds,
        'bonus_expired' => $bonusExpired,
    ]);
}

function action_admin_save_drama(): never
{
    require_admin();
    $bannerLimit = banner_drama_limit();
    $id = trim((string) ($_POST['id'] ?? ''));
    $isNew = $id === '';
    $id = $isNew ? 'drama-' . slugify((string) $_POST['title']) : $id;
    $coverUrl = trim((string) ($_POST['cover_url'] ?? ''));
    $backdropUrl = trim((string) ($_POST['backdrop_url'] ?? ''));
    $videoUrl = trim((string) ($_POST['video_url'] ?? ''));
    $subtitleUrl = trim((string) ($_POST['subtitle_url'] ?? ''));

    try {
        $uploadedCover = save_uploaded_image('cover_file');
        $uploadedBackdrop = save_uploaded_image('backdrop_file');
        $uploadedVideo = save_uploaded_drama_video();
        $uploadedSubtitle = save_uploaded_drama_subtitle();
    } catch (RuntimeException $exception) {
        flash($exception->getMessage(), 'error');
        redirect(url('admin', ['tab' => 'dramas', 'edit' => $id]));
    }

    if ($uploadedCover !== '') {
        $coverUrl = $uploadedCover;
    }

    if ($uploadedBackdrop !== '') {
        $backdropUrl = $uploadedBackdrop;
    }

    if ($uploadedVideo !== '') {
        $videoUrl = $uploadedVideo;
    }

    if ($uploadedSubtitle !== '') {
        $subtitleUrl = $uploadedSubtitle;
    }

    $payload = [
        'id' => $id,
        'slug' => slugify((string) ($_POST['title'] ?? 'drama')),
        'title' => trim((string) ($_POST['title'] ?? '')),
        'subtitle' => trim((string) ($_POST['subtitle'] ?? '')),
        'description' => trim((string) ($_POST['description'] ?? '')),
        'category' => trim((string) ($_POST['category'] ?? 'Drama')),
        'tags' => normalize_tags((string) ($_POST['tags'] ?? '')),
        'age_rating' => trim((string) ($_POST['age_rating'] ?? '12+')),
        'duration_text' => trim((string) ($_POST['duration_text'] ?? '10 min/ep')),
        'cover_url' => $coverUrl,
        'backdrop_url' => $backdropUrl,
        'video_url' => $videoUrl,
        'subtitle_url' => $subtitleUrl,
        'media_type' => 'video',
        'featured' => bool_from_post('featured'),
        'published' => bool_from_post('published'),
        'vip' => true,
        'views' => max(0, (int) ($_POST['views'] ?? 0)),
        'likes' => max(0, (int) ($_POST['likes'] ?? 0)),
    ];

    if ($payload['title'] === '') {
        flash('Informe o título do drama.', 'error');
        redirect(url('admin', ['tab' => 'dramas']));
    }

    if (!$payload['published']) {
        $payload['featured'] = false;
    }

    if ($payload['featured']) {
        $otherFeaturedCount = count(array_filter(db()['dramas'] ?? [], static function (array $drama) use ($id): bool {
            return ($drama['id'] ?? '') !== $id
                && (bool) ($drama['published'] ?? false)
                && (bool) ($drama['featured'] ?? false);
        }));

        if ($otherFeaturedCount >= $bannerLimit) {
            flash('O banner aceita no maximo ' . $bannerLimit . ' dramas. Remova um destaque antes de adicionar outro.', 'error');
            redirect(url('admin', ['tab' => 'dramas', 'edit' => $id]));
        }
    }

    db_mutate(static function (array &$database) use ($payload, $id, $isNew): void {
        foreach ($database['dramas'] as &$drama) {
            if (($drama['id'] ?? '') === $id) {
                $drama = array_merge($drama, $payload);
                $drama = sync_full_drama_episode($drama);
                return;
            }
        }

        $payload['created_at'] = now_iso();
        $payload['episodes'] = [];
        $database['dramas'][] = sync_full_drama_episode($payload);
    });

    flash($isNew ? 'Drama cadastrado.' : 'Drama atualizado.');
    redirect(url('admin', ['tab' => 'dramas', 'drama_id' => $id]));
}

function action_admin_save_banner_dramas(): never
{
    require_admin();
    $bannerLimit = banner_drama_limit();
    $selectedIds = array_values(array_unique(array_filter(array_map(
        static fn (mixed $id): string => (string) $id,
        (array) ($_POST['banner_dramas'] ?? [])
    ))));

    if (count($selectedIds) > $bannerLimit) {
        flash('Selecione no maximo ' . $bannerLimit . ' dramas para o banner.', 'error');
        redirect(url('admin', ['tab' => 'dramas']));
    }

    $publishedLookup = [];
    foreach (db()['dramas'] ?? [] as $drama) {
        $id = (string) ($drama['id'] ?? '');
        if ($id !== '' && (bool) ($drama['published'] ?? false)) {
            $publishedLookup[$id] = true;
        }
    }

    $hasUnpublishedSelection = count(array_filter(
        $selectedIds,
        static fn (string $id): bool => !isset($publishedLookup[$id])
    )) > 0;

    if ($hasUnpublishedSelection) {
        flash('Somente dramas publicados podem entrar no banner da home.', 'error');
        redirect(url('admin', ['tab' => 'dramas']));
    }

    $selectedLookup = array_fill_keys($selectedIds, true);

    db_mutate(static function (array &$database) use ($selectedLookup): void {
        foreach ($database['dramas'] as &$drama) {
            $id = (string) ($drama['id'] ?? '');
            $drama['featured'] = $id !== '' && isset($selectedLookup[$id]);
        }
        unset($drama);
    });

    flash('Banner atualizado.');
    redirect(url('admin', ['tab' => 'dramas']));
}

function action_admin_delete_drama(): never
{
    require_admin();
    $id = (string) ($_POST['id'] ?? '');
    db_mutate(static function (array &$database) use ($id): void {
        $database['dramas'] = array_values(array_filter(
            $database['dramas'],
            static fn (array $drama): bool => ($drama['id'] ?? '') !== $id
        ));
    });

    flash('Drama removido.');
    redirect(url('admin', ['tab' => 'dramas']));
}

function save_uploaded_episode_video(): string
{
    if (!isset($_FILES['video_file']) || ($_FILES['video_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }

    if (($_FILES['video_file']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Falha no upload do video.');
    }

    $extension = strtolower(pathinfo((string) ($_FILES['video_file']['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, ['mp4', 'webm', 'ogg', 'mov', 'm4v'], true)) {
        throw new RuntimeException('Formato de video nao permitido.');
    }

    $uploadDir = base_path('storage/uploads/videos');
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $fileName = 'episode-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
    $target = $uploadDir . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file((string) ($_FILES['video_file']['tmp_name'] ?? ''), $target)) {
        throw new RuntimeException('Nao foi possivel salvar o video enviado.');
    }

    return 'storage/uploads/videos/' . $fileName;
}

function action_admin_save_episode(): never
{
    require_admin();
    $dramaId = (string) ($_POST['drama_id'] ?? '');
    $episodeId = (string) ($_POST['episode_id'] ?? '');
    $number = max(1, (int) ($_POST['number'] ?? 1));
    $mediaType = in_array((string) ($_POST['media_type'] ?? 'video'), ['video', 'embed'], true) ? (string) $_POST['media_type'] : 'video';
    $videoUrl = trim((string) ($_POST['video_url'] ?? ''));
    $embedUrl = normalize_embed_url((string) ($_POST['embed_url'] ?? ''));
    $subtitleUrl = trim((string) ($_POST['subtitle_url'] ?? ''));

    try {
        $uploadedVideoUrl = save_uploaded_episode_video();
        $uploadedSubtitleUrl = save_uploaded_subtitle('subtitle_file');
    } catch (RuntimeException $exception) {
        flash($exception->getMessage(), 'error');
        redirect(url('admin', ['tab' => 'dramas', 'drama_id' => $dramaId, 'modal' => 'episode']));
    }

    if ($uploadedVideoUrl !== '') {
        $videoUrl = $uploadedVideoUrl;
        $mediaType = 'video';
    }

    if ($uploadedSubtitleUrl !== '') {
        $subtitleUrl = $uploadedSubtitleUrl;
    }

    $payload = [
        'id' => $episodeId !== '' ? $episodeId : 'ep-' . slugify($dramaId . '-' . $number . '-' . (string) ($_POST['title'] ?? 'episodio')),
        'number' => $number,
        'title' => trim((string) ($_POST['title'] ?? '')),
        'description' => trim((string) ($_POST['description'] ?? '')),
        'media_type' => $mediaType,
        'video_url' => $videoUrl,
        'embed_url' => $embedUrl,
        'subtitle_url' => $subtitleUrl,
        'duration' => trim((string) ($_POST['duration'] ?? '')),
        'is_free' => bool_from_post('is_free'),
        'published' => bool_from_post('published'),
    ];

    if (isset($_POST['likes'])) {
        $payload['likes'] = max(0, (int) $_POST['likes']);
    }

    if ($payload['title'] === '' || ($mediaType === 'video' && $payload['video_url'] === '') || ($mediaType === 'embed' && $payload['embed_url'] === '')) {
        flash('Informe titulo e uma midia valida para o episodio.', 'error');
        redirect(url('admin', ['tab' => 'dramas', 'drama_id' => $dramaId, 'modal' => 'episode']));
    }

    if (false && ($payload['title'] === '' || $payload['video_url'] === '')) {
        flash('Informe título e URL do vídeo.', 'error');
        redirect(url('admin', ['tab' => 'dramas', 'drama_id' => $dramaId, 'modal' => 'episode']));
    }

    db_mutate(static function (array &$database) use ($dramaId, $episodeId, $payload): void {
        foreach ($database['dramas'] as &$drama) {
            if (($drama['id'] ?? '') !== $dramaId) {
                continue;
            }

            foreach ($drama['episodes'] as &$episode) {
                if (($episode['id'] ?? '') === $episodeId) {
                    $episode = array_merge($episode, $payload);
                    usort($drama['episodes'], static fn (array $a, array $b): int => ((int) $a['number']) <=> ((int) $b['number']));
                    return;
                }
            }

            $payload['likes'] ??= 0;
            $drama['episodes'][] = $payload;
            usort($drama['episodes'], static fn (array $a, array $b): int => ((int) $a['number']) <=> ((int) $b['number']));
            return;
        }
    });

    flash('Episódio salvo.');
    redirect(url('admin', ['tab' => 'dramas', 'drama_id' => $dramaId]));
}

function action_admin_delete_episode(): never
{
    require_admin();
    $dramaId = (string) ($_POST['drama_id'] ?? '');
    $episodeId = (string) ($_POST['episode_id'] ?? '');
    db_mutate(static function (array &$database) use ($dramaId, $episodeId): void {
        foreach ($database['dramas'] as &$drama) {
            if (($drama['id'] ?? '') !== $dramaId) {
                continue;
            }

            $drama['episodes'] = array_values(array_filter(
                $drama['episodes'] ?? [],
                static fn (array $episode): bool => ($episode['id'] ?? '') !== $episodeId
            ));
        }
    });

    flash('Episódio removido.');
    redirect(url('admin', ['tab' => 'dramas', 'drama_id' => $dramaId]));
}

function action_admin_save_user(): never
{
    require_admin();
    $id = (string) ($_POST['id'] ?? '');
    $current = current_user();
    $isNew = $id === '';
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $role = (string) ($_POST['role'] ?? 'user');
    $premiumUntil = trim((string) ($_POST['premium_until'] ?? '')) ?: null;
    $coins = array_key_exists('coins', $_POST) ? max(0, (int) $_POST['coins']) : null;

    if ($isNew) {
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            flash('Preencha nome, email valido e senha com no minimo 6 caracteres.', 'error');
            redirect(url('admin', ['tab' => 'users', 'modal' => 'user']));
        }

        if (db_find_user_by_email($email)) {
            flash('Ja existe uma conta com esse email.', 'error');
            redirect(url('admin', ['tab' => 'users', 'modal' => 'user']));
        }

        db_mutate(static function (array &$database) use ($name, $email, $password, $role, $premiumUntil, $coins): void {
            $database['users'][] = [
                'id' => db_next_id('user'),
                'name' => $name,
                'username' => slugify($name),
                'avatar_url' => '',
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role === 'admin' ? 'admin' : 'user',
                'coins' => $coins ?? 0,
                'premium_until' => $premiumUntil,
                'favorites' => [],
                'liked_dramas' => [],
                'liked_episodes' => [],
                'seen_notifications' => [],
                'completed_missions' => [],
                'progress' => [],
                'last_checkin' => null,
                'checkin_streak' => 0,
                'created_at' => now_iso(),
            ];
        });

        flash('Usuario cadastrado.');
        redirect(url('admin', ['tab' => 'users']));
    }

    db_mutate(static function (array &$database) use ($id, $current, $name, $email, $coins, $role, $premiumUntil, $password): void {
        foreach ($database['users'] as &$user) {
            if (($user['id'] ?? '') !== $id) {
                continue;
            }

            $user['name'] = $name !== '' ? $name : (string) $user['name'];
            $user['email'] = $email !== '' ? $email : strtolower((string) $user['email']);
            if ($coins !== null) {
                $user['coins'] = $coins;
            }
            $user['role'] = (($current['id'] ?? '') === $id) ? 'admin' : ($role === 'admin' ? 'admin' : 'user');
            $user['premium_until'] = $premiumUntil;

            if ($password !== '') {
                $user['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            }
            break;
        }
    });

    flash('Usuário atualizado.');
    redirect(url('admin', ['tab' => 'users']));
}

function admin_decimal_value(string $key): float
{
    $value = trim((string) ($_POST[$key] ?? '0'));
    $value = str_replace(['R$', ' '], '', $value);
    if (str_contains($value, ',')) {
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
    }

    return round(max(0, (float) $value), 2);
}

function action_admin_save_plan(): never
{
    require_admin();

    $id = trim((string) ($_POST['id'] ?? ''));
    $isNew = $id === '';
    $title = trim((string) ($_POST['title'] ?? ''));
    $id = $isNew ? slugify($title !== '' ? $title : 'plano') : $id;
    $benefits = array_values(array_filter(array_map(
        static fn (string $benefit): string => trim($benefit),
        preg_split('/\r\n|\r|\n/', (string) ($_POST['benefits'] ?? '')) ?: []
    )));

    if ($title === '') {
        flash('Informe o nome do plano.', 'error');
        redirect(url('admin', ['tab' => 'plans']));
    }

    $payload = [
        'id' => $id,
        'title' => $title,
        'price' => admin_decimal_value('price'),
        'period_days' => max(1, (int) ($_POST['period_days'] ?? 30)),
        'description' => trim((string) ($_POST['description'] ?? '')),
        'checkout_url' => '',
        'benefits' => $benefits,
        'active' => bool_from_post('active'),
    ];

    db_mutate(static function (array &$database) use ($payload, $id): void {
        foreach ($database['plans'] as &$plan) {
            if (($plan['id'] ?? '') === $id) {
                $plan = array_merge($plan, $payload);
                return;
            }
        }

        $database['plans'][] = $payload;
    });

    flash($isNew ? 'Plano cadastrado.' : 'Plano atualizado.');
    redirect(url('admin', ['tab' => 'plans']));
}

function action_admin_delete_plan(): never
{
    require_admin();

    $id = (string) ($_POST['id'] ?? '');
    db_mutate(static function (array &$database) use ($id): void {
        foreach ($database['plans'] as &$plan) {
            if (($plan['id'] ?? '') === $id) {
                $plan['active'] = false;
                break;
            }
        }
    });

    flash('Plano desativado.');
    redirect(url('admin', ['tab' => 'plans']));
}

function action_admin_save_rewards(): never
{
    require_admin();
    $current = reward_settings();
    $enabled = bool_from_post('enabled');
    $checkinDays = [];
    foreach ((array) ($_POST['checkin_days'] ?? []) as $value) {
        $checkinDays[] = max(0, (int) $value);
    }
    $checkinDays = array_slice(array_pad($checkinDays, 7, 0), 0, 7);

    $missionCoins = (array) ($_POST['mission_coins'] ?? []);
    $activeMissions = (array) ($_POST['mission_active'] ?? []);
    $missions = [];
    foreach ($current['missions'] as $mission) {
        $id = (string) ($mission['id'] ?? '');
        if ($id === '') {
            continue;
        }

        $mission['coins'] = max(0, (int) ($missionCoins[$id] ?? $mission['coins'] ?? 0));
        $mission['active'] = isset($activeMissions[$id]);
        $missions[] = $mission;
    }

    $shopCosts = (array) ($_POST['shop_cost'] ?? []);
    $activeShopItems = (array) ($_POST['shop_active'] ?? []);
    $shop = [];
    foreach ($current['reward_shop'] as $item) {
        $id = (string) ($item['id'] ?? '');
        if ($id === '') {
            continue;
        }

        $item['cost'] = max(0, (int) ($shopCosts[$id] ?? $item['cost'] ?? 0));
        $item['active'] = isset($activeShopItems[$id]);
        $shop[] = $item;
    }

    db_mutate(static function (array &$database) use ($enabled, $checkinDays, $missions, $shop): void {
        $database['settings']['rewards'] = [
            'enabled' => $enabled,
            'checkin_days' => $checkinDays,
        ];
        $database['settings']['checkin_reward'] = (int) ($checkinDays[0] ?? 0);
        $database['settings']['missions'] = $missions;
        $database['settings']['reward_shop'] = $shop;
    });

    flash('Recompensas salvas.');
    redirect(url('admin', ['tab' => 'rewards']));
}

function action_admin_save_install_bonus(): never
{
    require_admin();

    $enabled = bool_from_post('enabled');
    $minutes = clamp_int($_POST['minutes'] ?? 20, 1, 1440);

    db_mutate(static function (array &$database) use ($enabled, $minutes): void {
        $database['settings']['install_bonus'] = [
            'enabled' => $enabled,
            'minutes' => $minutes,
        ];
    });

    flash('Bonus de instalacao salvo.');
    redirect(url('admin', ['tab' => 'config']));
}

function action_admin_save_gateway(): never
{
    require_admin();

    $enabled = bool_from_post('enabled');
    $publicKey = trim((string) ($_POST['public_key'] ?? ''));
    $accessToken = trim((string) ($_POST['access_token'] ?? ''));
    $webhookSecret = trim((string) ($_POST['webhook_secret'] ?? ''));
    $appUrl = rtrim(trim((string) ($_POST['app_url'] ?? '')), '/');
    $sandbox = bool_from_post('sandbox');

    $current = mercado_pago_settings();
    $finalAccessToken = $accessToken !== '' ? $accessToken : (string) ($current['access_token'] ?? '');
    $finalWebhookSecret = $webhookSecret !== '' ? $webhookSecret : (string) ($current['webhook_secret'] ?? '');

    if ($enabled && ($finalAccessToken === '' || $finalAccessToken === 'TEST-CHANGE-ME' || $appUrl === '')) {
        flash('Informe Access Token valido e APP URL para ativar o Mercado Pago.', 'error');
        redirect(url('admin', ['tab' => 'config']));
    }

    db_mutate(static function (array &$database) use ($enabled, $publicKey, $finalAccessToken, $finalWebhookSecret, $appUrl, $sandbox): void {
        $database['settings']['mercado_pago'] = [
            'enabled' => $enabled,
            'public_key' => $publicKey,
            'access_token' => $finalAccessToken,
            'webhook_secret' => $finalWebhookSecret,
            'app_url' => $appUrl,
            'sandbox' => $sandbox,
        ];
    });

    flash('Gateway Mercado Pago salvo.');
    redirect(url('admin', ['tab' => 'config']));
}

function action_admin_save_smtp(): never
{
    require_admin();

    $enabled = bool_from_post('enabled');
    $host = trim((string) ($_POST['host'] ?? ''));
    $port = max(1, min(65535, (int) ($_POST['port'] ?? 587)));
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $encryption = strtolower(trim((string) ($_POST['encryption'] ?? 'tls')));
    $fromEmail = strtolower(trim((string) ($_POST['from_email'] ?? '')));
    $fromName = trim((string) ($_POST['from_name'] ?? '')) ?: app_name();

    if (!in_array($encryption, ['none', 'tls', 'ssl'], true)) {
        $encryption = 'tls';
    }

    if ($enabled && ($host === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL))) {
        flash('Informe servidor SMTP e email de remetente valido para ativar o envio.', 'error');
        redirect(url('admin', ['tab' => 'config']));
    }

    db_mutate(static function (array &$database) use ($enabled, $host, $port, $username, $password, $encryption, $fromEmail, $fromName): void {
        $currentPassword = (string) ($database['settings']['smtp']['password'] ?? '');
        $database['settings']['smtp'] = [
            'enabled' => $enabled,
            'host' => $host,
            'port' => $port,
            'username' => $username,
            'password' => $password !== '' ? $password : $currentPassword,
            'encryption' => $encryption,
            'from_email' => $fromEmail,
            'from_name' => $fromName,
        ];
    });

    flash('Configuracao SMTP salva.');
    redirect(url('admin', ['tab' => 'config']));
}

function action_admin_save_pixel(): never
{
    require_admin();

    $enabled = bool_from_post('enabled');
    $metaPixelId = trim((string) ($_POST['meta_pixel_id'] ?? ''));
    $tiktokPixelId = trim((string) ($_POST['tiktok_pixel_id'] ?? ''));
    $googleTagId = trim((string) ($_POST['google_tag_id'] ?? ''));

    db_mutate(static function (array &$database) use ($enabled, $metaPixelId, $tiktokPixelId, $googleTagId): void {
        $database['settings']['pixel'] = [
            'enabled' => $enabled,
            'meta_pixel_id' => $metaPixelId,
            'tiktok_pixel_id' => $tiktokPixelId,
            'google_tag_id' => $googleTagId,
        ];
    });

    flash('Pixels salvos.');
    redirect(url('admin', ['tab' => 'config']));
}

function action_admin_save_scripts(): never
{
    require_admin();
    $head = (string) ($_POST['head'] ?? '');
    $bodyStart = (string) ($_POST['body_start'] ?? '');
    $bodyEnd = (string) ($_POST['body_end'] ?? '');

    db_mutate(static function (array &$database) use ($head, $bodyStart, $bodyEnd): void {
        $database['settings']['custom_scripts'] = [
            'head' => $head,
            'body_start' => $bodyStart,
            'body_end' => $bodyEnd,
        ];
    });

    flash('Scripts salvos.');
    redirect(url('admin', ['tab' => 'config']));
}

function action_admin_save_ads(): never
{
    require_admin();
    $type = in_array((string) ($_POST['type'] ?? 'html'), ['html', 'video', 'image'], true) ? (string) $_POST['type'] : 'html';
    $durationPreset = in_array((string) ($_POST['duration_preset'] ?? '5'), ['5', '15', 'custom'], true) ? (string) $_POST['duration_preset'] : '5';
    $durationCustom = clamp_int((int) ($_POST['duration_custom'] ?? 5), 1, 300);
    $enabled = bool_from_post('enabled');
    $html = (string) ($_POST['html'] ?? '');
    $mediaUrl = trim((string) ($_POST['media_url'] ?? ''));

    try {
        $uploadedMedia = save_uploaded_ad_media();
    } catch (RuntimeException $exception) {
        flash($exception->getMessage(), 'error');
        redirect(url('admin', ['tab' => 'config']));
    }

    if ($uploadedMedia !== '') {
        $mediaUrl = $uploadedMedia;
    }

    db_mutate(static function (array &$database) use ($enabled, $type, $html, $mediaUrl, $durationPreset, $durationCustom): void {
        $database['settings']['ads'] = [
            'enabled' => $enabled,
            'type' => $type,
            'html' => $html,
            'media_url' => $mediaUrl,
            'duration_preset' => $durationPreset,
            'duration_custom' => $durationCustom,
        ];
    });

    flash('Anuncios salvos.');
    redirect(url('admin', ['tab' => 'config']));
}

function action_admin_send_notification(): never
{
    require_admin();
    $title = trim((string) ($_POST['title'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));
    $target = trim((string) ($_POST['target'] ?? 'all')) ?: 'all';

    if ($title === '' || $message === '') {
        flash('Preencha título e mensagem.', 'error');
        redirect(url('admin', ['tab' => 'notifications']));
    }

    db_mutate(static function (array &$database) use ($title, $message, $target): void {
        $database['notifications'][] = [
            'id' => db_next_id('note'),
            'target' => $target,
            'title' => $title,
            'message' => $message,
            'created_at' => now_iso(),
        ];
    });

    flash('Notificação enviada.');
    redirect(url('admin', ['tab' => 'notifications']));
}
