<?php

$found = db_find_episode((string) ($_GET['episode'] ?? ''));
$user = current_user();

if (!$found) {
    http_response_code(404);
    exit('Episodio nao encontrado.');
}

$drama = $found['drama'];
$episode = $found['episode'];
$isPaidPremium = user_is_premium($user);
$bonusRemainingSeconds = (!$isPaidPremium && !($episode['is_free'] ?? false)) ? install_bonus_remaining_seconds($user) : 0;
$usingInstallBonus = $bonusRemainingSeconds > 0;

if (!episode_unlocked($episode, $user)) {
    flash('Seu tempo gratis acabou. Escolha um plano VIP para continuar assistindo.', 'warning');
    redirect(url('premium'));
}

$episodes = array_values(array_filter($drama['episodes'] ?? [], static fn (array $row): bool => (bool) ($row['published'] ?? false)));
$previousEpisode = null;
$nextEpisode = null;
foreach ($episodes as $index => $candidate) {
    if (($candidate['id'] ?? '') === ($episode['id'] ?? '')) {
        $previousEpisode = $episodes[$index - 1] ?? null;
        $nextEpisode = $episodes[$index + 1] ?? null;
        break;
    }
}

$isFullDrama = count($episodes) <= 1;
$watchContextTitle = $isFullDrama ? (string) ($episode['title'] ?? 'Drama completo') : 'Ep. ' . (string) ($episode['number'] ?? 1);
$progress = $user ? ($user['progress'][$episode['id']] ?? null) : null;
$isEpisodeLiked = $user ? user_liked_episode($user, (string) ($episode['id'] ?? '')) : false;
$mediaType = ($episode['media_type'] ?? 'video') === 'embed' ? 'embed' : 'video';
$embedUrl = normalize_embed_url((string) ($episode['embed_url'] ?? ''));
$videoUrl = trim((string) ($episode['video_url'] ?? ''));
$hasVideoPlayer = $mediaType === 'video' && $videoUrl !== '';
$customScripts = array_merge([
    'head' => '',
    'body_start' => '',
    'body_end' => '',
], db()['settings']['custom_scripts'] ?? []);
$adSettings = array_merge([
    'enabled' => false,
    'type' => 'html',
    'html' => '',
    'media_url' => '',
    'duration_preset' => '5',
    'duration_custom' => 5,
], db()['settings']['ads'] ?? []);
$adDuration = ($adSettings['duration_preset'] ?? '5') === 'custom'
    ? clamp_int((int) ($adSettings['duration_custom'] ?? 5), 1, 300)
    : (int) ($adSettings['duration_preset'] ?? 5);
$showAd = (bool) ($adSettings['enabled'] ?? false)
    && in_array((string) ($adSettings['type'] ?? 'html'), ['html', 'video', 'image'], true)
    && (((string) ($adSettings['type'] ?? 'html') === 'html' && trim((string) ($adSettings['html'] ?? '')) !== '') || trim((string) ($adSettings['media_url'] ?? '')) !== '');
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#000000">
    <title><?= e($drama['title']) ?> - <?= e($watchContextTitle) ?> | <?= e(app_name()) ?></title>
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
    <?= $customScripts['head'] ?? '' ?>
