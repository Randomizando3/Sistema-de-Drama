<?php

$user = current_user();
$avatarUrl = user_avatar_url($user);
$pixelSettings = db()['settings']['pixel'] ?? [];
$customScripts = array_merge([
    'head' => '',
    'body_start' => '',
    'body_end' => '',
], db()['settings']['custom_scripts'] ?? []);
$notifications = notifications_for_user($user);
$unseenNotifications = unseen_notifications($notifications, $user);
$unseenCount = count($unseenNotifications);
$unseenIds = array_map(static fn (array $note): string => (string) ($note['id'] ?? ''), $unseenNotifications);
$pageTitle = match ($page) {
    'login' => 'Entrar',
    'register' => 'Criar conta',
    'profile' => 'Perfil',
    // Recompensas/moedas ocultas temporariamente.
    // 'rewards' => 'Recompensas',
    'premium' => 'Premium',
    'admin' => 'Admin',
    'drama' => db_find_drama((string) ($_GET['id'] ?? ''))['title'] ?? 'Drama',
    default => 'Catalogo',
};
$whatsappSupportUrl = 'https://wa.me/551199999999?text=' . rawurlencode('Ola! Preciso de suporte no DramaFlixPWA.');
$loginAreaIcon = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAADwAAAA8CAYAAAA6/NlyAAAACXBIWXMAAAsTAAALEwEAmpwYAAADh0lEQVR4nO2a32uPURjAP5uN7ULYZhixcWn8D3KhLYy1+RIlWm1SxMyuxIUfUfgTKHIjJUXKjWS2L264wsU025Qfw0bCdzOder61Tufd7D3nvO873k+dm299n/M87/nxPOd5HkhJSUlJ+X9ZDDQAp4F7wHNgAPgO/AQ+AS+Bu8BFIANUMsOYB7QAD4DfwPg0h/pPD7AfKCPBlAHnZPXGHY2vwHlgCQmiCOgAPjs01GR4O1Act7ErgIdTbM9uWaVtQC1QBZSK8guA1UAjcAp4BIxOIu8psCouYzdOsqp9wDGgOoTcKtkxfQGyvwCbiJgdwC+DMh+Bw0CJgzmK5fJ7Z5gnB+wlIvYEbLubQLmH+dS2vxJwXLwbvV6+rv61lQvxTYthV+XkaHmhGvigTaiCh61Exwbgm+FMr3Q90SzgsTbRqM+vO4XR+ko/EffojDbDGTpCfLQY9DnkSngFMKQJvw4UEC9XNZ1GJHa35qgmeDghoZ4KZd9ruqnQ1prjjrZOs/jpQWCLC8WAVkMIqtyYFYsk5FMu4BJQGEJGgXbD5+QpaMts4I1m9D4cUWT5fz1icmV0pyZXxe6JoDEgaLE1eikwpkVgC0kIGU9G92gy1cssMfgw+owm7wIJo8lgtIrcdlnImyjrNgkk43ClazU5r8IoVA+8niT74GvkQvjpCk2GcoHTZiAGY/Pj7TR1naP9/0cYg/tjNHgwDoPrgN6YtrRK3ke+pWfSpbXGxaXlk+YAt7TzX3RLmf8p8Mh4Ci2zmky1g2KnwZOxy7THw5hcYtbYPg/7I3oedrlIAHSLgpdDJgCQYCKKBIBKOFpxwlGKp0GU6w3hZ/82mzriIsXTYUjiqYJX3JQbCgNnfaVpbyQgTXvNsBDO2iVaDSGguiziwqTPQZcTFBp8nYqMNhM9dYZSS9Z1qSVf7TcV01RYF6WxejFNFeVrfE24LiAGPhDBmW4NKJeqRIVXdgcUxG+5inAMt7F+QeXTsUqXSMgEtDwMSVWxxFFQ0WY4RvmVjczYPPXSSWd6xPdLTaomZGzcaYigJp5Z79s4iOXScTdVV51qK9wOrJVKQamsYJn81iRPvKz2ENBH1ucFNZ3ugHZDcOJyDIufde56bJgvq6S7DZsxIuFiohtO50pr032L5tIuubCsHwJRUyldcyelRfiZXGj59mFVIH8B3JH2xGZPri0lJSUlhZnAH9jAqmPCzFYZAAAAAElFTkSuQmCC';
$flashes = flash();
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="<?= e((string) env('PWA_THEME_COLOR', '#0B1220')) ?>">
    <title><?= e($pageTitle) ?> | <?= e(app_name()) ?></title>
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="icon" href="<?= e(asset('assets/icons/icon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
    <?php if (($pixelSettings['enabled'] ?? false) && !empty($pixelSettings['google_tag_id'])): ?>
        <script async src="https://www.googletagmanager.com/gtag/js?id=<?= e($pixelSettings['google_tag_id']) ?>"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','<?= e($pixelSettings['google_tag_id']) ?>');</script>
    <?php endif; ?>
    <?php if (($pixelSettings['enabled'] ?? false) && !empty($pixelSettings['meta_pixel_id'])): ?>
        <script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','<?= e($pixelSettings['meta_pixel_id']) ?>');fbq('track','PageView');</script>
    <?php endif; ?>
    <?php if (($pixelSettings['enabled'] ?? false) && !empty($pixelSettings['tiktok_pixel_id'])): ?>
        <script>!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=['page','track','identify','instances','debug','on','off','once','ready','alias','group','enableCookie','disableCookie'];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.load=function(e){var i='https://analytics.tiktok.com/i18n/pixel/events.js';ttq._i=ttq._i||{};ttq._i[e]=[];ttq._i[e]._u=i;ttq._t=ttq._t||{};ttq._t[e]=+new Date;ttq._o=ttq._o||{};ttq._o[e]={};var n=d.createElement('script');n.type='text/javascript';n.async=!0;n.src=i+'?sdkid='+e+'&lib='+t;var a=d.getElementsByTagName('script')[0];a.parentNode.insertBefore(n,a)};ttq.load('<?= e($pixelSettings['tiktok_pixel_id']) ?>');ttq.page()}(window,document,'ttq');</script>
    <?php endif; ?>
    <?= $customScripts['head'] ?? '' ?>
