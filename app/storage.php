<?php

declare(strict_types=1);

function data_file_path(): string
{
    return base_path((string) env('DATA_PATH', 'storage/database.json'));
}

function ensure_storage(): void
{
    $storage = dirname(data_file_path());
    if (!is_dir($storage)) {
        mkdir($storage, 0775, true);
    }
}

function db(): array
{
    if (isset($GLOBALS['APP_DB']) && is_array($GLOBALS['APP_DB'])) {
        return $GLOBALS['APP_DB'];
    }

    ensure_storage();
    $path = data_file_path();
    if (!is_file($path)) {
        $database = seed_data();
        db_save($database);
        return $database;
    }

    $json = file_get_contents($path);
    $database = json_decode((string) $json, true);
    if (!is_array($database)) {
        $database = seed_data();
        db_save($database);
    }

    if (db_prune_expired_notifications($database)) {
        db_save($database);
    }

    $GLOBALS['APP_DB'] = $database;

    return $database;
}

function db_prune_expired_notifications(array &$database): bool
{
    $notifications = $database['notifications'] ?? [];
    if (!$notifications) {
        return false;
    }

    $cutoff = strtotime('-7 days') ?: 0;
    $freshNotifications = array_values(array_filter($notifications, static function (array $notification) use ($cutoff): bool {
        $createdAt = strtotime((string) ($notification['created_at'] ?? '')) ?: time();

        return $createdAt >= $cutoff;
    }));

    if (count($freshNotifications) === count($notifications)) {
        return false;
    }

    $database['notifications'] = $freshNotifications;
    $validIds = array_flip(array_map(static fn (array $notification): string => (string) ($notification['id'] ?? ''), $freshNotifications));

    if (isset($database['users']) && is_array($database['users'])) {
        foreach ($database['users'] as &$user) {
            $user['seen_notifications'] = array_values(array_filter(
                $user['seen_notifications'] ?? [],
                static fn (mixed $id): bool => isset($validIds[(string) $id])
            ));
        }
        unset($user);
    }

    return true;
}

