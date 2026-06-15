<?php

$db = db();
$user = current_user();
$dramas = sorted_published_dramas();
$query = trim((string) ($_GET['q'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));
$section = (string) ($_GET['section'] ?? 'discover');
$section = in_array($section, ['discover', 'new', 'hot', 'categories'], true) ? $section : 'discover';
$activeDiscovery = $category !== '' ? 'categories' : $section;
$categories = array_values(array_unique(array_map(static fn (array $drama): string => $drama['category'] ?? 'Drama', $dramas)));
$homeNotifications = notifications_for_user($user);
$homeUnseenNotifications = unseen_notifications($homeNotifications, $user);
$homeUnseenCount = count($homeUnseenNotifications);
$homeUnseenIds = array_map(static fn (array $note): string => (string) ($note['id'] ?? ''), $homeUnseenNotifications);
$installBonusSettings = install_bonus_settings($db);
$canClaimInstallBonus = user_can_claim_install_bonus($user, $installBonusSettings);

$queryResults = array_values(array_filter($dramas, static function (array $drama) use ($query): bool {
    $haystack = strtolower(($drama['title'] ?? '') . ' ' . ($drama['subtitle'] ?? '') . ' ' . implode(' ', $drama['tags'] ?? []));

    return $query === '' || str_contains($haystack, strtolower($query));
}));

$mainResults = array_values(array_filter($queryResults, static function (array $drama) use ($category): bool {
    return $category === '' || ($drama['category'] ?? '') === $category;
}));

if ($section === 'hot') {
    usort($mainResults, static fn (array $a, array $b): int => ((int) ($b['views'] ?? 0)) <=> ((int) ($a['views'] ?? 0)));
} elseif ($section === 'new') {
    usort($mainResults, static fn (array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));
}

$continueItems = continue_items_for_user($user);
$searchParams = ['q' => $query];
$categoryRows = array_chunk($categories, 3);
$desktopBannerSlides = [];
if ($activeDiscovery === 'discover' && $query === '') {
    $bannerLimit = banner_drama_limit();
    $featured = array_values(array_filter($dramas, static fn (array $drama): bool => (bool) ($drama['featured'] ?? false)));
    $desktopBannerSlides = array_slice($featured ?: $dramas, 0, $bannerLimit);
}
$discoverCategoryGroups = [];
if ($activeDiscovery === 'discover' && $query === '') {
    foreach ($categories as $cat) {
        $categoryDramas = array_values(array_filter($dramas, static fn (array $drama): bool => ($drama['category'] ?? 'Drama') === $cat));
        usort($categoryDramas, static fn (array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));
        if ($categoryDramas) {
            $discoverCategoryGroups[] = [
                'label' => $cat,
                'items' => array_slice($categoryDramas, 0, 4),
                'latest' => (string) ($categoryDramas[0]['created_at'] ?? ''),
            ];
        }
    }

    usort($discoverCategoryGroups, static fn (array $a, array $b): int => strcmp($b['latest'], $a['latest']));
}
?>

<section class="home-mobile-head">
    <form class="search-form home-search-form" method="get" action="index.php">
        <input type="hidden" name="page" value="home">
        <input type="hidden" name="section" value="<?= e($section) ?>">
        <label class="home-search-field" for="home-search">
            <span class="sr-only">Buscar</span>
            <input id="home-search" type="search" name="q" value="<?= e($query) ?>" placeholder="Drama, categoria ou tag">
            <button class="home-search-submit" type="submit" aria-label="Pesquisar" title="Pesquisar"><?= search_icon_svg() ?></button>
        </label>
    </form>

    <button class="home-icon-action <?= $canClaimInstallBonus ? 'install-bonus-spotlight' : '' ?>" type="button" data-install data-install-bonus-action="<?= e(action_url('claim_install_bonus')) ?>" data-install-bonus-auth="<?= $user ? '1' : '0' ?>" data-install-bonus-login-url="<?= e(url('register')) ?>"<?= $canClaimInstallBonus ? ' data-install-bonus-eligible="1"' : '' ?> aria-label="Instalar app" title="Instalar app">
        <img class="home-action-icon home-plus-icon" width="32" height="32" src="https://img.icons8.com/fluency/48/plus.png" alt="" aria-hidden="true">
        <?php if ($canClaimInstallBonus): ?>
            <span class="install-bonus-callout">
                <span>Adicione o app e ganhe <?= (int) $installBonusSettings['minutes'] ?> min de video VIP</span>
                <span class="install-bonus-close" role="button" tabindex="0" aria-label="Fechar aviso" data-install-bonus-dismiss>x</span>
            </span>
        <?php endif; ?>
    </button>

    <?php if ($user): ?>
        <details class="notification-menu home-notification-menu" data-notification-details data-action="<?= e(action_url('mark_notifications_seen')) ?>">
            <summary class="home-icon-action notification-button" title="Notificacoes" aria-label="Abrir notificacoes">
                <img class="home-action-icon home-bell-icon" width="32" height="32" src="https://img.icons8.com/3d-fluency/94/bell.png" alt="" aria-hidden="true">
                <?php if ($homeUnseenCount > 0): ?>
                    <b class="notification-unseen-count"><?= $homeUnseenCount ?></b>
                <?php endif; ?>
            </summary>
            <div class="notification-menu-panel">
                <div class="notification-menu-head">
                    <strong>Notificacoes</strong>
                    <span><b class="notification-unseen-count"><?= $homeUnseenCount ?></b> novas</span>
                </div>
                <?php if (!$homeNotifications): ?>
                    <p class="empty-mini">Nenhum aviso por enquanto.</p>
                <?php else: ?>
                    <div class="notification-list compact">
                        <?php foreach (array_slice($homeNotifications, 0, 8) as $note): ?>
                            <article class="<?= in_array((string) ($note['id'] ?? ''), $homeUnseenIds, true) ? 'unread' : '' ?>">
                                <strong><?= e($note['title'] ?? '') ?></strong>
                                <p><?= e($note['message'] ?? '') ?></p>
                                <small><?= e(date('d/m/Y H:i', strtotime($note['created_at'] ?? 'now'))) ?></small>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </details>
    <?php else: ?>
        <a class="home-icon-action" href="<?= e(url('login')) ?>" aria-label="Entrar para ver notificacoes" title="Notificacoes">
            <img class="home-action-icon home-bell-icon" width="32" height="32" src="https://img.icons8.com/3d-fluency/94/bell.png" alt="" aria-hidden="true">
        </a>
    <?php endif; ?>
</section>

<nav class="home-discovery-tabs" aria-label="Navegacao do catalogo" data-discovery-tabs>
    <a class="<?= $activeDiscovery === 'discover' ? 'active' : '' ?>" href="<?= e(url('home', $searchParams + ['section' => 'discover'])) ?>">Descobrir</a>
    <a class="<?= $activeDiscovery === 'new' ? 'active' : '' ?>" href="<?= e(url('home', $searchParams + ['section' => 'new'])) ?>">Novo</a>
    <a class="<?= $activeDiscovery === 'hot' ? 'active' : '' ?>" href="<?= e(url('home', $searchParams + ['section' => 'hot'])) ?>">Rankings</a>
    <a class="<?= $activeDiscovery === 'categories' ? 'active' : '' ?>" href="<?= e(url('home', $searchParams + ['section' => 'categories'])) ?>">Categorias</a>
</nav>

<?php if ($activeDiscovery === 'categories'): ?>
<section class="home-category-panel" id="home-categories">
    <div class="home-category-board" aria-label="Categorias">
        <div class="home-category-row">
            <a class="chip <?= $category === '' ? 'active' : '' ?>" href="<?= e(url('home', ['q' => $query, 'section' => 'categories'])) ?>">Todos</a>
            <?php foreach (($categoryRows[0] ?? []) as $cat): ?>
                <a class="chip <?= $category === $cat ? 'active' : '' ?>" href="<?= e(url('home', ['q' => $query, 'section' => 'categories', 'category' => $cat])) ?>"><?= e($cat) ?></a>
            <?php endforeach; ?>
        </div>
        <?php foreach (array_slice($categoryRows, 1) as $row): ?>
            <div class="home-category-row">
                <?php foreach ($row as $cat): ?>
                    <a class="chip <?= $category === $cat ? 'active' : '' ?>" href="<?= e(url('home', ['q' => $query, 'section' => 'categories', 'category' => $cat])) ?>"><?= e($cat) ?></a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <div class="home-category-row">
            <a class="chip" href="<?= e(url('home', ['q' => $query, 'section' => 'hot'])) ?>">Mais populares</a>
            <a class="chip" href="<?= e(url('home', ['q' => $query, 'section' => 'new'])) ?>">Recem-lancados</a>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if ($desktopBannerSlides): ?>
<section class="desktop-discover-slider hero-slider" data-hero-slider aria-label="Destaques">
    <?php foreach ($desktopBannerSlides as $index => $bannerDrama): ?>
        <article class="hero-drama hero-slide <?= $index === 0 ? 'active' : '' ?>" data-hero-slide style="--hero-image: url('<?= e(backdrop_url($bannerDrama)) ?>')">
            <div class="hero-copy">
                <span class="eyebrow"><?= e($bannerDrama['category'] ?? 'Destaque') ?></span>
                <h1><?= e($bannerDrama['title']) ?></h1>
                <p><?= e($bannerDrama['subtitle'] ?? ($bannerDrama['description'] ?? '')) ?></p>
                <div class="meta-row">
                    <span><?= e($bannerDrama['duration_text'] ?? '') ?></span>
                    <span><?= number_format((int) ($bannerDrama['views'] ?? 0), 0, ',', '.') ?> views</span>
                </div>
                <div class="button-row">
                    <a class="btn primary compact" href="<?= e(url('drama', ['id' => $bannerDrama['slug']])) ?>">Assistir</a>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if (count($desktopBannerSlides) > 1): ?>
        <div class="hero-slider-controls" aria-label="Selecionar destaque">
            <?php foreach ($desktopBannerSlides as $index => $bannerDrama): ?>
                <button class="<?= $index === 0 ? 'active' : '' ?>" type="button" data-hero-dot aria-label="Destaque <?= $index + 1 ?>"></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="content-section">
    <?php if (!$mainResults): ?>
        <div class="empty-state">
            <h3>Nada encontrado</h3>
            <p>Tente outro termo ou limpe o filtro para voltar ao catalogo completo.</p>
        </div>
    <?php else: ?>
        <div class="drama-grid">
            <?php if ($discoverCategoryGroups): ?>
                <article class="discover-category-rotator" data-discover-category-rotator aria-label="Categorias em destaque">
                    <?php foreach ($discoverCategoryGroups as $index => $group): ?>
                        <div class="discover-category-panel <?= $index === 0 ? 'active' : '' ?>" data-discover-category-panel>
                            <a class="discover-category-head" href="<?= e(url('home', ['section' => 'categories', 'category' => $group['label']])) ?>">
                                <strong><?= e($group['label']) ?></strong>
                                <span aria-hidden="true">&rsaquo;</span>
                            </a>
                            <div class="discover-category-list">
                                <?php foreach ($group['items'] as $categoryDrama): ?>
                                    <a class="discover-category-item" href="<?= e(url('drama', ['id' => $categoryDrama['slug']])) ?>">
                                        <img src="<?= e(cover_url($categoryDrama)) ?>" alt="">
                                        <span><?= e($categoryDrama['title']) ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </article>
            <?php endif; ?>
            <?php foreach ($mainResults as $drama): ?>
                <article class="drama-card">
                    <a class="thumb" href="<?= e(url('drama', ['id' => $drama['slug']])) ?>">
                        <img src="<?= e(cover_url($drama)) ?>" alt="<?= e($drama['title']) ?>">
                        <?php if ($drama['vip'] ?? false): ?><span class="vip-crown" role="img" aria-label="VIP" title="VIP"></span><?php endif; ?>
                    </a>
                    <div class="drama-card-body">
                        <span class="mini-meta"><?= e($drama['category'] ?? '') ?></span>
                        <h3><a href="<?= e(url('drama', ['id' => $drama['slug']])) ?>"><?= e($drama['title']) ?></a></h3>
                        <p><?= e($drama['subtitle'] ?? '') ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($activeDiscovery === 'discover' && $continueItems): ?>
    <section class="content-section">
        <div class="section-title">
            <h2>Continue assistindo</h2>
        </div>
        <div class="continue-grid">
            <?php foreach (array_slice($continueItems, 0, 3) as $item): ?>
                <?php
                    $progressPercent = 0;
                    if ((int) ($item['progress']['duration'] ?? 0) > 0) {
                        $progressPercent = clamp_int(((int) $item['progress']['seconds'] * 100) / (int) $item['progress']['duration'], 0, 100);
                    }
                ?>
                <a class="continue-card" href="<?= e(url('watch', ['episode' => $item['episode']['id']])) ?>">
                    <img src="<?= e(cover_url($item['drama'])) ?>" alt="">
                    <span><?= e($item['drama']['title']) ?></span>
                    <small><?= e($item['episode']['title']) ?></small>
                    <i style="width: <?= $progressPercent ?>%"></i>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