</head>
<body class="watch-body">
    <?= $customScripts['body_start'] ?? '' ?>
    <main class="watch-screen controls-visible" data-watch-screen>
        <?php if ($showAd): ?>
            <div class="watch-ad-overlay" data-ad-overlay data-ad-duration="<?= e((string) $adDuration) ?>">
                <div class="watch-ad-card">
                    <span>Anuncio</span>
                    <div class="watch-ad-media">
                        <?php if (($adSettings['type'] ?? 'html') === 'video'): ?>
                            <video src="<?= e($adSettings['media_url']) ?>" autoplay muted playsinline></video>
                        <?php elseif (($adSettings['type'] ?? 'html') === 'image'): ?>
                            <img src="<?= e($adSettings['media_url']) ?>" alt="">
                        <?php else: ?>
                            <?= $adSettings['html'] ?? '' ?>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="btn compact" data-ad-close disabled>Continuar em <?= e((string) $adDuration) ?>s</button>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($hasVideoPlayer): ?>
            <video
                id="episodePlayer"
                class="watch-video"
                src="<?= e($videoUrl) ?>"
                poster="<?= e(backdrop_url($drama)) ?>"
                playsinline
                data-drama-id="<?= e($drama['id']) ?>"
                data-episode-id="<?= e($episode['id']) ?>"
                data-start="<?= e((string) ($progress['seconds'] ?? 0)) ?>"
                data-watch-bonus-active="<?= $usingInstallBonus ? '1' : '0' ?>"
                data-watch-bonus-remaining="<?= e((string) $bonusRemainingSeconds) ?>"
            >
                <?php if (!empty($episode['subtitle_url'])): ?>
                    <track kind="subtitles" srclang="pt-BR" label="Portugues" src="<?= e($episode['subtitle_url']) ?>" default>
                <?php endif; ?>
            </video>
        <?php elseif ($embedUrl !== ''): ?>
            <iframe
                class="watch-video watch-embed"
                src="<?= e($embedUrl) ?>"
                title="<?= e($episode['title'] ?? 'Episodio') ?>"
                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                allowfullscreen
            ></iframe>
        <?php endif; ?>

        <div class="watch-top">
            <a class="watch-circle" href="<?= e(url('drama', ['id' => $drama['slug']])) ?>" aria-label="Voltar">
                <img class="ui-icon" src="<?= e(asset('assets/icons/dramabox/backwhite.png')) ?>" alt="" aria-hidden="true">
            </a>
            <div>
                <span>Assistindo</span>
                <strong><?= e($drama['title']) ?> - <?= e($watchContextTitle) ?></strong>
            </div>
        </div>

        <?php if ($hasVideoPlayer): ?>
            <button type="button" class="watch-play-center" data-play-toggle aria-label="Reproduzir">
                <img class="ui-icon" src="<?= e(asset('assets/icons/dramabox/play.png')) ?>" alt="" aria-hidden="true">
            </button>
        <?php endif; ?>

        <div class="watch-side">
            <?php if ($user): ?>
                <form method="post" action="<?= e(action_url('like')) ?>" data-async-form="like">
                    <?= csrf_field() ?>
                    <input type="hidden" name="type" value="episode">
                    <input type="hidden" name="drama_id" value="<?= e($drama['id']) ?>">
                    <input type="hidden" name="episode_id" value="<?= e($episode['id']) ?>">
                    <button type="submit" class="watch-circle watch-like-button <?= $isEpisodeLiked ? 'active' : '' ?>" title="<?= $isEpisodeLiked ? 'Curtido' : 'Curtir' ?>" aria-label="<?= $isEpisodeLiked ? 'Curtido' : 'Curtir' ?>">
                        <span class="watch-heart-symbol" aria-hidden="true"></span>
                    </button>
                </form>
            <?php endif; ?>
            <button type="button" class="watch-circle" data-share title="Compartilhar" aria-label="Compartilhar">
                <img class="ui-icon" src="<?= e(asset('assets/icons/dramabox/share.png')) ?>" alt="" aria-hidden="true">
            </button>
            <?php if ($previousEpisode): ?>
                <a class="watch-circle previous" href="<?= e(url('watch', ['episode' => $previousEpisode['id']])) ?>" title="Voltar episodio" aria-label="Voltar episodio">
                    <img class="ui-icon flip-x" src="<?= e(asset('assets/icons/dramabox/gowhite.png')) ?>" alt="" aria-hidden="true">
                </a>
            <?php endif; ?>
            <?php if ($nextEpisode): ?>
                <a class="watch-circle next" href="<?= e(url('watch', ['episode' => $nextEpisode['id']])) ?>" title="Avancar episodio" aria-label="Avancar episodio">
                    <img class="ui-icon" src="<?= e(asset('assets/icons/dramabox/gowhite.png')) ?>" alt="" aria-hidden="true">
                </a>
            <?php endif; ?>
        </div>

        <div class="watch-bottom">
            <span><?= e($episode['duration'] ?? '') ?><?= ($episode['is_free'] ?? false) ? ' - gratis' : ' - VIP' ?></span>
            <h1><?= e($episode['title']) ?></h1>
            <p><?= e($episode['description'] ?? '') ?></p>
        </div>

        <?php if ($usingInstallBonus): ?>
            <div class="watch-bonus-pill" data-watch-bonus-pill>
                <span>VIP gratis</span>
                <strong data-watch-bonus-remaining><?= e(format_install_bonus_remaining($user)) ?></strong>
            </div>
        <?php endif; ?>

        <div class="watch-trial-overlay" data-watch-trial-overlay hidden>
            <div class="watch-trial-card">
                <span>Tempo gratis finalizado</span>
                <h2>Continue assistindo com VIP</h2>
                <p>Seu bonus de instalacao foi usado. Assine para desbloquear todos os dramas sem interrupcoes.</p>
                <div class="button-row">
                    <a class="btn primary compact" href="<?= e(url('premium')) ?>">Ver planos VIP</a>
                    <a class="btn soft compact" href="<?= e(url('drama', ['id' => $drama['slug']])) ?>">Voltar ao drama</a>
                </div>
            </div>
        </div>
    </main>

    <script>
        window.AppConfig = {
            csrf: "<?= e(csrf_token()) ?>",
            progressUrl: "<?= e(action_url('progress')) ?>",
            premiumUrl: "<?= e(url('premium')) ?>",
            shareTitle: "<?= e($drama['title'] . ' - ' . $watchContextTitle) ?>"
        };
    </script>
    <script src="<?= e(asset('assets/js/app.js')) ?>"></script>
    <?= $customScripts['body_end'] ?? '' ?>
</body>
</html>