function db_save(array $database): void
{
    ensure_storage();
    $database['meta']['updated_at'] = now_iso();
    $json = json_encode($database, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    file_put_contents(data_file_path(), $json . PHP_EOL, LOCK_EX);
    $GLOBALS['APP_DB'] = $database;
}

function db_mutate(callable $callback): mixed
{
    $database = db();
    $result = $callback($database);
    db_save($database);

    return $result;
}

function db_find_user(string $id): ?array
{
    foreach (db()['users'] ?? [] as $user) {
        if (($user['id'] ?? '') === $id) {
            return $user;
        }
    }

    return null;
}

function db_find_user_by_email(string $email): ?array
{
    $email = strtolower(trim($email));
    foreach (db()['users'] ?? [] as $user) {
        if (strtolower($user['email'] ?? '') === $email) {
            return $user;
        }
    }

    return null;
}

function db_find_drama(string $idOrSlug): ?array
{
    foreach (db()['dramas'] ?? [] as $drama) {
        if (($drama['id'] ?? '') === $idOrSlug || ($drama['slug'] ?? '') === $idOrSlug) {
            return $drama;
        }
    }

    return null;
}

function db_find_episode(string $episodeId): ?array
{
    foreach (db()['dramas'] ?? [] as $drama) {
        foreach ($drama['episodes'] ?? [] as $episode) {
            if (($episode['id'] ?? '') === $episodeId) {
                return ['drama' => $drama, 'episode' => $episode];
            }
        }
    }

    return null;
}

function db_plan(string $planId): ?array
{
    foreach (db()['plans'] ?? [] as $plan) {
        if (($plan['id'] ?? '') === $planId) {
            return $plan;
        }
    }

    return null;
}

function db_next_id(string $prefix): string
{
    return $prefix . '_' . bin2hex(random_bytes(5));
}

function sorted_published_dramas(): array
{
    $dramas = array_values(array_filter(db()['dramas'] ?? [], static fn (array $drama): bool => (bool) ($drama['published'] ?? false)));
    usort($dramas, static fn (array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));

    return $dramas;
}

function seed_data(): array
{
    $adminPassword = (string) env('ADMIN_PASSWORD', 'Admin@123');
    $userPassword = (string) env('USER_PASSWORD', 'Usuario@123');

    $data = [
        'meta' => [
            'version' => 1,
            'created_at' => now_iso(),
            'updated_at' => now_iso(),
        ],
        'settings' => [
            'checkin_reward' => 25,
            'rewards' => [
                'enabled' => true,
                'checkin_days' => default_checkin_rewards(),
            ],
            'missions' => [
                ['id' => 'watch_ep', 'title' => 'Assista um episódio', 'subtitle' => 'Ganhe coins ao continuar uma série.', 'coins' => 15],
                ['id' => 'favorite', 'title' => 'Salve um drama', 'subtitle' => 'Monte sua lista para ver depois.', 'coins' => 10],
                ['id' => 'premium_week', 'title' => 'Troca rápida', 'subtitle' => 'Converta coins em dias VIP.', 'coins' => 0],
            ],
            'reward_shop' => [
                ['id' => 'vip_3', 'title' => 'VIP por 3 dias', 'days' => 3, 'cost' => 120],
                ['id' => 'vip_7', 'title' => 'VIP por 7 dias', 'days' => 7, 'cost' => 260],
                ['id' => 'vip_30', 'title' => 'VIP por 30 dias', 'days' => 30, 'cost' => 980],
            ],
            'install_bonus' => [
                'enabled' => true,
                'minutes' => 20,
            ],
            'smtp' => [
                'enabled' => (bool) env('SMTP_ENABLED', false),
                'host' => (string) env('SMTP_HOST', ''),
                'port' => (int) env('SMTP_PORT', 587),
                'username' => (string) env('SMTP_USERNAME', ''),
                'password' => (string) env('SMTP_PASSWORD', ''),
                'encryption' => (string) env('SMTP_ENCRYPTION', 'tls'),
                'from_email' => (string) env('MAIL_FROM_ADDRESS', 'naoresponder@dramas.test'),
                'from_name' => (string) env('MAIL_FROM_NAME', app_name()),
            ],
            'mercado_pago' => [
                'enabled' => (string) env('MERCADO_PAGO_ACCESS_TOKEN', '') !== 'TEST-CHANGE-ME',
                'public_key' => (string) env('MERCADO_PAGO_PUBLIC_KEY', ''),
                'access_token' => (string) env('MERCADO_PAGO_ACCESS_TOKEN', ''),
                'webhook_secret' => (string) env('MERCADO_PAGO_WEBHOOK_SECRET', 'change-me'),
                'app_url' => (string) env('APP_URL', ''),
                'sandbox' => true,
            ],
            'pixel' => [
                'enabled' => false,
                'meta_pixel_id' => '',
                'tiktok_pixel_id' => '',
                'google_tag_id' => '',
            ],
            'custom_scripts' => [
                'head' => '',
                'body_start' => '',
                'body_end' => '',
            ],
            'ads' => [
                'enabled' => false,
                'type' => 'html',
                'html' => '',
                'media_url' => '',
                'duration_preset' => '5',
                'duration_custom' => 5,
            ],
        ],
        'users' => [
            [
                'id' => 'user_admin',
                'name' => (string) env('ADMIN_NAME', 'Admin Local'),
                'username' => 'admin',
                'avatar_url' => '',
                'email' => (string) env('ADMIN_EMAIL', 'admin@dramas.test'),
                'password_hash' => password_hash($adminPassword, PASSWORD_DEFAULT),
                'role' => 'admin',
                'coins' => 900,
                'premium_until' => date('Y-m-d', strtotime('+1 year')),
                'install_bonus_claimed_at' => null,
                'favorites' => ['drama-luz-oculta'],
                'liked_dramas' => [],
                'liked_episodes' => [],
                'seen_notifications' => [],
                'completed_missions' => [],
                'progress' => [],
                'last_checkin' => null,
                'created_at' => now_iso(),
            ],
            [
                'id' => 'user_demo',
                'username' => 'usuario',
                'avatar_url' => '',
                'name' => (string) env('USER_NAME', 'Usuário Teste'),
                'email' => (string) env('USER_EMAIL', 'usuario@dramas.test'),
                'password_hash' => password_hash($userPassword, PASSWORD_DEFAULT),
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
                'created_at' => now_iso(),
            ],
        ],
        'dramas' => [
            [
                'id' => 'drama-luz-oculta',
                'slug' => 'luz-oculta',
                'title' => 'Luz Oculta',
                'subtitle' => 'Ela voltou para a cidade que jurou esquecer.',
                'description' => 'Uma herdeira desaparecida retorna com outra identidade e descobre que o amor que perdeu pode ser a peça central de uma vingança maior.',
                'category' => 'Romance',
                'tags' => ['Romance', 'Mistério', 'VIP'],
                'age_rating' => '14+',
                'duration_text' => '12 min/ep',
                'cover_url' => 'https://images.unsplash.com/photo-1529156069898-49953e39b3ac?auto=format&fit=crop&w=900&q=85',
                'backdrop_url' => 'https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?auto=format&fit=crop&w=1400&q=85',
                'featured' => true,
                'published' => true,
                'vip' => true,
                'views' => 18420,
                'likes' => 1510,
                'created_at' => date(DATE_ATOM, strtotime('-5 days')),
                'episodes' => [
                    [
                        'id' => 'ep-luz-oculta-1',
                        'number' => 1,
                        'title' => 'A Volta',
                        'description' => 'Helena reaparece em silêncio durante uma festa de família.',
                        'video_url' => 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4',
                        'subtitle_url' => 'assets/demo/demo.vtt',
                        'duration' => '03:18',
                        'is_free' => false,
                        'published' => true,
                    ],
                    [
                        'id' => 'ep-luz-oculta-2',
                        'number' => 2,
                        'title' => 'O Convite',
                        'description' => 'Uma proposta inesperada coloca a protagonista no centro do jogo.',
                        'video_url' => 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4',
                        'subtitle_url' => 'assets/demo/demo.vtt',
                        'duration' => '03:18',
                        'is_free' => false,
                        'published' => true,
                    ],
                ],
            ],
            [
                'id' => 'drama-contrato-de-inverno',
                'slug' => 'contrato-de-inverno',
                'title' => 'Contrato de Inverno',
                'subtitle' => 'Um casamento falso. Um segredo real.',
                'description' => 'Para salvar a empresa da família, Lara aceita um acordo de fachada com um CEO frio, mas a convivência transforma o contrato em risco emocional.',
                'category' => 'Drama',
                'tags' => ['Drama', 'Negócios', 'Romance'],
                'age_rating' => '12+',
                'duration_text' => '10 min/ep',
                'cover_url' => 'https://images.unsplash.com/photo-1517841905240-472988babdf9?auto=format&fit=crop&w=900&q=85',
                'backdrop_url' => 'https://images.unsplash.com/photo-1485230895905-ec40ba36b9bc?auto=format&fit=crop&w=1400&q=85',
                'featured' => true,
                'published' => true,
                'vip' => true,
                'views' => 12880,
                'likes' => 940,
                'created_at' => date(DATE_ATOM, strtotime('-3 days')),
                'episodes' => [
                    [
                        'id' => 'ep-contrato-inverno-1',
                        'number' => 1,
                        'title' => 'Assinatura',
                        'description' => 'O contrato muda o destino dos dois em uma manhã.',
                        'video_url' => 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4',
                        'subtitle_url' => 'assets/demo/demo.vtt',
                        'duration' => '03:18',
                        'is_free' => false,
                        'published' => true,
                    ],
                ],
            ],
            [
                'id' => 'drama-herdeira-da-noite',
                'slug' => 'herdeira-da-noite',
                'title' => 'Herdeira da Noite',
                'subtitle' => 'A cidade dorme. O passado cobra.',
                'description' => 'Depois de herdar um império de mídia, Nina encontra mensagens antigas que apontam para uma conspiração dentro da própria família.',
                'category' => 'Suspense',
                'tags' => ['Suspense', 'Família', 'Investigação'],
                'age_rating' => '16+',
                'duration_text' => '9 min/ep',
                'cover_url' => 'https://images.unsplash.com/photo-1496747611176-843222e1e57c?auto=format&fit=crop&w=900&q=85',
                'backdrop_url' => 'https://images.unsplash.com/photo-1519608487953-e999c86e7455?auto=format&fit=crop&w=1400&q=85',
                'featured' => false,
                'published' => true,
                'vip' => true,
                'views' => 7640,
                'likes' => 612,
                'created_at' => date(DATE_ATOM, strtotime('-1 day')),
                'episodes' => [
                    [
                        'id' => 'ep-herdeira-noite-1',
                        'number' => 1,
                        'title' => 'Arquivo 17',
                        'description' => 'Uma pasta escondida revela o primeiro nome da lista.',
                        'video_url' => 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4',
                        'subtitle_url' => 'assets/demo/demo.vtt',
                        'duration' => '03:18',
                        'is_free' => false,
                        'published' => true,
                    ],
                ],
            ],
        ],
        'plans' => [
            [
                'id' => 'monthly',
                'title' => 'Mensal',
                'price' => 19.90,
                'period_days' => 30,
                'description' => 'Acesso Premium mês a mês.',
                'checkout_url' => '',
                'active' => true,
                'benefits' => ['Episódios VIP', 'Favoritos ilimitados', 'Continuação automática'],
            ],
            [
                'id' => 'quarterly',
                'title' => 'Trimestral',
                'price' => 49.90,
                'period_days' => 90,
                'description' => 'Três meses com melhor custo que o mensal.',
                'checkout_url' => '',
                'active' => true,
                'benefits' => ['Tudo do mensal', 'Mais coins no check-in', 'Prioridade em lançamentos'],
            ],
            [
                'id' => 'yearly',
                'title' => 'Anual',
                'price' => 169.90,
                'period_days' => 365,
                'description' => 'Um ano de Premium com o melhor valor por mês.',
                'checkout_url' => '',
                'active' => true,
                'benefits' => ['Tudo do trimestral', 'Selo VIP anual', 'Campanhas exclusivas'],
            ],
        ],
        'notifications' => [
            [
                'id' => 'note_welcome',
                'target' => 'all',
                'title' => 'Bem-vindo ao app',
                'message' => 'Seu catálogo de dramas está pronto para testes locais.',
                'created_at' => now_iso(),
            ],
        ],
        'payments' => [],
        'analytics_events' => [],
        'admin_logs' => [],
    ];

    $data['users'] = array_merge($data['users'], seed_extra_users());
    $data['dramas'] = array_merge($data['dramas'], seed_extra_dramas(), seed_catalog_page_dramas());
    $data['payments'] = [];
    $data['notifications'] = array_merge($data['notifications'], seed_extra_notifications());

    return $data;
}

function seed_extra_users(): array
{
    $users = [
        [
            'id' => 'user_marina',
            'name' => 'Marina Silva',
            'email' => 'marina@dramas.test',
            'password_hash' => password_hash('Marina@123', PASSWORD_DEFAULT),
            'role' => 'user',
            'coins' => 420,
            'premium_until' => date('Y-m-d', strtotime('+42 days')),
            'favorites' => ['drama-contrato-de-inverno', 'drama-coracao-de-jade'],
            'progress' => [],
            'last_checkin' => today(),
            'created_at' => date(DATE_ATOM, strtotime('-8 days')),
        ],
        [
            'id' => 'user_rafa',
            'name' => 'Rafa Mendes',
            'email' => 'rafa@dramas.test',
            'password_hash' => password_hash('Rafa@123', PASSWORD_DEFAULT),
            'role' => 'user',
            'coins' => 95,
            'premium_until' => null,
            'favorites' => ['drama-herdeira-da-noite'],
            'progress' => [],
            'last_checkin' => date('Y-m-d', strtotime('-1 day')),
            'created_at' => date(DATE_ATOM, strtotime('-14 days')),
        ],
    ];

    $demoNames = [
        'Bianca Costa',
        'Caio Torres',
        'Duda Nascimento',
        'Enzo Batista',
        'Fernanda Lima',
        'Gui Oliveira',
        'Helena Rocha',
        'Igor Martins',
        'Julia Prado',
        'Leo Carvalho',
        'Nina Azevedo',
        'Otavio Reis',
        'Pri Santana',
        'Theo Ribeiro',
    ];

    foreach ($demoNames as $index => $name) {
        $slug = strtolower(str_replace(' ', '.', $name));
        $users[] = [
            'id' => 'user_demo_' . str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
            'name' => $name,
            'email' => $slug . '@dramas.test',
            'password_hash' => password_hash('Usuario@123', PASSWORD_DEFAULT),
            'role' => 'user',
            'coins' => 80 + ($index * 35),
            'premium_until' => $index % 3 === 0 ? date('Y-m-d', strtotime('+' . (10 + $index) . ' days')) : null,
            'favorites' => $index % 2 === 0 ? ['drama-luz-oculta'] : ['drama-contrato-de-inverno'],
            'progress' => [],
            'last_checkin' => $index % 4 === 0 ? today() : date('Y-m-d', strtotime('-' . (($index % 5) + 1) . ' days')),
            'created_at' => date(DATE_ATOM, strtotime('-' . (16 + $index) . ' days')),
        ];
    }

    return $users;
}

function seed_episode(string $id, int $number, string $title, string $description, bool $isFree = false): array
{
    return [
        'id' => $id,
        'number' => $number,
        'title' => $title,
        'description' => $description,
        'media_type' => 'video',
        'video_url' => 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4',
        'embed_url' => '',
        'subtitle_url' => 'assets/demo/demo.vtt',
        'duration' => '03:18',
        'is_free' => false,
        'published' => true,
        'likes' => 0,
    ];
}

function seed_extra_dramas(): array
{
    return [
        [
            'id' => 'drama-coracao-de-jade',
            'slug' => 'coracao-de-jade',
            'title' => 'Coração de Jade',
            'subtitle' => 'Uma joia roubada revela uma paixão perigosa.',
            'description' => 'Mei investiga o roubo de uma relíquia familiar e encontra um guarda-costas que conhece mais do passado dela do que deveria.',
            'category' => 'Romance',
            'tags' => ['Romance', 'Ação', 'VIP'],
            'age_rating' => '14+',
            'duration_text' => '11 min/ep',
            'cover_url' => 'https://images.unsplash.com/photo-1524504388940-b1c1722653e1?auto=format&fit=crop&w=900&q=85',
            'backdrop_url' => 'https://images.unsplash.com/photo-1519681393784-d120267933ba?auto=format&fit=crop&w=1400&q=85',
            'featured' => true,
            'published' => true,
            'vip' => true,
            'views' => 23190,
            'likes' => 2190,
            'created_at' => date(DATE_ATOM, strtotime('-2 days')),
            'episodes' => [
                seed_episode('ep-coracao-jade-1', 1, 'A Caixa Vazia', 'A vitrine amanhece intacta, mas a joia sumiu.', true),
                seed_episode('ep-coracao-jade-2', 2, 'O Guarda-costas', 'Um aliado improvável aparece antes da polícia.'),
                seed_episode('ep-coracao-jade-3', 3, 'Noite no Museu', 'A investigação leva a uma gala cheia de suspeitos.'),
                seed_episode('ep-coracao-jade-4', 4, 'Vestigios', 'Uma marca no cofre aponta para alguem dentro da casa.'),
                seed_episode('ep-coracao-jade-5', 5, 'Contrato de Silencio', 'Mei recebe uma oferta para abandonar a investigacao.'),
                seed_episode('ep-coracao-jade-6', 6, 'A Pulseira Azul', 'Uma testemunha some depois de entregar uma pista.'),
                seed_episode('ep-coracao-jade-7', 7, 'Falso Leilao', 'O plano para recuperar a joia coloca todos em risco.'),
                seed_episode('ep-coracao-jade-8', 8, 'Codigo no Convite', 'Um detalhe da gala revela o caminho do comprador.'),
                seed_episode('ep-coracao-jade-9', 9, 'Entre Dois Juramentos', 'O guarda-costas precisa escolher quem proteger.'),
                seed_episode('ep-coracao-jade-10', 10, 'Sala Vermelha', 'A verdade surge em uma gravacao escondida.'),
                seed_episode('ep-coracao-jade-11', 11, 'Nome Apagado', 'Mei descobre que o roubo comecou anos antes.'),
                seed_episode('ep-coracao-jade-12', 12, 'A Troca', 'A joia reaparece no lugar menos esperado.'),
                seed_episode('ep-coracao-jade-13', 13, 'Ultima Pista', 'Uma alianca improvavel vira a unica saida.'),
                seed_episode('ep-coracao-jade-14', 14, 'Jade Partido', 'A investigacao termina com uma escolha impossivel.'),
            ],
        ],
        [
            'id' => 'drama-ceo-por-contrato',
            'slug' => 'ceo-por-contrato',
            'title' => 'CEO por Contrato',
            'subtitle' => 'Ela comprou tempo. Ele vendeu o coração.',
            'description' => 'Uma diretora em crise contrata um falso noivo para fechar uma fusão, mas o acordo vira disputa pelo controle da própria vida.',
            'category' => 'Negócios',
            'tags' => ['Negócios', 'Romance', 'Família'],
            'age_rating' => '12+',
            'duration_text' => '8 min/ep',
            'cover_url' => 'https://images.unsplash.com/photo-1487412720507-e7ab37603c6f?auto=format&fit=crop&w=900&q=85',
            'backdrop_url' => 'https://images.unsplash.com/photo-1497366754035-f200968a6e72?auto=format&fit=crop&w=1400&q=85',
            'featured' => false,
            'published' => true,
            'vip' => true,
            'views' => 15470,
            'likes' => 1132,
            'created_at' => date(DATE_ATOM, strtotime('-4 days')),
            'episodes' => [
                seed_episode('ep-ceo-contrato-1', 1, 'Cláusula Um', 'A proposta chega cinco minutos antes da reunião.', true),
                seed_episode('ep-ceo-contrato-2', 2, 'Aliança Pública', 'O falso casal estreia diante dos investidores.', true),
            ],
        ],
        [
            'id' => 'drama-princesa-do-asfalto',
            'slug' => 'princesa-do-asfalto',
            'title' => 'Princesa do Asfalto',
            'subtitle' => 'Ela pilota para sobreviver e vence para lembrar quem é.',
            'description' => 'Depois de perder o nome da família, Bia entra em corridas clandestinas para pagar uma dívida e recuperar a oficina do pai.',
            'category' => 'Ação',
            'tags' => ['Ação', 'Superação', 'Juventude'],
            'age_rating' => '14+',
            'duration_text' => '7 min/ep',
            'cover_url' => 'https://images.unsplash.com/photo-1512316609839-ce289d3eba0a?auto=format&fit=crop&w=900&q=85',
            'backdrop_url' => 'https://images.unsplash.com/photo-1503376780353-7e6692767b70?auto=format&fit=crop&w=1400&q=85',
            'featured' => true,
            'published' => true,
            'vip' => true,
            'views' => 19840,
            'likes' => 1611,
            'created_at' => date(DATE_ATOM, strtotime('-6 days')),
            'episodes' => [
                seed_episode('ep-princesa-asfalto-1', 1, 'Largada', 'A primeira corrida cobra mais do que dinheiro.', true),
                seed_episode('ep-princesa-asfalto-2', 2, 'Motor Frio', 'Um rival descobre a fraqueza do carro.'),
                seed_episode('ep-princesa-asfalto-3', 3, 'Sem Freio', 'A dívida muda de dono no pior momento.'),
            ],
        ],
        [
            'id' => 'drama-segredos-de-magnolia',
            'slug' => 'segredos-de-magnolia',
            'title' => 'Segredos de Magnolia',
            'subtitle' => 'Toda família bonita tem uma porta trancada.',
            'description' => 'Uma fotógrafa volta para cobrir um casamento de elite e encontra provas de um desaparecimento antigo escondidas no álbum da noiva.',
            'category' => 'Mistério',
            'tags' => ['Mistério', 'Família', 'Casamento'],
            'age_rating' => '16+',
            'duration_text' => '13 min/ep',
            'cover_url' => 'https://images.unsplash.com/photo-1508214751196-bcfd4ca60f91?auto=format&fit=crop&w=900&q=85',
            'backdrop_url' => 'https://images.unsplash.com/photo-1519741497674-611481863552?auto=format&fit=crop&w=1400&q=85',
            'featured' => false,
            'published' => true,
            'vip' => true,
            'views' => 11720,
            'likes' => 904,
            'created_at' => date(DATE_ATOM, strtotime('-7 days')),
            'episodes' => [
                seed_episode('ep-magnolia-1', 1, 'Convite Dourado', 'O retorno para Magnolia começa com um envelope sem remetente.', true),
                seed_episode('ep-magnolia-2', 2, 'A Foto Rasgada', 'Uma imagem antiga contradiz a história oficial.'),
            ],
        ],
        [
            'id' => 'drama-ultimo-verao',
            'slug' => 'ultimo-verao',
            'title' => 'Último Verão',
            'subtitle' => 'Três amigos, uma promessa e uma despedida.',
            'description' => 'Na última semana antes da faculdade, um grupo de amigos encontra uma carta que muda o significado de todos os anos juntos.',
            'category' => 'Juventude',
            'tags' => ['Juventude', 'Amizade', 'Emoção'],
            'age_rating' => '10+',
            'duration_text' => '6 min/ep',
            'cover_url' => 'https://images.unsplash.com/photo-1496440737103-cd596325d314?auto=format&fit=crop&w=900&q=85',
            'backdrop_url' => 'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=1400&q=85',
            'featured' => false,
            'published' => true,
            'vip' => true,
            'views' => 9340,
            'likes' => 870,
            'created_at' => date(DATE_ATOM, strtotime('-9 days')),
            'episodes' => [
                seed_episode('ep-ultimo-verao-1', 1, 'A Carta', 'Uma caixa esquecida aparece no último domingo de férias.', true),
                seed_episode('ep-ultimo-verao-2', 2, 'Mapa da Praia', 'Os amigos seguem pistas que só eles entenderiam.', true),
            ],
        ],
    ];
}

function seed_catalog_page_dramas(): array
{
    $items = [
        ['aurora-secreta', 'Aurora Secreta', 'Uma chef descobre cartas antigas dentro do restaurante herdado.', 'Drama'],
        ['noiva-em-fuga', 'Noiva em Fuga', 'Um casamento luxuoso vira a primeira pista de uma mentira familiar.', 'Romance'],
        ['cidade-sem-nome', 'Cidade Sem Nome', 'Uma investigadora volta ao bairro onde ninguem usa o proprio sobrenome.', 'Suspense'],
        ['heranca-de-cristal', 'Heranca de Cristal', 'Duas irmas disputam a empresa que salvou e destruiu a familia.', 'Negocios'],
        ['chuva-de-verao', 'Chuva de Verao', 'Um reencontro na praia muda o ultimo mes antes da faculdade.', 'Juventude'],
    ];

    $dramas = [];
    foreach ($items as $index => [$slug, $title, $description, $category]) {
        $id = 'drama-' . $slug;
        $dramas[] = [
            'id' => $id,
            'slug' => $slug,
            'title' => $title,
            'subtitle' => $description,
            'description' => $description . ' Cada episodio foi criado para testar listagens e paginacao do catalogo.',
            'category' => $category,
            'tags' => [$category, 'Demo', 'Novo'],
            'age_rating' => $index % 2 === 0 ? '12+' : '14+',
            'duration_text' => (7 + $index) . ' min/ep',
            'cover_url' => 'https://images.unsplash.com/photo-1524504388940-b1c1722653e1?auto=format&fit=crop&w=900&q=85',
            'backdrop_url' => 'https://images.unsplash.com/photo-1519681393784-d120267933ba?auto=format&fit=crop&w=1400&q=85',
            'featured' => $index === 0,
            'published' => true,
            'vip' => true,
            'views' => 6200 + ($index * 910),
            'likes' => 430 + ($index * 75),
            'created_at' => date(DATE_ATOM, strtotime('-' . (10 + $index) . ' days')),
            'episodes' => [
                seed_episode('ep-' . $slug . '-1', 1, 'Piloto', 'Primeiro capitulo demo para validar o catalogo.', true),
                seed_episode('ep-' . $slug . '-2', 2, 'Virada', 'Segundo capitulo demo para testar estados VIP.', false),
            ],
        ];
    }

    return $dramas;
}

function seed_extra_notifications(): array
{
    $titles = [
        'Novo episodio VIP',
        'Ranking semanal',
        'Coins de check-in',
        'Drama em destaque',
        'Promocao trimestral',
        'Maratona de fim de semana',
        'Episodio gratis',
        'Conta premium',
        'Alerta de estreia',
        'Missao diaria',
        'Favoritos atualizados',
        'Recompensa liberada',
        'Pagamento aprovado',
        'Catalogo renovado',
    ];

    $notifications = [];
    foreach ($titles as $index => $title) {
        $notifications[] = [
            'id' => 'note_demo_' . str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
            'target' => $index % 5 === 0 ? 'premium' : 'all',
            'title' => $title,
            'message' => 'Aviso demo para validar listagem, contraste e paginacao no painel administrativo.',
            'created_at' => date(DATE_ATOM, strtotime('-' . ($index + 1) . ' hours')),
        ];
    }

    return $notifications;
}