</head>
<body class="app-shell page-<?= e($page) ?>">
    <?= $customScripts['body_start'] ?? '' ?>
    <?php if (false && $page !== 'admin'): ?>
    <header class="topbar">
        <a class="brand" href="<?= e(url('home')) ?>" aria-label="<?= e(app_name()) ?>">
            <img class="brand-logo" src="<?= e(asset('assets/brand/dramabox.png')) ?>" alt="<?= e(app_name()) ?>">
        </a>

        <nav class="top-actions" aria-label="Acoes rapidas">
            <?php if ($user): ?>
                <details class="account-menu">
                    <summary class="account-summary" title="Perfil" aria-label="Abrir menu do perfil">
                        <span class="avatar-link">
                            <?php if ($avatarUrl !== ''): ?>
                                <img src="<?= e($avatarUrl) ?>" alt="">
                            <?php else: ?>
                                <?= e(user_initial($user)) ?>
                            <?php endif; ?>
                        </span>
                        <span class="welcome-copy">Bem vindo, <?= e($user['name'] ?? 'usuario') ?></span>
                    </summary>
                    <div class="account-menu-panel">
                        <a href="<?= e(url('home')) ?>">Inicio</a>
                        <?php if (false): // Recompensas/moedas ocultas temporariamente. ?>
                            <a href="<?= e(url('rewards')) ?>">Recompensas</a>
                        <?php endif; ?>
                        <a href="<?= e(url('premium')) ?>">Premium</a>
                        <a href="<?= e(url('profile')) ?>">Minha area</a>
                        <?php if (is_admin($user)): ?>
                            <a href="<?= e(url('admin')) ?>">Admin</a>
                        <?php endif; ?>
                        <form method="post" action="<?= e(action_url('logout')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit">Sair</button>
                        </form>
                    </div>
                </details>
                <details class="notification-menu" data-notification-details data-action="<?= e(action_url('mark_notifications_seen')) ?>">
                    <summary class="icon-button notification-button" title="Notificacoes" aria-label="Abrir notificacoes">
                        <?= app_icon_img('bell', 'ui-icon notification-icon') ?>
                        <?php if ($unseenCount > 0): ?>
                            <b class="notification-unseen-count"><?= $unseenCount ?></b>
                        <?php endif; ?>
                    </summary>
                    <div class="notification-menu-panel">
                        <div class="notification-menu-head">
                            <strong>Notificacoes</strong>
                            <span><b class="notification-unseen-count"><?= $unseenCount ?></b> novas</span>
                        </div>
                        <?php if (!$notifications): ?>
                            <p class="empty-mini">Nenhum aviso por enquanto.</p>
                        <?php else: ?>
                            <div class="notification-list compact">
                                <?php foreach (array_slice($notifications, 0, 8) as $note): ?>
                                    <article class="<?= in_array((string) ($note['id'] ?? ''), $unseenIds, true) ? 'unread' : '' ?>">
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
                <a class="pill-link ghost" href="<?= e(url('login')) ?>">Entrar</a>
            <?php endif; ?>
            <button class="icon-button" type="button" data-install hidden title="Instalar app" aria-label="Instalar app">
                <img class="ui-icon" src="<?= e(asset('assets/icons/dramabox/plus.png')) ?>" alt="" aria-hidden="true">
            </button>
        </nav>
    </header>
    <?php endif; ?>

    <?php if ($flashes): ?>
        <div class="flash-stack" role="status" aria-live="polite">
            <?php foreach ($flashes as $message): ?>
                <div class="flash <?= e($message['type'] ?? 'success') ?>">
                    <?= e($message['message'] ?? '') ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <main class="main-content">
        <?php require $view; ?>
    </main>

    <?php if ($page !== 'admin'): ?>
    <nav class="bottom-nav" aria-label="Navegacao principal">
        <a class="<?= route_is('home') ? 'active' : '' ?>" href="<?= e(url('home')) ?>">
            <?= app_icon_img('home', 'ui-icon nav-icon') ?>
            Inicio
        </a>
        <?php if (false): // Recompensas/moedas ocultas temporariamente. ?>
            <a class="<?= route_is('rewards') ? 'active' : '' ?>" href="<?= e(url('rewards')) ?>">
                <?= app_icon_img('rewards', 'ui-icon nav-icon') ?>
                Recompensas
            </a>
        <?php endif; ?>
        <a class="<?= route_is('premium') ? 'active vip-active' : '' ?>" href="<?= e(url('premium')) ?>">
            <?= app_icon_img('vip', 'ui-icon nav-icon vip-nav-icon') ?>
            VIP
        </a>
        <a class="<?= ($user ? route_is('profile') : route_is('login')) ? 'active' : '' ?>" href="<?= e($user ? url('profile') : url('login')) ?>">
            <?php if ($user): ?>
                <?= app_icon_img('profile-area', 'ui-icon nav-icon') ?>
            <?php else: ?>
                <img class="ui-icon nav-icon" src="<?= e($loginAreaIcon) ?>" alt="" aria-hidden="true">
            <?php endif; ?>
            <?= $user ? 'Minha &Aacute;rea' : 'Login' ?>
        </a>
        <?php if (is_admin($user)): ?>
            <a class="<?= route_is('admin') ? 'active' : '' ?>" href="<?= e(url('admin')) ?>">
                <?= app_icon_img('admin', 'ui-icon nav-icon') ?>
                Admin
            </a>
        <?php endif; ?>
    </nav>
    <?php endif; ?>

    <a class="whatsapp-float" href="<?= e($whatsappSupportUrl) ?>" target="_blank" rel="noopener" aria-label="Abrir suporte no WhatsApp">
        <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/5/5e/WhatsApp_icon.png/500px-WhatsApp_icon.png" alt="WhatsApp">
    </a>

    <script>
        window.AppConfig = {
            csrf: "<?= e(csrf_token()) ?>",
            installLabel: "Instalar app"
        };
    </script>
    <script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
    <?= $customScripts['body_end'] ?? '' ?>
</body>
</html>
