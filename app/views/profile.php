<?php

$user = current_user();
$favoriteDramas = array_values(array_filter(db()['dramas'] ?? [], static fn (array $drama): bool => in_array($drama['id'], $user['favorites'] ?? [], true)));
$likedDramas = array_values(array_filter(db()['dramas'] ?? [], static fn (array $drama): bool => in_array($drama['id'], $user['liked_dramas'] ?? [], true)));
$likedEpisodes = [];
$continueItems = continue_items_for_user($user);
foreach (($user['liked_episodes'] ?? []) as $episodeId) {
    $found = db_find_episode((string) $episodeId);
    if ($found) {
        $likedEpisodes[] = $found;
    }
}
$avatarUrl = user_avatar_url($user);
$username = (string) ($user['username'] ?? slugify((string) ($user['name'] ?? 'usuario')));
$premiumActive = user_is_premium($user);
$bonusRemainingSeconds = (!$premiumActive && !is_admin($user)) ? install_bonus_remaining_seconds($user) : 0;
$bonusActive = $bonusRemainingSeconds > 0;
?>

<section class="profile-hero">
    <div class="profile-avatar">
        <?php if ($avatarUrl !== ''): ?>
            <img src="<?= e($avatarUrl) ?>" alt="<?= e($user['name'] ?? 'Perfil') ?>">
        <?php else: ?>
            <?= e(user_initial($user)) ?>
        <?php endif; ?>
    </div>
    <div>
        <h1><?= e($user['name'] ?? '') ?></h1>
        <p><?= e($user['email'] ?? '') ?> @<?= e($username) ?></p>
        <div class="meta-row">
            <?php if (false): // Saldo de moedas oculto temporariamente. ?>
                <span><?= coin_amount((int) ($user['coins'] ?? 0), 'coin-amount compact') ?></span>
            <?php endif; ?>
            <span><?= is_admin($user) ? 'Admin' : ($premiumActive ? 'VIP' : ($bonusActive ? 'Bonus VIP' : 'Free')) ?></span>
            <span data-premium-until-label><?= $premiumActive ? 'VIP ate ' . e(format_premium_until($user)) : ($bonusActive ? 'Bonus VIP: ' . e(format_install_bonus_remaining($user)) : 'VIP nao ativo') ?></span>
        </div>
    </div>
    <form class="profile-logout-form" method="post" action="<?= e(action_url('logout')) ?>">
        <?= csrf_field() ?>
        <button class="btn soft compact profile-logout-button" type="submit">Sair</button>
    </form>
</section>

<details class="content-section profile-data-expander">
    <summary>
        <div>
            <h2>Dados do perfil</h2>
            <span><?= $premiumActive ? 'Premium' : 'Free' ?></span>
        </div>
    </summary>
    <form class="profile-form" method="post" action="<?= e(action_url('update_profile')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="form-grid-2">
            <label>Nome<input name="name" value="<?= e($user['name'] ?? '') ?>" required></label>
            <label>Username<input name="username" value="<?= e($username) ?>" minlength="3" maxlength="32" required></label>
            <label>Email<input type="email" name="email" value="<?= e($user['email'] ?? '') ?>" required></label>
            <label>Status premium<input value="<?= $premiumActive ? 'Premium ativo' : 'Conta Free' ?>" readonly></label>
        </div>
        <div class="form-grid-2">
            <label>Nova senha<input type="password" name="password" minlength="6" autocomplete="new-password" placeholder="Deixe vazio para manter"></label>
            <label>Confirmar senha<input type="password" name="password_confirm" minlength="6" autocomplete="new-password"></label>
        </div>
        <div class="form-grid-2">
            <label>Trocar foto<input type="file" name="avatar" accept="image/png,image/jpeg,image/webp,image/gif"></label>
            <?php /*
            <label>Foto por URL<input name="avatar_url" value="" placeholder="https://..."></label>
            */ ?>
        </div>
        <button class="btn primary compact" type="submit">Salvar perfil</button>
    </form>
</details>

<section class="content-section">
    <div class="section-title">
        <h2>Continue assistindo</h2>
        <span><?= count($continueItems) ?> em andamento</span>
    </div>
    <?php if (!$continueItems): ?>
        <div class="empty-state compact"><p>Nenhum episodio iniciado ainda.</p></div>
    <?php else: ?>
        <div class="continue-grid">
            <?php foreach (array_slice($continueItems, 0, 6) as $item): ?>
                <?php
                    $progressPercent = 0;
                    if ((int) ($item['progress']['duration'] ?? 0) > 0) {
                        $progressPercent = clamp_int(((int) $item['progress']['seconds'] * 100) / (int) $item['progress']['duration'], 0, 100);
                    }
                ?>
                <a class="continue-card" href="<?= e(url('watch', ['episode' => $item['episode']['id']])) ?>">
                    <img src="<?= e(cover_url($item['drama'])) ?>" alt="">
                    <span><?= e($item['drama']['title']) ?></span>
                    <small>Ep. <?= e($item['episode']['number']) ?> - <?= e($item['episode']['title']) ?></small>
                    <i style="width: <?= $progressPercent ?>%"></i>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="content-section">
    <div class="section-title">
        <h2>Minhas curtidas</h2>
        <span><?= count($likedDramas) + count($likedEpisodes) ?> itens</span>
    </div>
    <?php if (!$likedDramas && !$likedEpisodes): ?>
        <div class="empty-state compact"><p>Nenhuma curtida registrada ainda.</p></div>
    <?php else: ?>
        <div class="poster-row">
            <?php foreach ($likedDramas as $drama): ?>
                <a class="poster-card mini" href="<?= e(url('drama', ['id' => $drama['slug']])) ?>">
                    <img src="<?= e(cover_url($drama)) ?>" alt="<?= e($drama['title']) ?>">
                    <div><b><?= e($drama['title']) ?></b><small>Serie curtida</small></div>
                </a>
            <?php endforeach; ?>
            <?php foreach ($likedEpisodes as $item): ?>
                <a class="poster-card mini" href="<?= e(url('watch', ['episode' => $item['episode']['id']])) ?>">
                    <img src="<?= e(cover_url($item['drama'])) ?>" alt="<?= e($item['drama']['title']) ?>">
                    <div><b><?= e($item['drama']['title']) ?></b><small>Ep. <?= e($item['episode']['number']) ?> curtido</small></div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="content-section">
    <div class="section-title">
        <h2>Favoritos</h2>
        <span><?= count($favoriteDramas) ?> salvos</span>
    </div>
    <?php if (!$favoriteDramas): ?>
        <div class="empty-state compact"><p>Voce ainda nao salvou dramas.</p></div>
    <?php else: ?>
        <div class="poster-row">
            <?php foreach ($favoriteDramas as $drama): ?>
                <a class="poster-card mini" href="<?= e(url('drama', ['id' => $drama['slug']])) ?>">
                    <img src="<?= e(cover_url($drama)) ?>" alt="<?= e($drama['title']) ?>">
                    <div><b><?= e($drama['title']) ?></b><small><?= e($drama['category']) ?></small></div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
