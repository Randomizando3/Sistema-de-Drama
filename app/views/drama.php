<?php

$drama = db_find_drama((string) ($_GET['id'] ?? ''));
$user = current_user();

if (!$drama || !($drama['published'] ?? false)) {
    http_response_code(404);
    echo '<div class="empty-state"><h2>Drama nao encontrado</h2><p>O conteudo pode estar em rascunho ou ter sido removido.</p></div>';
    return;
}

$episodes = array_values(array_filter($drama['episodes'] ?? [], static fn (array $episode): bool => (bool) ($episode['published'] ?? false)));
$movieEpisode = $episodes[0] ?? null;
$movieUnlocked = $movieEpisode ? episode_unlocked($movieEpisode, $user) : false;
$favorites = $user['favorites'] ?? [];
$isFavorite = in_array($drama['id'], $favorites, true);
$watchUrl = $movieEpisode ? url('watch', ['episode' => $movieEpisode['id']]) : '';
?>

<section class="movie-detail-hero" style="--hero-image: url('<?= e(backdrop_url($drama)) ?>'); --hero-poster: url('<?= e(cover_url($drama)) ?>')">
    <div class="movie-detail-poster">
        <img src="<?= e(cover_url($drama)) ?>" alt="<?= e($drama['title']) ?>">
        <?php if ($drama['vip'] ?? false): ?><span class="vip-crown" role="img" aria-label="VIP" title="VIP"></span><?php endif; ?>
    </div>

    <div class="movie-detail-copy">
        <span class="eyebrow"><?= e($drama['category'] ?? 'Drama') ?><?= ($drama['vip'] ?? false) ? ' - VIP' : '' ?></span>
        <h1><?= e($drama['title']) ?></h1>
        <p><?= e($drama['description'] ?? '') ?></p>
        <div class="meta-row">
            <span class="age-rating-badge <?= e(age_rating_class($drama['age_rating'] ?? '')) ?>"><?= e($drama['age_rating'] ?? '') ?></span>
            <span><?= e($drama['duration_text'] ?? '') ?></span>
            <span><?= number_format((int) ($drama['views'] ?? 0), 0, ',', '.') ?> views</span>
        </div>

        <div class="button-row movie-detail-actions">
            <?php if ($movieEpisode && $movieUnlocked): ?>
                <a class="btn primary movie-play-button" href="<?= e($watchUrl) ?>">
                    <img class="ui-icon" src="<?= e(asset('assets/icons/dramabox/play.png')) ?>" alt="" aria-hidden="true">
                    Assistir
                </a>
            <?php elseif ($movieEpisode): ?>
                <a class="btn primary movie-play-button" href="<?= e(url('premium')) ?>">
                    <?= app_icon_img('vip', 'ui-icon') ?>
                    Desbloquear
                </a>
            <?php else: ?>
                <span class="btn soft movie-play-button disabled">Video em breve</span>
            <?php endif; ?>

            <?php if ($user): ?>
                <form method="post" action="<?= e(action_url('favorite')) ?>" data-async-form="favorite">
                    <?= csrf_field() ?>
                    <input type="hidden" name="drama_id" value="<?= e($drama['id']) ?>">
                    <button class="btn soft icon-action favorite-button star-favorite-button <?= $isFavorite ? 'active' : '' ?>" type="submit" title="<?= $isFavorite ? 'Favoritado' : 'Favoritar' ?>" aria-label="<?= $isFavorite ? 'Favoritado' : 'Favoritar' ?>" data-favorite-button data-favorite-keep-icon>
                        <span class="favorite-star-symbol" aria-hidden="true"></span>
                        <span class="sr-only" data-favorite-label><?= $isFavorite ? 'Favorito' : 'Favoritar' ?></span>
                    </button>
                </form>
            <?php else: ?>
                <a class="btn soft" href="<?= e(url('login')) ?>">Login</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="content-section movie-full-panel">
    <div>
        <span class="eyebrow">Drama completo</span>
        <h2><?= e($movieEpisode['title'] ?? 'Assistir drama') ?></h2>
        <p><?= e($movieEpisode['description'] ?? ($drama['subtitle'] ?? '')) ?></p>
    </div>
    <?php if ($movieEpisode && $movieUnlocked): ?>
        <a class="btn primary compact" href="<?= e($watchUrl) ?>">Assistir agora</a>
    <?php elseif ($movieEpisode): ?>
        <a class="btn primary compact" href="<?= e(url('premium')) ?>">Desbloquear</a>
    <?php endif; ?>
</section>

<?php if (!empty($drama['tags'])): ?>
    <section class="content-section">
        <div>
            <h2>Tags</h2>
            <div class="chip-row">
                <?php foreach ($drama['tags'] as $tag): ?>
                    <a class="chip" href="<?= e(url('home', ['q' => $tag])) ?>"><?= e($tag) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>
