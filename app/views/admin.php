<?php

$database = db();
$tab = $_GET['tab'] ?? 'overview';
$tab = $tab === 'episodes' ? 'dramas' : $tab;
$dramas = $database['dramas'] ?? [];
$users = $database['users'] ?? [];
$plans = $database['plans'] ?? [];
$payments = array_values(array_filter($database['payments'] ?? [], static function (array $payment): bool {
    return !str_contains((string) ($payment['id'] ?? ''), '_demo')
        && !str_contains((string) ($payment['status'] ?? ''), '_demo');
}));
$notifications = $database['notifications'] ?? [];
$analyticsEvents = $database['analytics_events'] ?? [];
$periodLabels = [
    'day' => 'Dia',
    'month' => 'Mes',
    'year' => 'Ano',
];
$viewsPeriod = array_key_exists((string) ($_GET['views_period'] ?? ''), $periodLabels) ? (string) $_GET['views_period'] : 'month';
$likesPeriod = array_key_exists((string) ($_GET['likes_period'] ?? ''), $periodLabels) ? (string) $_GET['likes_period'] : 'month';
$periodStart = static function (string $period): int {
    return match ($period) {
        'day' => strtotime('today') ?: 0,
        'year' => strtotime(date('Y-01-01 00:00:00')) ?: 0,
        default => strtotime(date('Y-m-01 00:00:00')) ?: 0,
    };
};
$eventInPeriod = static function (array $event, string $period) use ($periodStart): bool {
    $createdAt = strtotime((string) ($event['created_at'] ?? '')) ?: 0;

    return $createdAt >= $periodStart($period);
};

$publishedCount = count(array_filter($dramas, static fn (array $drama): bool => (bool) ($drama['published'] ?? false)));
$episodeCount = array_sum(array_map(static fn (array $drama): int => count($drama['episodes'] ?? []), $dramas));
$premiumUsers = count(array_filter($users, static fn (array $user): bool => user_is_premium($user)));
$featuredCount = count(array_filter($dramas, static fn (array $drama): bool => (bool) ($drama['featured'] ?? false)));
$totalViews = array_sum(array_map(static fn (array $drama): int => (int) ($drama['views'] ?? 0), $dramas));
$totalLikes = array_sum(array_map(static function (array $drama): int {
    $episodeLikes = array_sum(array_map(static fn (array $episode): int => (int) ($episode['likes'] ?? 0), $drama['episodes'] ?? []));

    return (int) ($drama['likes'] ?? 0) + $episodeLikes;
}, $dramas));
$freeEpisodes = 0;
$vipEpisodes = 0;
$categoryStats = [];

foreach ($dramas as $drama) {
    $category = (string) ($drama['category'] ?? 'Drama');
    $categoryStats[$category] = ($categoryStats[$category] ?? 0) + 1;

    foreach ($drama['episodes'] ?? [] as $episode) {
        if ($episode['is_free'] ?? false) {
            $freeEpisodes++;
        } else {
            $vipEpisodes++;
        }
    }
}

arsort($categoryStats);
$maxCategoryCount = max($categoryStats ?: [1]);
$approvedRevenue = array_sum(array_map(
    static fn (array $payment): float => str_contains((string) ($payment['status'] ?? ''), 'approved') ? (float) ($payment['amount'] ?? 0) : 0,
    $payments
));
$pendingPayments = count(array_filter($payments, static fn (array $payment): bool => str_contains((string) ($payment['status'] ?? ''), 'pending')));
$premiumRate = count($users) > 0 ? round(($premiumUsers / count($users)) * 100) : 0;
$publishRate = count($dramas) > 0 ? round(($publishedCount / count($dramas)) * 100) : 0;
$vipEpisodeRate = $episodeCount > 0 ? round(($vipEpisodes / $episodeCount) * 100) : 0;

$topDramas = $dramas;
usort($topDramas, static fn (array $a, array $b): int => ((int) ($b['views'] ?? 0)) <=> ((int) ($a['views'] ?? 0)));
$viewCounts = [];
$likeCounts = [];
$watchedDramaIds = [];
foreach ($analyticsEvents as $event) {
    $eventDramaId = (string) ($event['drama_id'] ?? '');
    if ($eventDramaId === '') {
        continue;
    }

    if (($event['type'] ?? '') === 'watch') {
        $watchedDramaIds[$eventDramaId] = true;

        if ($eventInPeriod($event, $viewsPeriod)) {
            $viewCounts[$eventDramaId] = ($viewCounts[$eventDramaId] ?? 0) + 1;
        }
    }

    if (in_array((string) ($event['type'] ?? ''), ['drama_like', 'episode_like'], true) && $eventInPeriod($event, $likesPeriod)) {
        $likeCounts[$eventDramaId] = ($likeCounts[$eventDramaId] ?? 0) + 1;
    }
}
$hasViewPeriodEvents = count($viewCounts) > 0;
$hasLikePeriodEvents = count($likeCounts) > 0;
$periodViewTotal = array_sum($viewCounts);
$periodLikeTotal = array_sum($likeCounts);
$watchedDramaCount = count($watchedDramaIds) > 0
    ? count($watchedDramaIds)
    : count(array_filter($dramas, static fn (array $drama): bool => (int) ($drama['views'] ?? 0) > 0));
$audienceRate = $publishedCount > 0 ? min(100, round(($watchedDramaCount / $publishedCount) * 100)) : 0;
$audienceViews = $hasViewPeriodEvents ? $periodViewTotal : $totalViews;
$audienceLikes = $hasLikePeriodEvents ? $periodLikeTotal : $totalLikes;
$audienceScope = ($hasViewPeriodEvents || $hasLikePeriodEvents) ? 'no periodo' : 'acumulado';
$revenueByMonth = [];
$baseMonth = strtotime(date('Y-m-01 00:00:00')) ?: time();
for ($monthOffset = 5; $monthOffset >= 0; $monthOffset--) {
    $monthTime = strtotime('-' . $monthOffset . ' months', $baseMonth) ?: $baseMonth;
    $revenueByMonth[date('Y-m', $monthTime)] = 0.0;
}
foreach ($payments as $payment) {
    if (!str_contains((string) ($payment['status'] ?? ''), 'approved')) {
        continue;
    }

    $paymentTime = strtotime((string) ($payment['created_at'] ?? '')) ?: 0;
    $paymentMonth = $paymentTime > 0 ? date('Y-m', $paymentTime) : '';
    if ($paymentMonth !== '' && array_key_exists($paymentMonth, $revenueByMonth)) {
        $revenueByMonth[$paymentMonth] += (float) ($payment['amount'] ?? 0);
    }
}
$maxMonthlyRevenue = max($revenueByMonth ?: [0.0]);
$revenueSparkline = array_map(
    static fn (float $value): int => $maxMonthlyRevenue > 0 ? max(12, (int) round(($value / $maxMonthlyRevenue) * 100)) : 0,
    $revenueByMonth
);
$dramaLikeTotal = static function (array $drama): int {
    return (int) ($drama['likes'] ?? 0) + array_sum(array_map(static fn (array $episode): int => (int) ($episode['likes'] ?? 0), $drama['episodes'] ?? []));
};
$topViewedDramas = $dramas;
usort($topViewedDramas, static function (array $a, array $b) use ($viewCounts, $hasViewPeriodEvents): int {
    $aValue = $hasViewPeriodEvents ? (int) ($viewCounts[$a['id'] ?? ''] ?? 0) : (int) ($a['views'] ?? 0);
    $bValue = $hasViewPeriodEvents ? (int) ($viewCounts[$b['id'] ?? ''] ?? 0) : (int) ($b['views'] ?? 0);

    return $bValue <=> $aValue;
});
$topLikedDramas = $dramas;
usort($topLikedDramas, static function (array $a, array $b) use ($likeCounts, $hasLikePeriodEvents, $dramaLikeTotal): int {
    $aValue = $hasLikePeriodEvents ? (int) ($likeCounts[$a['id'] ?? ''] ?? 0) : $dramaLikeTotal($a);
    $bValue = $hasLikePeriodEvents ? (int) ($likeCounts[$b['id'] ?? ''] ?? 0) : $dramaLikeTotal($b);

    return $bValue <=> $aValue;
});
$recentDramas = $dramas;
usort($recentDramas, static fn (array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));
$topDrama = $topDramas[0] ?? null;
$bannerLimit = banner_drama_limit();
$bannerDramas = array_values(array_filter($dramas, static fn (array $drama): bool => (bool) ($drama['featured'] ?? false)));
$bannerSelectionDramas = $dramas;
usort($bannerSelectionDramas, static function (array $a, array $b): int {
    $featuredSort = ((int) ($b['featured'] ?? false)) <=> ((int) ($a['featured'] ?? false));
    if ($featuredSort !== 0) {
        return $featuredSort;
    }

    return strcmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
});

$editDrama = db_find_drama((string) ($_GET['edit'] ?? '')) ?? [
    'id' => '',
    'title' => '',
    'subtitle' => '',
    'description' => '',
    'category' => 'Drama',
    'tags' => [],
    'age_rating' => '12+',
    'duration_text' => '10 min/ep',
    'cover_url' => '',
    'backdrop_url' => '',
    'video_url' => '',
    'featured' => false,
    'published' => true,
    'vip' => false,
    'views' => 0,
    'likes' => 0,
];
$dramaVideoUrl = static function (array $drama): string {
    $videoUrl = trim((string) ($drama['video_url'] ?? ''));
    if ($videoUrl !== '') {
        return $videoUrl;
    }

    $episodes = array_values($drama['episodes'] ?? []);
    return trim((string) ($episodes[0]['video_url'] ?? ''));
};
$editDramaVideoUrl = $dramaVideoUrl($editDrama);
$dramaSubtitleUrl = static function (array $drama): string {
    $subtitleUrl = trim((string) ($drama['subtitle_url'] ?? ''));
    if ($subtitleUrl !== '') {
        return $subtitleUrl;
    }

    $episodes = array_values($drama['episodes'] ?? []);
    return trim((string) ($episodes[0]['subtitle_url'] ?? ''));
};
$editDramaSubtitleUrl = $dramaSubtitleUrl($editDrama);

$defaultEpisodeDramaId = (string) ($dramas[0]['id'] ?? '');
$defaultEpisodeCount = -1;
foreach ($dramas as $candidateDrama) {
    $candidateCount = count($candidateDrama['episodes'] ?? []);
    if ($candidateCount > $defaultEpisodeCount) {
        $defaultEpisodeDramaId = (string) ($candidateDrama['id'] ?? $defaultEpisodeDramaId);
        $defaultEpisodeCount = $candidateCount;
    }
}

$requestedDramaId = (string) ($_GET['drama_id'] ?? '');
$selectedDramaId = $requestedDramaId !== '' ? $requestedDramaId : $defaultEpisodeDramaId;
$selectedDrama = db_find_drama($selectedDramaId);
$editEpisodeId = (string) ($_GET['episode_id'] ?? '');
$editEpisode = [
    'id' => '',
    'number' => count($selectedDrama['episodes'] ?? []) + 1,
    'title' => '',
    'description' => '',
    'media_type' => 'video',
    'video_url' => 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4',
    'embed_url' => '',
    'subtitle_url' => 'assets/demo/demo.vtt',
    'duration' => '03:18',
    'is_free' => true,
    'published' => true,
];

if ($selectedDrama && $editEpisodeId !== '') {
    foreach ($selectedDrama['episodes'] ?? [] as $candidate) {
        if (($candidate['id'] ?? '') === $editEpisodeId) {
            $editEpisode = $candidate;
            break;
        }
    }
}

$episodeRows = $selectedDrama['episodes'] ?? [];
usort($episodeRows, static fn (array $a, array $b): int => ((int) ($a['number'] ?? 0)) <=> ((int) ($b['number'] ?? 0)));

$paymentRows = $payments;
usort($paymentRows, static fn (array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

$notificationRows = $notifications;
usort($notificationRows, static fn (array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

$dramaPagination = paginate_items($dramas, request_page('drama_page'), 12);
$episodePagination = paginate_items($episodeRows, request_page('episode_page'), 12);
$userPagination = paginate_items($users, request_page('user_page'), 12);
$paymentPagination = paginate_items($paymentRows, request_page('payment_page'), 12);
$notificationPagination = paginate_items($notificationRows, request_page('notification_page'), 12);
$smtpSettings = array_merge([
    'enabled' => false,
    'host' => '',
    'port' => 587,
    'username' => '',
    'password' => '',
    'encryption' => 'tls',
    'from_email' => (string) env('MAIL_FROM_ADDRESS', 'naoresponder@dramas.test'),
    'from_name' => (string) env('MAIL_FROM_NAME', app_name()),
], $database['settings']['smtp'] ?? []);
$mercadoPagoSettings = mercado_pago_settings();
$mercadoPagoWebhookUrl = mercado_pago_webhook_url($mercadoPagoSettings);
$pixelSettings = array_merge([
    'enabled' => false,
    'meta_pixel_id' => '',
    'tiktok_pixel_id' => '',
    'google_tag_id' => '',
], $database['settings']['pixel'] ?? []);
$scriptSettings = array_merge([
    'head' => '',
    'body_start' => '',
    'body_end' => '',
], $database['settings']['custom_scripts'] ?? []);
$adSettings = array_merge([
    'enabled' => false,
    'type' => 'html',
    'html' => '',
    'media_url' => '',
    'duration_preset' => '5',
    'duration_custom' => 5,
], $database['settings']['ads'] ?? []);
$installBonusSettings = install_bonus_settings($database);
$rewardSettings = reward_settings($database);
$newPlan = [
    'id' => '',
    'title' => '',
    'price' => '',
    'period_days' => 30,
    'description' => '',
    'benefits' => [],
    'active' => true,
];
$dramaModalOpen = $tab === 'dramas' && ((string) ($_GET['modal'] ?? '') === 'drama' || ($editDrama['id'] ?? '') !== '');
$episodeModalOpen = $tab === 'dramas' && ((string) ($_GET['modal'] ?? '') === 'episode' || $editEpisodeId !== '');
$userModalOpen = $tab === 'users' && (string) ($_GET['modal'] ?? '') === 'user';
$notificationModalOpen = $tab === 'notifications' && (string) ($_GET['modal'] ?? '') === 'notification';

$adminSections = [
    'overview' => 'Resumo',
    'dramas' => 'Dramas',
    'episodes' => 'Episódios',
    'users' => 'Usuários',
    'plans' => 'Assinaturas',
    // Aba de recompensas/moedas preservada para reativacao futura.
    // 'rewards' => 'Recompensas',
    'notifications' => 'Notificações',
];
$adminSectionIcons = [
    'overview' => app_icon_src('overview'),
    'dramas' => app_icon_src('profile-area'),
    'episodes' => asset('assets/icons/dramabox/play.png'),
    'users' => asset('assets/icons/dramabox/profile.png'),
    'plans' => app_icon_src('vip'),
    // 'rewards' => app_icon_src('rewards'),
    'notifications' => app_icon_src('bell'),
];
$adminSections['config'] = 'Config';
$adminSectionIcons['config'] = app_icon_src('gear');
unset($adminSections['episodes'], $adminSectionIcons['episodes']);
$tab = array_key_exists($tab, $adminSections) ? $tab : 'overview';
$activeAdminTitle = $adminSections[$tab] ?? 'Resumo';
?>

<section class="admin-shell sidebar-collapsed" data-admin-shell>
    <aside class="admin-sidebar">
        <div class="admin-sidebar-top">
            <a class="admin-sidebar-brand" href="<?= e(url('home')) ?>">
                <img src="<?= e(asset('assets/brand/dramabox.png')) ?>" alt="<?= e(app_name()) ?>">
            </a>
            <button class="admin-sidebar-toggle" type="button" data-admin-sidebar-toggle aria-label="Alternar menu" aria-expanded="false" title="Expandir menu">
                <img src="<?= e(asset('assets/icons/dramabox/menu.svg')) ?>" alt="" aria-hidden="true">
            </button>
        </div>

        <nav class="admin-side-nav" aria-label="Seções do admin">
            <?php foreach ($adminSections as $key => $label): ?>
                <a class="<?= $tab === $key ? 'active' : '' ?>" href="<?= e(url('admin', ['tab' => $key])) ?>">
                    <img class="admin-nav-icon" src="<?= e($adminSectionIcons[$key]) ?>" alt="" aria-hidden="true">
                    <span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="admin-sidebar-card">
            <span>Receita</span>
            <strong><?= money($approvedRevenue) ?></strong>
            <small><?= $premiumRate ?>% premium • <?= $pendingPayments ?> pendentes</small>
        </div>
    </aside>

    <div class="admin-workspace">
        <?php if ($tab !== 'overview'): ?>
        <header class="admin-workspace-header">
            <div>
                <span>Admin / <?= e($activeAdminTitle) ?></span>
                <h1><?= e($activeAdminTitle) ?></h1>
            </div>
            <div class="admin-workspace-actions">
                <?php if (false): ?>
                <a class="btn primary compact" href="<?= e(url('admin', ['tab' => 'dramas'])) ?>">Novo conteúdo</a>
                <?php endif; ?>
                <?php if ($tab === 'dramas'): ?>
                    <a class="btn primary compact" href="<?= e(url('admin', ['tab' => 'dramas', 'modal' => 'drama'])) ?>">Novo drama</a>
                <?php elseif ($tab === 'users'): ?>
                    <a class="btn primary compact" href="<?= e(url('admin', ['tab' => 'users', 'modal' => 'user'])) ?>">Adicionar usuario</a>
                <?php endif; ?>
            </div>
        </header>
        <?php endif; ?>

        <?php if ($tab === 'overview'): ?>
        <section class="admin-command-center">
            <div class="admin-command-copy">
                <span class="eyebrow">Painel de gestão</span>
                <h1>Centro de controle</h1>
                <p>Catálogo, conteúdos, premium, usuários, pagamentos e notificações em uma visão pronta para apresentar ao cliente.</p>
            </div>

            <div class="admin-command-card">
                <span>Receita aprovada</span>
                <strong><?= money($approvedRevenue) ?></strong>
                <small><?= $pendingPayments ?> pendente • <?= $premiumRate ?>% usuários premium</small>
                <div class="sparkline" aria-hidden="true">
                    <?php foreach ($revenueSparkline as $height): ?>
                        <i style="height: <?= $height ?>%"></i>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

<section class="stats-grid admin-kpi-grid">
    <article class="metric-card blue">
        <span>Catálogo</span>
        <strong><?= count($dramas) ?></strong>
        <small><?= $featuredCount ?> em destaque</small>
        <i style="width: <?= $publishRate ?>%"></i>
    </article>
    <article class="metric-card pink">
        <span>Episódios</span>
        <strong><?= $episodeCount ?></strong>
        <small><?= $vipEpisodes ?> VIP • <?= $freeEpisodes ?> grátis</small>
        <i style="width: <?= $vipEpisodeRate ?>%"></i>
    </article>
    <article class="metric-card wine">
        <span>Audiência</span>
        <strong><?= number_format($audienceViews, 0, ',', '.') ?></strong>
        <small><?= number_format($audienceLikes, 0, ',', '.') ?> curtidas <?= e($audienceScope) ?></small>
        <i style="width: <?= $audienceRate ?>%"></i>
    </article>
    <article class="metric-card amber">
        <span>Usuários</span>
        <strong><?= count($users) ?></strong>
        <small><?= $premiumUsers ?> premium ativos</small>
        <i style="width: <?= $premiumRate ?>%"></i>
    </article>
</section>

    <section class="admin-overview-grid">
        <article class="admin-panel">
            <div class="section-title with-filter">
                <div>
                    <h2>Dramas mais acessados</h2>
                    <span><?= $hasViewPeriodEvents ? 'Eventos do periodo' : 'Dados acumulados' ?></span>
                </div>
                <div class="admin-period-tabs">
                    <?php foreach ($periodLabels as $periodKey => $periodLabel): ?>
                        <a class="<?= $viewsPeriod === $periodKey ? 'active' : '' ?>" href="<?= e(url('admin', ['views_period' => $periodKey, 'likes_period' => $likesPeriod])) ?>"><?= e($periodLabel) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="admin-ranking-list">
                <?php foreach (array_slice($topViewedDramas, 0, 6) as $index => $drama): ?>
                    <?php $value = $hasViewPeriodEvents ? (int) ($viewCounts[$drama['id'] ?? ''] ?? 0) : (int) ($drama['views'] ?? 0); ?>
                    <a href="<?= e(url('admin', ['tab' => 'dramas', 'drama_id' => $drama['id']])) ?>">
                        <em><?= $index + 1 ?></em>
                        <img src="<?= e(cover_url($drama)) ?>" alt="">
                        <span>
                            <strong><?= e($drama['title']) ?></strong>
                            <small><?= e($drama['category'] ?? 'Drama') ?> - <?= count($drama['episodes'] ?? []) ?> eps</small>
                        </span>
                        <b><?= number_format($value, 0, ',', '.') ?></b>
                    </a>
                <?php endforeach; ?>
            </div>
        </article>

        <article class="admin-panel">
            <div class="section-title with-filter">
                <div>
                    <h2>Mais curtidos</h2>
                    <span><?= $hasLikePeriodEvents ? 'Eventos do periodo' : 'Dados acumulados' ?></span>
                </div>
                <div class="admin-period-tabs">
                    <?php foreach ($periodLabels as $periodKey => $periodLabel): ?>
                        <a class="<?= $likesPeriod === $periodKey ? 'active' : '' ?>" href="<?= e(url('admin', ['views_period' => $viewsPeriod, 'likes_period' => $periodKey])) ?>"><?= e($periodLabel) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="admin-ranking-list">
                <?php foreach (array_slice($topLikedDramas, 0, 6) as $index => $drama): ?>
                    <?php $value = $hasLikePeriodEvents ? (int) ($likeCounts[$drama['id'] ?? ''] ?? 0) : $dramaLikeTotal($drama); ?>
                    <a href="<?= e(url('admin', ['tab' => 'dramas', 'drama_id' => $drama['id']])) ?>">
                        <em><?= $index + 1 ?></em>
                        <img src="<?= e(cover_url($drama)) ?>" alt="">
                        <span>
                            <strong><?= e($drama['title']) ?></strong>
                            <small><?= e($drama['category'] ?? 'Drama') ?> - <?= number_format((int) ($drama['views'] ?? 0), 0, ',', '.') ?> views</small>
                        </span>
                        <b><?= number_format($value, 0, ',', '.') ?></b>
                    </a>
                <?php endforeach; ?>
            </div>
        </article>

        <article class="admin-panel">
            <div class="section-title">
                <h2>Categorias</h2>
                <span><?= count($categoryStats) ?> ativas</span>
            </div>
            <div class="admin-bar-list">
                <?php foreach ($categoryStats as $categoryName => $count): ?>
                    <div>
                        <span><?= e($categoryName) ?></span>
                        <strong><?= $count ?></strong>
                        <i style="width: <?= round(($count / $maxCategoryCount) * 100) ?>%"></i>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>

        <article class="admin-panel admin-quick-panel">
            <div class="section-title">
                <h2>Acoes rapidas</h2>
                <span>Operacao</span>
            </div>
            <div class="quick-action-grid">
                <a href="<?= e(url('admin', ['tab' => 'dramas', 'modal' => 'drama'])) ?>">Cadastrar drama</a>
                <a href="<?= e(url('admin', ['tab' => 'users', 'modal' => 'user'])) ?>">Adicionar usuario</a>
                <a href="<?= e(url('admin', ['tab' => 'plans'])) ?>">Planos</a>
                <a href="<?= e(url('admin', ['tab' => 'config'])) ?>">Config</a>
            </div>
        </article>
    </section>

    <?php if (false): ?>
    <section class="admin-overview-grid">
        <article class="admin-panel admin-feature-panel">
            <div class="section-title">
                <h2>Drama líder</h2>
                <span><?= e(date('d/m/Y H:i')) ?></span>
            </div>
            <?php if ($topDrama): ?>
                <div class="admin-featured-drama" style="--feature-image: url('<?= e(backdrop_url($topDrama)) ?>')">
                    <div>
                        <span><?= e($topDrama['category'] ?? 'Drama') ?><?= ($topDrama['vip'] ?? false) ? ' • VIP' : '' ?></span>
                        <h3><?= e($topDrama['title']) ?></h3>
                        <p><?= e($topDrama['subtitle'] ?? '') ?></p>
                        <strong><?= number_format((int) ($topDrama['views'] ?? 0), 0, ',', '.') ?> views</strong>
                    </div>
                </div>
            <?php endif; ?>
        </article>

        <article class="admin-panel">
            <div class="section-title">
                <h2>Categorias</h2>
                <span><?= count($categoryStats) ?> ativas</span>
            </div>
            <div class="admin-bar-list">
                <?php foreach ($categoryStats as $categoryName => $count): ?>
                    <div>
                        <span><?= e($categoryName) ?></span>
                        <strong><?= $count ?></strong>
                        <i style="width: <?= round(($count / $maxCategoryCount) * 100) ?>%"></i>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>

        <article class="admin-panel">
            <div class="section-title">
                <h2>Fila editorial</h2>
                <span><?= count($recentDramas) ?> títulos</span>
            </div>
            <div class="admin-timeline">
                <?php foreach (array_slice($recentDramas, 0, 5) as $drama): ?>
                    <a href="<?= e(url('admin', ['tab' => 'dramas', 'edit' => $drama['id']])) ?>">
                        <img src="<?= e(cover_url($drama)) ?>" alt="">
                        <span>
                            <strong><?= e($drama['title']) ?></strong>
                            <small><?= e($drama['category'] ?? 'Drama') ?> • <?= count($drama['episodes'] ?? []) ?> eps</small>
                        </span>
                        <em><?= ($drama['published'] ?? false) ? 'Publicado' : 'Rascunho' ?></em>
                    </a>
                <?php endforeach; ?>
            </div>
        </article>

        <article class="admin-panel admin-insight-panel">
            <div class="section-title">
                <h2>Saúde do produto</h2>
                <span><?= mercado_pago_ready() ? 'Mercado Pago ON' : 'Checkout pendente' ?></span>
            </div>
            <div class="admin-radial" style="--value: <?= $premiumRate ?>%">
                <strong><?= $premiumRate ?>%</strong>
                <span>premium</span>
            </div>
            <div class="admin-mini-grid">
                <span><b><?= $publishedCount ?></b> publicados</span>
                <span><b><?= count($notifications) ?></b> avisos</span>
                <span><b><?= count($payments) ?></b> pagamentos</span>
                <span><b><?= $pendingPayments ?></b> pendentes</span>
            </div>
        </article>

        <article class="admin-panel admin-quick-panel">
            <div class="section-title">
                <h2>Ações rápidas</h2>
                <span>Operação</span>
            </div>
            <div class="quick-action-grid">
                <a href="<?= e(url('admin', ['tab' => 'dramas'])) ?>">Cadastrar drama</a>
                <a href="<?= e(url('admin', ['tab' => 'dramas'])) ?>">Gerenciar episodios</a>
                <a href="<?= e(url('admin', ['tab' => 'users'])) ?>">Gerenciar usuários</a>
                <a href="<?= e(url('admin', ['tab' => 'notifications'])) ?>">Enviar notificação</a>
            </div>
        </article>
    </section>
    <?php endif; ?>
<?php endif; ?>

<?php if ($tab === 'dramas'): ?>
    <dialog class="admin-modal" id="drama-dialog" data-admin-modal<?= $dramaModalOpen ? ' data-admin-modal-auto' : '' ?>>
        <div class="admin-modal-panel">
            <div class="admin-modal-header">
                <div>
                    <span>Catalogo</span>
                    <h2><?= $editDrama['id'] ? 'Editar drama' : 'Novo drama' ?></h2>
                </div>
                <button type="button" class="admin-modal-close" data-dialog-close aria-label="Fechar">x</button>
            </div>
        <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_drama')) ?>" enctype="multipart/form-data" data-upload-progress-form>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= e($editDrama['id']) ?>">
            <label>Título<input name="title" value="<?= e($editDrama['title']) ?>" required></label>
            <label>Subtítulo<input name="subtitle" value="<?= e($editDrama['subtitle']) ?>"></label>
            <label>Descrição<textarea name="description" rows="4"><?= e($editDrama['description']) ?></textarea></label>
            <div class="form-grid-2">
                <label>Categoria<input name="category" value="<?= e($editDrama['category']) ?>"></label>
                <label>Classificação<input name="age_rating" value="<?= e($editDrama['age_rating']) ?>"></label>
                <label>Duração<input name="duration_text" value="<?= e($editDrama['duration_text']) ?>"></label>
                <label>Tags<input name="tags" value="<?= e(implode(', ', $editDrama['tags'] ?? [])) ?>" placeholder="Romance, VIP"></label>
            </div>
            <input type="hidden" name="cover_url" value="<?= e($editDrama['cover_url']) ?>">
            <input type="hidden" name="backdrop_url" value="<?= e($editDrama['backdrop_url']) ?>">
            <input type="hidden" name="video_url" value="<?= e($editDramaVideoUrl) ?>">
            <input type="hidden" name="subtitle_url" value="<?= e($editDramaSubtitleUrl) ?>">
            <div class="form-grid-2">
                <label>Capa<input type="file" name="cover_file" accept="image/jpeg,image/png,image/webp,image/gif"></label>
                <label>Banner/backdrop<input type="file" name="backdrop_file" accept="image/jpeg,image/png,image/webp,image/gif"></label>
            </div>
            <div class="form-grid-2">
                <label>Drama completo
                    <input type="file" name="drama_video_file" accept="video/mp4,video/quicktime,video/x-msvideo,.mp4,.mov,.avi">
                    <?php if ($editDramaVideoUrl !== ''): ?><small class="field-hint">Video atual: <?= e(basename($editDramaVideoUrl)) ?></small><?php endif; ?>
                </label>
                <label>Legenda VTT
                    <input type="file" name="drama_subtitle_file" accept=".vtt,text/vtt">
                    <?php if ($editDramaSubtitleUrl !== ''): ?><small class="field-hint">Legenda atual: <?= e(basename($editDramaSubtitleUrl)) ?></small><?php endif; ?>
                </label>
            </div>
            <div class="upload-status" data-upload-status hidden>
                <div>
                    <strong data-upload-percent>0%</strong>
                    <span data-upload-state>Aguardando envio</span>
                </div>
                <progress max="100" value="0" data-upload-progress></progress>
                <p data-upload-error></p>
            </div>
            <div class="form-grid-2">
                <label>Views<input type="number" name="views" value="<?= e($editDrama['views']) ?>"></label>
                <label>Curtidas<input type="number" name="likes" value="<?= e($editDrama['likes']) ?>"></label>
            </div>
            <div class="toggle-row">
                <label><input type="checkbox" name="published" value="1"<?= checked((bool) $editDrama['published']) ?>> Publicado</label>
                <label><input type="checkbox" name="featured" value="1"<?= checked((bool) $editDrama['featured']) ?>> Destaque</label>
                <label><input type="checkbox" checked disabled> VIP automatico</label>
            </div>
            <button class="btn primary full" type="submit">Salvar drama</button>
        </form>
        </div>
    </dialog>

    <?php if (false && $selectedDrama): // Fluxo episodio por episodio desativado: dramas agora usam envio de video completo. ?>
        <dialog class="admin-modal" id="episode-dialog" data-admin-modal<?= $episodeModalOpen ? ' data-admin-modal-auto' : '' ?>>
            <div class="admin-modal-panel">
                <div class="admin-modal-header">
                    <div>
                        <span><?= e($selectedDrama['title'] ?? 'Drama') ?></span>
                        <h2><?= $editEpisode['id'] ? 'Editar episodio' : 'Novo episodio' ?></h2>
                    </div>
                    <button type="button" class="admin-modal-close" data-dialog-close aria-label="Fechar">x</button>
                </div>
                <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_episode')) ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="drama_id" value="<?= e($selectedDrama['id']) ?>">
                    <input type="hidden" name="episode_id" value="<?= e($editEpisode['id']) ?>">
                    <div class="form-grid-2">
                        <label>Numero<input type="number" name="number" value="<?= e($editEpisode['number']) ?>" required></label>
                        <label>Duracao<input name="duration" value="<?= e($editEpisode['duration']) ?>"></label>
                    </div>
                    <label>Titulo<input name="title" value="<?= e($editEpisode['title']) ?>" required></label>
                    <label>Descricao<textarea name="description" rows="3"><?= e($editEpisode['description']) ?></textarea></label>
                    <label>Tipo de midia
                        <select name="media_type">
                            <option value="video"<?= selected(($editEpisode['media_type'] ?? 'video') !== 'embed') ?>>Video proprio / URL</option>
                            <option value="embed"<?= selected(($editEpisode['media_type'] ?? 'video') === 'embed') ?>>Embed externo</option>
                        </select>
                    </label>
                    <label>URL do video<input name="video_url" value="<?= e($editEpisode['video_url']) ?>" placeholder="https://.../video.mp4"></label>
                    <label>Enviar video<input type="file" name="video_file" accept="video/mp4,video/webm,video/ogg,video/quicktime"></label>
                    <label>Embed YouTube/Vimeo/iframe<input name="embed_url" value="<?= e($editEpisode['embed_url'] ?? '') ?>" placeholder="https://youtube.com/watch?v=..."></label>
                    <input type="hidden" name="subtitle_url" value="<?= e($editEpisode['subtitle_url']) ?>">
                    <label>Legenda VTT<input type="file" name="subtitle_file" accept=".vtt,text/vtt"></label>
                    <div class="toggle-row">
                        <label><input type="checkbox" name="is_free" value="1"<?= checked((bool) $editEpisode['is_free']) ?>> Gratis</label>
                        <label><input type="checkbox" name="published" value="1"<?= checked((bool) $editEpisode['published']) ?>> Publicado</label>
                    </div>
                    <button class="btn primary full" type="submit">Salvar episodio</button>
                </form>
            </div>
        </dialog>
    <?php endif; ?>

    <details class="content-section admin-banner-card">
        <summary class="admin-expander-summary">
            <span>
                <strong>Dramas do banner</strong>
                <small><?= count($bannerDramas) ?>/<?= $bannerLimit ?> selecionados</small>
            </span>
            <em>Expandir</em>
        </summary>
        <form method="post" action="<?= e(action_url('admin_save_banner_dramas')) ?>" data-banner-picker data-banner-limit="<?= e($bannerLimit) ?>">
            <?= csrf_field() ?>
            <div class="section-title">
                <div>
                    <h2>Dramas do banner</h2>
                    <span>Maximo <?= $bannerLimit ?> banners na home</span>
                    <p class="admin-banner-limit-status<?= count($bannerDramas) > $bannerLimit ? ' is-over-limit' : '' ?>" data-banner-status><?= count($bannerDramas) ?>/<?= $bannerLimit ?> selecionados</p>
                </div>
                <button class="btn primary compact" type="submit">Salvar banner</button>
            </div>
            <p class="admin-banner-help">A home exibe ate <?= $bannerLimit ?> dramas publicados no slider principal.</p>
            <div class="admin-banner-grid">
                <?php foreach ($bannerSelectionDramas as $drama): ?>
                    <?php $isBannerEligible = (bool) ($drama['published'] ?? false); ?>
                    <label class="admin-banner-option<?= $isBannerEligible ? '' : ' is-disabled' ?>">
                        <input type="checkbox" name="banner_dramas[]" value="<?= e($drama['id']) ?>"<?= checked((bool) ($drama['featured'] ?? false)) ?><?= $isBannerEligible ? '' : ' disabled' ?>>
                        <span class="admin-banner-option-body">
                            <img src="<?= e(cover_url($drama)) ?>" alt="">
                            <span>
                                <strong><?= e($drama['title']) ?></strong>
                                <small><?= e($drama['category'] ?? 'Drama') ?> - <?= ($drama['published'] ?? false) ? 'Publicado' : 'Rascunho' ?></small>
                            </span>
                            <em><?= $isBannerEligible ? 'Destaque' : 'Rascunho' ?></em>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </form>
    </details>

    <section class="content-section admin-list-section">
        <div class="admin-drama-accordion paginated-list">
            <?php foreach ($dramaPagination['items'] as $drama): ?>
                <?php
                    $dramaEpisodes = $drama['episodes'] ?? [];
                    usort($dramaEpisodes, static fn (array $a, array $b): int => ((int) ($a['number'] ?? 0)) <=> ((int) ($b['number'] ?? 0)));
                    $dramaId = (string) ($drama['id'] ?? '');
                    $isRequestedDrama = $requestedDramaId !== '' && $requestedDramaId === $dramaId;
                    $isOpenDrama = $isRequestedDrama || ($editDrama['id'] ?? '') === $dramaId;
                    $isOpenDramaConfig = ($editDrama['id'] ?? '') === $dramaId;
                    $isOpenDramaEpisodes = $isRequestedDrama && (((string) ($_GET['modal'] ?? '') === 'episode') || $editEpisodeId !== '');
                    $dramaFullVideoUrl = $dramaVideoUrl($drama);
                    $dramaFullSubtitleUrl = $dramaSubtitleUrl($drama);
                ?>
                <details class="admin-expander drama-admin-expander"<?= $isOpenDrama ? ' open' : '' ?>>
                    <summary>
                        <img src="<?= e(cover_url($drama)) ?>" alt="">
                        <span>
                            <strong><?= e($drama['title']) ?></strong>
                            <small><?= e($drama['category']) ?> - <?= $dramaFullVideoUrl !== '' ? 'Com video' : 'Sem video' ?> - <?= ($drama['published'] ?? false) ? 'Publicado' : 'Rascunho' ?></small>
                        </span>
                        <small><?= number_format((int) ($drama['likes'] ?? 0), 0, ',', '.') ?> curtidas</small>
                    </summary>
                    <div class="admin-drama-detail">
                        <details class="admin-expander nested-admin-expander drama-config-expander"<?= $isOpenDramaConfig ? ' open' : '' ?>>
                            <summary>
                                <span>
                                    <strong>Configuracoes do drama</strong>
                                    <small>Dados, capa, destaque e publicacao</small>
                                </span>
                            </summary>
                            <div class="nested-admin-body">
                        <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_drama')) ?>" enctype="multipart/form-data" data-upload-progress-form>
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= e($drama['id']) ?>">
                            <label>Titulo<input name="title" value="<?= e($drama['title']) ?>" required></label>
                            <label>Subtitulo<input name="subtitle" value="<?= e($drama['subtitle'] ?? '') ?>"></label>
                            <label>Descricao<textarea name="description" rows="4"><?= e($drama['description'] ?? '') ?></textarea></label>
                            <div class="form-grid-2">
                                <label>Categoria<input name="category" value="<?= e($drama['category'] ?? 'Drama') ?>"></label>
                                <label>Classificacao<input name="age_rating" value="<?= e($drama['age_rating'] ?? '12+') ?>"></label>
                                <label>Duracao<input name="duration_text" value="<?= e($drama['duration_text'] ?? '') ?>"></label>
                                <label>Tags<input name="tags" value="<?= e(implode(', ', $drama['tags'] ?? [])) ?>"></label>
                            </div>
                            <input type="hidden" name="cover_url" value="<?= e($drama['cover_url'] ?? '') ?>">
                            <input type="hidden" name="backdrop_url" value="<?= e($drama['backdrop_url'] ?? '') ?>">
                            <input type="hidden" name="video_url" value="<?= e($dramaFullVideoUrl) ?>">
                            <input type="hidden" name="subtitle_url" value="<?= e($dramaFullSubtitleUrl) ?>">
                            <div class="form-grid-2">
                                <label>Capa<input type="file" name="cover_file" accept="image/jpeg,image/png,image/webp,image/gif"></label>
                                <label>Banner/backdrop<input type="file" name="backdrop_file" accept="image/jpeg,image/png,image/webp,image/gif"></label>
                            </div>
                            <div class="form-grid-2">
                                <label>Drama completo
                                    <input type="file" name="drama_video_file" accept="video/mp4,video/quicktime,video/x-msvideo,.mp4,.mov,.avi">
                                    <?php if ($dramaFullVideoUrl !== ''): ?><small class="field-hint">Video atual: <?= e(basename($dramaFullVideoUrl)) ?></small><?php endif; ?>
                                </label>
                                <label>Legenda VTT
                                    <input type="file" name="drama_subtitle_file" accept=".vtt,text/vtt">
                                    <?php if ($dramaFullSubtitleUrl !== ''): ?><small class="field-hint">Legenda atual: <?= e(basename($dramaFullSubtitleUrl)) ?></small><?php endif; ?>
                                </label>
                            </div>
                            <div class="upload-status" data-upload-status hidden>
                                <div>
                                    <strong data-upload-percent>0%</strong>
                                    <span data-upload-state>Aguardando envio</span>
                                </div>
                                <progress max="100" value="0" data-upload-progress></progress>
                                <p data-upload-error></p>
                            </div>
                            <div class="form-grid-2">
                                <label>Views<input type="number" name="views" value="<?= e($drama['views'] ?? 0) ?>"></label>
                                <label>Curtidas<input type="number" name="likes" value="<?= e($drama['likes'] ?? 0) ?>"></label>
                            </div>
                            <div class="toggle-row">
                                <label><input type="checkbox" name="published" value="1"<?= checked((bool) ($drama['published'] ?? false)) ?>> Publicado</label>
                                <label><input type="checkbox" name="featured" value="1"<?= checked((bool) ($drama['featured'] ?? false)) ?>> Destaque</label>
                                <label><input type="checkbox" checked disabled> VIP automatico</label>
                            </div>
                            <button class="btn primary compact" type="submit">Salvar drama</button>
                        </form>
                            </div>
                        </details>

                        <?php if (false): // Fluxo episodio por episodio desativado: manter somente como referencia tecnica. ?>
                        <details class="admin-expander nested-admin-expander episode-nested-expander"<?= $isOpenDramaEpisodes ? ' open' : '' ?>>
                            <summary>
                                <span>
                                    <strong>Episodios</strong>
                                    <small><?= count($dramaEpisodes) ?> cadastrados</small>
                                </span>
                            </summary>
                            <section class="admin-episode-panel">
                            <div class="section-title">
                                <h3>Lista de episodios</h3>
                                <a class="btn primary compact" href="<?= e(url('admin', ['tab' => 'dramas', 'drama_id' => $drama['id'], 'modal' => 'episode'])) ?>">Adicionar episodio</a>
                            </div>
                            <div class="admin-list episode-admin-list">
                                <?php foreach ($dramaEpisodes as $episode): ?>
                                    <article>
                                        <div class="episode-number"><?= e($episode['number']) ?></div>
                                        <div>
                                            <strong><?= e($episode['title']) ?></strong>
                                            <small class="admin-like-count"><?= number_format((int) ($episode['likes'] ?? 0), 0, ',', '.') ?> curtidas</small>
                                            <span><?= ($episode['is_free'] ?? false) ? 'Gratis' : 'VIP' ?> - <?= ($episode['published'] ?? false) ? 'Publicado' : 'Rascunho' ?></span>
                                            <div class="inline-actions">
                                                <a href="<?= e(url('admin', ['tab' => 'dramas', 'drama_id' => $drama['id'], 'episode_id' => $episode['id']])) ?>">Editar</a>
                                                <a href="<?= e(url('watch', ['episode' => $episode['id']])) ?>">Assistir</a>
                                                <form method="post" action="<?= e(action_url('admin_delete_episode')) ?>" onsubmit="return confirm('Remover episodio?')">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="drama_id" value="<?= e($drama['id']) ?>">
                                                    <input type="hidden" name="episode_id" value="<?= e($episode['id']) ?>">
                                                    <button type="submit">Excluir</button>
                                                </form>
                                            </div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </section>
                        </details>
                        <?php endif; ?>

                        <form method="post" action="<?= e(action_url('admin_delete_drama')) ?>" onsubmit="return confirm('Remover este drama?')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= e($drama['id']) ?>">
                            <button class="btn compact soft danger-action" type="submit">Remover drama</button>
                        </form>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>
        <?= pagination_html($dramaPagination, 'drama_page') ?>
    </section>

    <?php if (false): ?>
    <section class="content-section admin-list-section">
        <div class="admin-list paginated-list">
            <?php foreach ($dramaPagination['items'] as $drama): ?>
                <article>
                    <img src="<?= e(cover_url($drama)) ?>" alt="">
                    <div>
                        <strong><?= e($drama['title']) ?></strong>
                        <small class="admin-like-count"><?= number_format((int) ($drama['likes'] ?? 0), 0, ',', '.') ?> curtidas</small>
                        <span><?= e($drama['category']) ?> • <?= count($drama['episodes'] ?? []) ?> eps • <?= ($drama['published'] ?? false) ? 'Publicado' : 'Rascunho' ?></span>
                        <div class="inline-actions">
                            <a href="<?= e(url('admin', ['tab' => 'dramas', 'edit' => $drama['id']])) ?>">Editar</a>
                            <a href="<?= e(url('admin', ['tab' => 'episodes', 'drama_id' => $drama['id']])) ?>">Episódios</a>
                            <form method="post" action="<?= e(action_url('admin_delete_drama')) ?>" onsubmit="return confirm('Remover este drama?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= e($drama['id']) ?>">
                                <button type="submit">Excluir</button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?= pagination_html($dramaPagination, 'drama_page') ?>
    </section>
    <?php endif; ?>
<?php endif; ?>

<?php if ($tab === 'episodes'): ?>
    <section class="content-section">
        <div class="section-title">
            <h2>Usuarios</h2>
            <span><?= e($userPagination['from']) ?>-<?= e($userPagination['to']) ?> de <?= e($userPagination['total']) ?></span>
        </div>
        <div class="admin-user-accordion paginated-list">
            <?php foreach ($userPagination['items'] as $userRow): ?>
                <details class="admin-expander user-admin-expander">
                    <summary>
                        <span>
                            <strong><?= e($userRow['name']) ?></strong>
                            <small><?= e($userRow['email']) ?> - <?= user_is_premium($userRow) ? 'Premium' : 'Free' ?></small>
                        </span>
                        <?php if (false): // Saldo de moedas oculto temporariamente. ?>
                            <small><?= coin_amount((int) ($userRow['coins'] ?? 0), 'coin-amount compact') ?></small>
                        <?php endif; ?>
                    </summary>
                    <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_user')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= e($userRow['id']) ?>">
                        <label>Nome<input name="name" value="<?= e($userRow['name']) ?>"></label>
                        <label>Email<input type="email" name="email" value="<?= e($userRow['email']) ?>"></label>
                        <div class="form-grid-2">
                            <?php if (false): // Campo de moedas preservado para reativacao futura. ?>
                                <label><span class="label-inline">Coins <?= coin_icon('coin-icon tiny') ?></span><input type="number" name="coins" value="<?= e($userRow['coins']) ?>"></label>
                            <?php endif; ?>
                            <label>Role
                                <select name="role">
                                    <option value="user"<?= selected(($userRow['role'] ?? '') === 'user') ?>>Usuario</option>
                                    <option value="admin"<?= selected(($userRow['role'] ?? '') === 'admin') ?>>Admin</option>
                                </select>
                            </label>
                        </div>
                        <label>Premium ate<input type="date" name="premium_until" value="<?= e(premium_until_date_value($userRow)) ?>"></label>
                        <label>Nova senha<input type="password" name="password" placeholder="deixe vazio para manter"></label>
                        <button class="btn compact" type="submit">Salvar usuario</button>
                    </form>
                </details>
            <?php endforeach; ?>
        </div>
        <?= pagination_html($userPagination, 'user_page') ?>
    </section>

    <?php if (false): ?>
    <section class="content-section">
        <form class="selector-form" method="get" action="index.php">
            <input type="hidden" name="page" value="admin">
            <input type="hidden" name="tab" value="episodes">
            <label>Drama
                <select name="drama_id" onchange="this.form.submit()">
                    <?php foreach ($dramas as $drama): ?>
                        <option value="<?= e($drama['id']) ?>"<?= selected($selectedDramaId === $drama['id']) ?>><?= e($drama['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </form>
    </section>

    <?php if ($selectedDrama): ?>
        <dialog class="admin-modal" id="episode-dialog" data-admin-modal<?= $episodeModalOpen ? ' data-admin-modal-auto' : '' ?>>
            <div class="admin-modal-panel">
                <div class="admin-modal-header">
                    <div>
                        <span><?= e($selectedDrama['title'] ?? 'Drama') ?></span>
                        <h2><?= $editEpisode['id'] ? 'Editar episodio' : 'Novo episodio' ?></h2>
                    </div>
                    <button type="button" class="admin-modal-close" data-dialog-close aria-label="Fechar">x</button>
                </div>
            <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_episode')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="drama_id" value="<?= e($selectedDrama['id']) ?>">
                <input type="hidden" name="episode_id" value="<?= e($editEpisode['id']) ?>">
                <div class="form-grid-2">
                    <label>Número<input type="number" name="number" value="<?= e($editEpisode['number']) ?>" required></label>
                    <label>Duração<input name="duration" value="<?= e($editEpisode['duration']) ?>"></label>
                </div>
                <label>Título<input name="title" value="<?= e($editEpisode['title']) ?>" required></label>
                <label>Descrição<textarea name="description" rows="3"><?= e($editEpisode['description']) ?></textarea></label>
                <label>URL do vídeo<input name="video_url" value="<?= e($editEpisode['video_url']) ?>" required></label>
                <label>URL da legenda VTT<input name="subtitle_url" value="<?= e($editEpisode['subtitle_url']) ?>"></label>
                <div class="toggle-row">
                    <label><input type="checkbox" name="is_free" value="1"<?= checked((bool) $editEpisode['is_free']) ?>> Grátis</label>
                    <label><input type="checkbox" name="published" value="1"<?= checked((bool) $editEpisode['published']) ?>> Publicado</label>
                </div>
                <button class="btn primary full" type="submit">Salvar episódio</button>
            </form>
            </div>
        </dialog>

        <section class="content-section admin-list-section">
            <div class="admin-list episode-admin-list paginated-list">
                <?php foreach ($episodePagination['items'] as $episode): ?>
                    <article>
                        <div class="episode-number"><?= e($episode['number']) ?></div>
                        <div>
                            <strong><?= e($episode['title']) ?></strong>
                            <small class="admin-like-count"><?= number_format((int) ($episode['likes'] ?? 0), 0, ',', '.') ?> curtidas</small>
                            <span><?= ($episode['is_free'] ?? false) ? 'Grátis' : 'VIP' ?> • <?= ($episode['published'] ?? false) ? 'Publicado' : 'Rascunho' ?></span>
                            <div class="inline-actions">
                                <a href="<?= e(url('admin', ['tab' => 'episodes', 'drama_id' => $selectedDrama['id'], 'episode_id' => $episode['id']])) ?>">Editar</a>
                                <a href="<?= e(url('watch', ['episode' => $episode['id']])) ?>">Assistir</a>
                                <form method="post" action="<?= e(action_url('admin_delete_episode')) ?>" onsubmit="return confirm('Remover episódio?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="drama_id" value="<?= e($selectedDrama['id']) ?>">
                                    <input type="hidden" name="episode_id" value="<?= e($episode['id']) ?>">
                                    <button type="submit">Excluir</button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?= pagination_html($episodePagination, 'episode_page') ?>
        </section>
    <?php endif; ?>
<?php endif; ?>
<?php endif; ?>

<?php if ($tab === 'users'): ?>
    <dialog class="admin-modal" id="user-dialog" data-admin-modal<?= $userModalOpen ? ' data-admin-modal-auto' : '' ?>>
        <div class="admin-modal-panel">
            <div class="admin-modal-header">
                <div>
                    <span>Usuarios</span>
                    <h2>Adicionar usuario</h2>
                </div>
                <button type="button" class="admin-modal-close" data-dialog-close aria-label="Fechar">x</button>
            </div>
            <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_user')) ?>">
                <?= csrf_field() ?>
                <label>Nome<input name="name" required></label>
                <label>Email<input type="email" name="email" required></label>
                <div class="form-grid-2">
                    <label>Senha<input type="password" name="password" minlength="6" required></label>
                    <?php if (false): // Campo de moedas preservado para reativacao futura. ?>
                        <label>Coins<input type="number" name="coins" value="75"></label>
                    <?php endif; ?>
                    <label>Role
                        <select name="role">
                            <option value="user">Usuario</option>
                            <option value="admin">Admin</option>
                        </select>
                    </label>
                    <label>Premium ate<input type="date" name="premium_until"></label>
                </div>
                <button class="btn primary full" type="submit">Cadastrar usuario</button>
            </form>
        </div>
    </dialog>

    <section class="content-section">
        <div class="section-title">
            <h2>Usuarios</h2>
            <span><?= e($userPagination['from']) ?>-<?= e($userPagination['to']) ?> de <?= e($userPagination['total']) ?></span>
        </div>
        <div class="admin-user-accordion paginated-list">
            <?php foreach ($userPagination['items'] as $userRow): ?>
                <details class="admin-expander user-admin-expander">
                    <summary>
                        <span>
                            <strong><?= e($userRow['name']) ?></strong>
                            <small><?= e($userRow['email']) ?> - <?= user_is_premium($userRow) ? 'Premium' : 'Free' ?></small>
                        </span>
                        <?php if (false): // Saldo de moedas oculto temporariamente. ?>
                            <small><?= coin_amount((int) ($userRow['coins'] ?? 0), 'coin-amount compact') ?></small>
                        <?php endif; ?>
                    </summary>
                    <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_user')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= e($userRow['id']) ?>">
                        <label>Nome<input name="name" value="<?= e($userRow['name']) ?>"></label>
                        <label>Email<input type="email" name="email" value="<?= e($userRow['email']) ?>"></label>
                        <div class="form-grid-2">
                            <?php if (false): // Campo de moedas preservado para reativacao futura. ?>
                                <label><span class="label-inline">Coins <?= coin_icon('coin-icon tiny') ?></span><input type="number" name="coins" value="<?= e($userRow['coins']) ?>"></label>
                            <?php endif; ?>
                            <label>Role
                                <select name="role">
                                    <option value="user"<?= selected(($userRow['role'] ?? '') === 'user') ?>>Usuario</option>
                                    <option value="admin"<?= selected(($userRow['role'] ?? '') === 'admin') ?>>Admin</option>
                                </select>
                            </label>
                        </div>
                        <label>Premium ate<input type="date" name="premium_until" value="<?= e(premium_until_date_value($userRow)) ?>"></label>
                        <label>Nova senha<input type="password" name="password" placeholder="deixe vazio para manter"></label>
                        <button class="btn compact" type="submit">Salvar usuario</button>
                    </form>
                </details>
            <?php endforeach; ?>
        </div>
        <?= pagination_html($userPagination, 'user_page') ?>
    </section>

    <?php if (false): ?>
    <section class="content-section">
        <div class="section-title">
            <h2>Usuários</h2>
            <span><?= e($userPagination['from']) ?>-<?= e($userPagination['to']) ?> de <?= e($userPagination['total']) ?></span>
        </div>
        <div class="admin-user-list paginated-list">
            <?php foreach ($userPagination['items'] as $userRow): ?>
                <form class="user-admin-card" method="post" action="<?= e(action_url('admin_save_user')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= e($userRow['id']) ?>">
                    <label>Nome<input name="name" value="<?= e($userRow['name']) ?>"></label>
                    <label>Email<input type="email" name="email" value="<?= e($userRow['email']) ?>"></label>
                    <div class="form-grid-2">
                        <?php if (false): // Campo de moedas preservado para reativacao futura. ?>
                            <label><span class="label-inline">Coins <?= coin_icon('coin-icon tiny') ?></span><input type="number" name="coins" value="<?= e($userRow['coins']) ?>"></label>
                        <?php endif; ?>
                        <label>Role
                            <select name="role">
                                <option value="user"<?= selected(($userRow['role'] ?? '') === 'user') ?>>Usuário</option>
                                <option value="admin"<?= selected(($userRow['role'] ?? '') === 'admin') ?>>Admin</option>
                            </select>
                        </label>
                    </div>
                    <label>Premium até<input type="date" name="premium_until" value="<?= e(premium_until_date_value($userRow)) ?>"></label>
                    <label>Nova senha<input type="password" name="password" placeholder="deixe vazio para manter"></label>
                    <button class="btn compact" type="submit">Salvar</button>
                </form>
            <?php endforeach; ?>
        </div>
        <?= pagination_html($userPagination, 'user_page') ?>
    </section>
    <?php endif; ?>
<?php endif; ?>

<?php if ($tab === 'plans'): ?>
    <section class="content-section">
        <div class="section-title">
            <h2>Planos e pagamentos</h2>
            <span><?= mercado_pago_ready() ? 'Mercado Pago ativo' : 'Gateway pendente' ?></span>
        </div>
        <div class="plan-grid admin-plan-preview-grid">
            <?php foreach ($plans as $plan): ?>
                <article class="plan-card">
                    <h3><?= e($plan['title']) ?></h3>
                    <strong><?= money($plan['price']) ?></strong>
                    <p><?= e($plan['period_days']) ?> dias • <?= e($plan['description']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>

        <hr class="admin-section-divider">

        <div class="admin-plan-editor-grid">
            <?php foreach ($plans as $plan): ?>
                <article class="form-card admin-form plan-admin-card">
                    <div class="section-title compact-title">
                        <h3><?= e($plan['title']) ?></h3>
                        <span><?= ($plan['active'] ?? true) ? 'Ativo' : 'Inativo' ?></span>
                    </div>
                    <form method="post" action="<?= e(action_url('admin_save_plan')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= e($plan['id']) ?>">
                    <div class="form-grid-2">
                        <label>Nome<input name="title" value="<?= e($plan['title']) ?>" required></label>
                        <label>Valor<input name="price" value="<?= e(number_format((float) ($plan['price'] ?? 0), 2, ',', '.')) ?>" required></label>
                        <label>Dias premium<input type="number" name="period_days" min="1" value="<?= e($plan['period_days']) ?>" required></label>
                        <div class="field-group">
                            <span class="field-label">Status</span>
                            <div class="toggle-row single-toggle"><label><input type="checkbox" name="active" value="1"<?= checked((bool) ($plan['active'] ?? true)) ?>> Plano ativo</label></div>
                        </div>
                    </div>
                    <label>Descricao<textarea name="description" rows="2"><?= e($plan['description']) ?></textarea></label>
                    <label>Beneficios<textarea name="benefits" rows="3"><?= e(implode(PHP_EOL, $plan['benefits'] ?? [])) ?></textarea></label>
                    <div class="inline-actions">
                        <button class="btn compact" type="submit">Salvar plano</button>
                        <button class="btn compact soft danger-action" type="submit" formaction="<?= e(action_url('admin_delete_plan')) ?>" formmethod="post" onclick="return confirm('Remover este plano?')">Remover plano</button>
                    </div>
                    </form>
                </article>
            <?php endforeach; ?>

            <article class="form-card admin-form plan-admin-card">
                <div class="section-title compact-title">
                    <h3>Novo plano</h3>
                    <span>Adicionar assinatura</span>
                </div>
                <form method="post" action="<?= e(action_url('admin_save_plan')) ?>">
                    <?= csrf_field() ?>
                    <div class="form-grid-2">
                        <label>Nome<input name="title" value="<?= e($newPlan['title']) ?>" placeholder="Semestral"></label>
                        <label>Valor<input name="price" value="<?= e($newPlan['price']) ?>" placeholder="89,90"></label>
                        <label>Dias premium<input type="number" name="period_days" min="1" value="<?= e($newPlan['period_days']) ?>"></label>
                        <div class="field-group">
                            <span class="field-label">Status</span>
                            <div class="toggle-row single-toggle"><label><input type="checkbox" name="active" value="1" checked> Plano ativo</label></div>
                        </div>
                    </div>
                    <label>Descricao<textarea name="description" rows="2" placeholder="Plano promocional para campanhas."></textarea></label>
                    <label>Beneficios<textarea name="benefits" rows="3" placeholder="Episodios VIP&#10;Conteudo antecipado"></textarea></label>
                    <button class="btn compact" type="submit">Cadastrar plano</button>
                </form>
            </article>
        </div>

        <?php if (false): ?>
        <details class="admin-expander gateway-card">
            <summary>
                <span>Mercado Pago</span>
                <small><?= mercado_pago_ready() ? 'Checkout real' : 'Gateway pendente' ?></small>
            </summary>
            <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_gateway')) ?>">
                <?= csrf_field() ?>
                <div class="toggle-row">
                    <label><input type="checkbox" name="enabled" value="1"<?= checked((bool) ($mercadoPagoSettings['enabled'] ?? false)) ?>> Mercado Pago ativo</label>
                    <label><input type="checkbox" name="sandbox" value="1"<?= checked((bool) ($mercadoPagoSettings['sandbox'] ?? true)) ?>> Ambiente teste/sandbox</label>
                </div>
                <label>APP URL<input name="app_url" value="<?= e($mercadoPagoSettings['app_url']) ?>" placeholder="https://seudominio.com"></label>
                <div class="form-grid-2">
                    <label>Public Key<input name="public_key" value="<?= e($mercadoPagoSettings['public_key']) ?>" placeholder="APP_USR-... ou TEST-..."></label>
                    <label>Access Token<input type="password" name="access_token" placeholder="<?= ($mercadoPagoSettings['access_token'] ?? '') !== '' ? 'preenchido - deixe vazio para manter' : 'APP_USR-... ou TEST-...' ?>"></label>
                </div>
                <label>Webhook Secret<input type="password" name="webhook_secret" placeholder="<?= ($mercadoPagoSettings['webhook_secret'] ?? '') !== '' ? 'preenchido - deixe vazio para manter' : 'chave secreta opcional' ?>"></label>
                <div class="gateway-info">
                    <span>Webhook URL</span>
                    <strong><?= e($mercadoPagoWebhookUrl !== '' ? $mercadoPagoWebhookUrl : 'Preencha APP URL para gerar') ?></strong>
                    <small>Use esta URL no painel do Mercado Pago para confirmacoes automaticas.</small>
                </div>
                <button class="btn compact" type="submit">Salvar gateway</button>
            </form>
        </details>
        <?php endif; ?>

        <div class="payment-table paginated-list">
            <?php foreach ($paymentPagination['items'] as $payment): ?>
                <article>
                    <span><?= e($payment['id']) ?></span>
                    <strong><?= money($payment['amount']) ?></strong>
                    <small><?= e($payment['status']) ?> • <?= e($payment['plan_id']) ?></small>
                </article>
            <?php endforeach; ?>
        </div>
        <?= pagination_html($paymentPagination, 'payment_page') ?>
    </section>
<?php endif; ?>

<?php if (false && $tab === 'rewards'): // Recompensas/moedas ocultas temporariamente. ?>
    <section class="admin-stack">
        <form class="form-card admin-form rewards-admin-form" method="post" action="<?= e(action_url('admin_save_rewards')) ?>">
            <?= csrf_field() ?>
            <div class="section-title">
                <div>
                    <h2>Recompensas</h2>
                    <span>Check-in, missoes e loja VIP</span>
                </div>
                <button class="btn primary compact" type="submit">Salvar recompensas</button>
            </div>

            <div class="toggle-row single-toggle">
                <label><input type="checkbox" name="enabled" value="1"<?= checked((bool) ($rewardSettings['enabled'] ?? true)) ?>> Sistema de recompensas ativo</label>
            </div>

            <hr class="admin-section-divider">

            <div class="section-title compact-title">
                <h3>Check-in diario</h3>
                <span>Ao completar o 7o dia, o proximo check-in volta para o dia 1</span>
            </div>
            <div class="admin-reward-day-grid">
                <?php foreach ($rewardSettings['checkin_days'] as $index => $coins): ?>
                    <label>Dia <?= $index + 1 ?><input type="number" name="checkin_days[]" min="0" value="<?= e($coins) ?>"></label>
                <?php endforeach; ?>
            </div>

            <hr class="admin-section-divider">

            <div class="section-title compact-title">
                <h3>Missoes</h3>
                <span>Controle coins e status</span>
            </div>
            <div class="admin-reward-list">
                <?php foreach ($rewardSettings['missions'] as $mission): ?>
                    <?php $missionId = (string) ($mission['id'] ?? ''); ?>
                    <article>
                        <div>
                            <strong><?= e($mission['title'] ?? $missionId) ?></strong>
                            <small><?= e($mission['subtitle'] ?? '') ?></small>
                        </div>
                        <label>Coins<input type="number" name="mission_coins[<?= e($missionId) ?>]" min="0" value="<?= e($mission['coins'] ?? 0) ?>"></label>
                        <label class="admin-inline-check"><input type="checkbox" name="mission_active[<?= e($missionId) ?>]" value="1"<?= checked((bool) ($mission['active'] ?? true)) ?>> Ativa</label>
                    </article>
                <?php endforeach; ?>
            </div>

            <hr class="admin-section-divider">

            <div class="section-title compact-title">
                <h3>Loja VIP</h3>
                <span>Itens preservados, custos editaveis</span>
            </div>
            <div class="admin-reward-list">
                <?php foreach ($rewardSettings['reward_shop'] as $item): ?>
                    <?php $itemId = (string) ($item['id'] ?? ''); ?>
                    <article>
                        <div>
                            <strong><?= e($item['title'] ?? $itemId) ?></strong>
                            <small><?= (int) ($item['days'] ?? 0) ?> dias VIP automaticos</small>
                        </div>
                        <label>Custo<input type="number" name="shop_cost[<?= e($itemId) ?>]" min="0" value="<?= e($item['cost'] ?? 0) ?>"></label>
                        <label class="admin-inline-check"><input type="checkbox" name="shop_active[<?= e($itemId) ?>]" value="1"<?= checked((bool) ($item['active'] ?? true)) ?>> Ativo</label>
                    </article>
                <?php endforeach; ?>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php if ($tab === 'notifications'): ?>
    <section class="admin-stack">
        <div class="section-title">
            <div>
                <h2>Notificacoes</h2>
                <span><?= count($notificationRows) ?> avisos ativos por ate 7 dias</span>
            </div>
            <a class="btn primary compact" href="<?= e(url('admin', ['tab' => 'notifications', 'modal' => 'notification'])) ?>">Nova notificacao</a>
        </div>

        <dialog class="admin-modal" id="notification-dialog" data-admin-modal<?= $notificationModalOpen ? ' data-admin-modal-auto' : '' ?>>
            <div class="admin-modal-panel">
                <div class="admin-modal-header">
                    <div>
                        <span>Notificacao</span>
                        <h2>Novo aviso</h2>
                    </div>
                    <button type="button" class="admin-modal-close" data-dialog-close aria-label="Fechar">x</button>
                </div>
                <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_send_notification')) ?>">
                    <?= csrf_field() ?>
                    <label>Destino
                        <select name="target">
                            <option value="all">Todos</option>
                            <?php foreach ($users as $userRow): ?>
                                <option value="<?= e($userRow['id']) ?>"><?= e($userRow['name']) ?> (<?= e($userRow['email']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Titulo<input name="title" required></label>
                    <label>Mensagem<textarea name="message" rows="4" required></textarea></label>
                    <button class="btn primary full" type="submit">Enviar aviso</button>
                </form>
            </div>
        </dialog>

        <div class="admin-notification-accordion paginated-list">
            <?php foreach ($notificationPagination['items'] as $note): ?>
                <details class="admin-expander notification-admin-expander">
                    <summary>
                        <span>
                            <strong><?= e($note['title']) ?></strong>
                            <small><?= e($note['target']) ?> - <?= e(date('d/m/Y H:i', strtotime($note['created_at'] ?? 'now'))) ?></small>
                        </span>
                    </summary>
                    <div class="admin-expander-body">
                        <p><?= e($note['message']) ?></p>
                    </div>
                </details>
            <?php endforeach; ?>
            <?php if (!$notificationPagination['items']): ?>
                <div class="empty-state compact"><p>Nenhuma notificacao ativa.</p></div>
            <?php endif; ?>
        </div>
        <?= pagination_html($notificationPagination, 'notification_page') ?>
    </section>
<?php endif; ?>

<?php if (false && $tab === 'notifications'): ?>
    <section class="admin-grid notification-admin-grid">
        <div class="admin-stack">
        <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_send_notification')) ?>">
            <?= csrf_field() ?>
            <h2>Enviar notificação</h2>
            <label>Destino
                <select name="target">
                    <option value="all">Todos</option>
                    <?php foreach ($users as $userRow): ?>
                        <option value="<?= e($userRow['id']) ?>"><?= e($userRow['name']) ?> (<?= e($userRow['email']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Título<input name="title" required></label>
            <label>Mensagem<textarea name="message" rows="4" required></textarea></label>
            <button class="btn primary full" type="submit">Enviar aviso</button>
        </form>

            <?php if (false): ?>
            <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_smtp')) ?>">
                <?= csrf_field() ?>
                <h2>SMTP</h2>
                <p>Configure o remetente usado pelas notificacoes por email.</p>
                <div class="toggle-row">
                    <label><input type="checkbox" name="enabled" value="1"<?= checked((bool) ($smtpSettings['enabled'] ?? false)) ?>> SMTP ativo</label>
                </div>
                <label>Servidor SMTP<input name="host" value="<?= e($smtpSettings['host']) ?>" placeholder="smtp.seudominio.com"></label>
                <div class="form-grid-2">
                    <label>Porta<input type="number" name="port" min="1" max="65535" value="<?= e($smtpSettings['port']) ?>"></label>
                    <label>Criptografia
                        <select name="encryption">
                            <option value="tls"<?= selected(($smtpSettings['encryption'] ?? 'tls') === 'tls') ?>>TLS</option>
                            <option value="ssl"<?= selected(($smtpSettings['encryption'] ?? '') === 'ssl') ?>>SSL</option>
                            <option value="none"<?= selected(($smtpSettings['encryption'] ?? '') === 'none') ?>>Nenhuma</option>
                        </select>
                    </label>
                </div>
                <label>Usuario<input name="username" value="<?= e($smtpSettings['username']) ?>"></label>
                <label>Senha<input type="password" name="password" placeholder="<?= ($smtpSettings['password'] ?? '') !== '' ? 'preenchida - deixe vazio para manter' : 'senha do SMTP' ?>"></label>
                <div class="form-grid-2">
                    <label>Email remetente<input type="email" name="from_email" value="<?= e($smtpSettings['from_email']) ?>" placeholder="naoresponder@seudominio.com"></label>
                    <label>Nome remetente<input name="from_name" value="<?= e($smtpSettings['from_name']) ?>" placeholder="<?= e(app_name()) ?>"></label>
                </div>
                <button class="btn compact full" type="submit">Salvar SMTP</button>
            </form>
            <?php endif; ?>
        </div>

        <div class="notification-list paginated-list">
            <?php foreach ($notificationPagination['items'] as $note): ?>
                <article>
                    <strong><?= e($note['title']) ?></strong>
                    <p><?= e($note['message']) ?></p>
                    <small><?= e($note['target']) ?> • <?= e(date('d/m/Y H:i', strtotime($note['created_at'] ?? 'now'))) ?></small>
                </article>
            <?php endforeach; ?>
        </div>
        <?= pagination_html($notificationPagination, 'notification_page') ?>
    </section>
<?php endif; ?>

<?php if ($tab === 'config'): ?>
    <section class="admin-stack">
        <details class="admin-expander gateway-card" open>
            <summary>
                <span>Bonus de instalacao</span>
                <small><?= ($installBonusSettings['enabled'] ?? true) ? (int) $installBonusSettings['minutes'] . ' min de video VIP' : 'Desativado' ?></small>
            </summary>
            <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_install_bonus')) ?>">
                <?= csrf_field() ?>
                <p>Controla os minutos de video VIP gratis ativados quando o usuario logado toca no botao + para adicionar o app ao celular.</p>
                <div class="toggle-row">
                    <label><input type="checkbox" name="enabled" value="1"<?= checked((bool) ($installBonusSettings['enabled'] ?? true)) ?>> Bonus ativo</label>
                </div>
                <label>Minutos de video VIP gratis<input type="number" name="minutes" min="1" max="1440" value="<?= e((int) ($installBonusSettings['minutes'] ?? 20)) ?>"></label>
                <button class="btn compact" type="submit">Salvar bonus</button>
            </form>
        </details>

        <details class="admin-expander gateway-card">
            <summary>
                <span>Mercado Pago</span>
                <small><?= mercado_pago_ready() ? 'Checkout real' : 'Gateway pendente' ?></small>
            </summary>
            <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_gateway')) ?>">
                <?= csrf_field() ?>
                <div class="toggle-row">
                    <label><input type="checkbox" name="enabled" value="1"<?= checked((bool) ($mercadoPagoSettings['enabled'] ?? false)) ?>> Mercado Pago ativo</label>
                    <label><input type="checkbox" name="sandbox" value="1"<?= checked((bool) ($mercadoPagoSettings['sandbox'] ?? true)) ?>> Ambiente teste/sandbox</label>
                </div>
                <label>APP URL<input name="app_url" value="<?= e($mercadoPagoSettings['app_url']) ?>" placeholder="https://seudominio.com"></label>
                <div class="form-grid-2">
                    <label>Public Key<input name="public_key" value="<?= e($mercadoPagoSettings['public_key']) ?>" placeholder="APP_USR-... ou TEST-..."></label>
                    <label>Access Token<input type="password" name="access_token" placeholder="<?= ($mercadoPagoSettings['access_token'] ?? '') !== '' ? 'preenchido - deixe vazio para manter' : 'APP_USR-... ou TEST-...' ?>"></label>
                </div>
                <label>Webhook Secret<input type="password" name="webhook_secret" placeholder="<?= ($mercadoPagoSettings['webhook_secret'] ?? '') !== '' ? 'preenchido - deixe vazio para manter' : 'chave secreta opcional' ?>"></label>
                <div class="gateway-info">
                    <span>Webhook URL</span>
                    <strong><?= e($mercadoPagoWebhookUrl !== '' ? $mercadoPagoWebhookUrl : 'Preencha APP URL para gerar') ?></strong>
                    <small>Use esta URL no painel do Mercado Pago para confirmacoes automaticas.</small>
                </div>
                <button class="btn compact" type="submit">Salvar gateway</button>
            </form>
        </details>

        <details class="admin-expander" open>
            <summary>
                <span>SMTP</span>
                <small><?= ($smtpSettings['enabled'] ?? false) ? 'Ativo' : 'Desativado' ?></small>
            </summary>
            <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_smtp')) ?>">
                <?= csrf_field() ?>
                <p>Configure o remetente usado pelas notificacoes por email.</p>
                <div class="toggle-row">
                    <label><input type="checkbox" name="enabled" value="1"<?= checked((bool) ($smtpSettings['enabled'] ?? false)) ?>> SMTP ativo</label>
                </div>
                <label>Servidor SMTP<input name="host" value="<?= e($smtpSettings['host']) ?>" placeholder="smtp.seudominio.com"></label>
                <div class="form-grid-2">
                    <label>Porta<input type="number" name="port" min="1" max="65535" value="<?= e($smtpSettings['port']) ?>"></label>
                    <label>Criptografia
                        <select name="encryption">
                            <option value="tls"<?= selected(($smtpSettings['encryption'] ?? 'tls') === 'tls') ?>>TLS</option>
                            <option value="ssl"<?= selected(($smtpSettings['encryption'] ?? '') === 'ssl') ?>>SSL</option>
                            <option value="none"<?= selected(($smtpSettings['encryption'] ?? '') === 'none') ?>>Nenhuma</option>
                        </select>
                    </label>
                </div>
                <label>Usuario<input name="username" value="<?= e($smtpSettings['username']) ?>"></label>
                <label>Senha<input type="password" name="password" placeholder="<?= ($smtpSettings['password'] ?? '') !== '' ? 'preenchida - deixe vazio para manter' : 'senha do SMTP' ?>"></label>
                <div class="form-grid-2">
                    <label>Email remetente<input type="email" name="from_email" value="<?= e($smtpSettings['from_email']) ?>" placeholder="naoresponder@seudominio.com"></label>
                    <label>Nome remetente<input name="from_name" value="<?= e($smtpSettings['from_name']) ?>" placeholder="<?= e(app_name()) ?>"></label>
                </div>
                <button class="btn compact full" type="submit">Salvar SMTP</button>
            </form>
        </details>

        <details class="admin-expander" open>
            <summary>
                <span>Pixels</span>
                <small><?= ($pixelSettings['enabled'] ?? false) ? 'Ativo' : 'Desativado' ?></small>
            </summary>
            <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_pixel')) ?>">
                <?= csrf_field() ?>
                <div class="toggle-row">
                    <label><input type="checkbox" name="enabled" value="1"<?= checked((bool) ($pixelSettings['enabled'] ?? false)) ?>> Pixels ativos</label>
                </div>
                <div class="form-grid-2">
                    <label>Meta Pixel ID<input name="meta_pixel_id" value="<?= e($pixelSettings['meta_pixel_id']) ?>" placeholder="1234567890"></label>
                    <label>TikTok Pixel ID<input name="tiktok_pixel_id" value="<?= e($pixelSettings['tiktok_pixel_id']) ?>" placeholder="C0DE..."></label>
                    <label>Google Tag ID<input name="google_tag_id" value="<?= e($pixelSettings['google_tag_id']) ?>" placeholder="G-... ou GTM-..."></label>
                </div>
                <button class="btn compact full" type="submit">Salvar pixels</button>
            </form>
        </details>

        <details class="admin-expander" open>
            <summary>
                <span>Scripts personalizados</span>
                <small>Head / body / footer</small>
            </summary>
            <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_scripts')) ?>">
                <?= csrf_field() ?>
                <label>Antes de fechar o head<textarea name="head" rows="5" placeholder="<script>...</script>"><?= e($scriptSettings['head']) ?></textarea></label>
                <label>Logo apos abrir o body<textarea name="body_start" rows="4" placeholder="<noscript>...</noscript>"><?= e($scriptSettings['body_start']) ?></textarea></label>
                <label>Antes de fechar o body<textarea name="body_end" rows="4" placeholder="<script>...</script>"><?= e($scriptSettings['body_end']) ?></textarea></label>
                <button class="btn compact full" type="submit">Salvar scripts</button>
            </form>
        </details>

        <details class="admin-expander" open>
            <summary>
                <span>Anuncios pre-roll</span>
                <small><?= ($adSettings['enabled'] ?? false) ? 'Ativos' : 'Desativados' ?></small>
            </summary>
            <form class="form-card admin-form" method="post" action="<?= e(action_url('admin_save_ads')) ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="media_url" value="<?= e($adSettings['media_url'] ?? '') ?>">
                <div class="toggle-row">
                    <label><input type="checkbox" name="enabled" value="1"<?= checked((bool) ($adSettings['enabled'] ?? false)) ?>> Habilitar anuncios antes dos videos</label>
                </div>
                <div class="form-grid-2">
                    <label>Formato
                        <select name="type">
                            <option value="html"<?= selected(($adSettings['type'] ?? 'html') === 'html') ?>>HTML</option>
                            <option value="video"<?= selected(($adSettings['type'] ?? '') === 'video') ?>>Video</option>
                            <option value="image"<?= selected(($adSettings['type'] ?? '') === 'image') ?>>Imagem</option>
                        </select>
                    </label>
                    <label>Tempo
                        <select name="duration_preset">
                            <option value="5"<?= selected(($adSettings['duration_preset'] ?? '5') === '5') ?>>5 segundos</option>
                            <option value="15"<?= selected(($adSettings['duration_preset'] ?? '') === '15') ?>>15 segundos</option>
                            <option value="custom"<?= selected(($adSettings['duration_preset'] ?? '') === 'custom') ?>>Personalizado</option>
                        </select>
                    </label>
                    <label>Tempo personalizado<input type="number" name="duration_custom" min="1" max="300" value="<?= e($adSettings['duration_custom'] ?? 5) ?>"></label>
                    <label>Midia do anuncio
                        <input type="file" name="ad_media_file" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime,video/webm">
                        <?php if (!empty($adSettings['media_url'])): ?><small class="field-hint">Midia atual: <?= e(basename((string) $adSettings['media_url'])) ?></small><?php endif; ?>
                    </label>
                </div>
                <label>HTML do anuncio<textarea name="html" rows="5" placeholder="<div>Seu anuncio</div>"><?= e($adSettings['html'] ?? '') ?></textarea></label>
                <button class="btn compact full" type="submit">Salvar anuncios</button>
            </form>
        </details>
    </section>
<?php endif; ?>
    </div>
</section>
