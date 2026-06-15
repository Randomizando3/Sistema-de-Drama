<?php

declare(strict_types=1);

function mercado_pago_ready(): bool
{
    $settings = mercado_pago_settings();
    $token = (string) ($settings['access_token'] ?? '');

    return (bool) ($settings['enabled'] ?? false)
        && $token !== ''
        && $token !== 'TEST-CHANGE-ME'
        && function_exists('curl_init');
}

function mercado_pago_settings(): array
{
    $stored = db()['settings']['mercado_pago'] ?? [];
    $envToken = (string) env('MERCADO_PAGO_ACCESS_TOKEN', '');
    $token = (string) ($stored['access_token'] ?? $envToken);
    $appUrl = rtrim((string) ($stored['app_url'] ?? env('APP_URL', '')), '/');

    return [
        'enabled' => (bool) ($stored['enabled'] ?? ($envToken !== '' && $envToken !== 'TEST-CHANGE-ME')),
        'public_key' => (string) ($stored['public_key'] ?? env('MERCADO_PAGO_PUBLIC_KEY', '')),
        'access_token' => $token,
        'webhook_secret' => (string) ($stored['webhook_secret'] ?? env('MERCADO_PAGO_WEBHOOK_SECRET', '')),
        'app_url' => $appUrl,
        'sandbox' => (bool) ($stored['sandbox'] ?? true),
    ];
}

function mercado_pago_webhook_url(?array $settings = null): string
{
    $settings ??= mercado_pago_settings();
    $appUrl = rtrim((string) ($settings['app_url'] ?? ''), '/');
    if ($appUrl === '') {
        return '';
    }

    $params = ['action' => 'mercado_pago_webhook'];
    $secret = (string) ($settings['webhook_secret'] ?? '');
    if ($secret !== '' && $secret !== 'change-me') {
        $params['secret'] = $secret;
    }

    return $appUrl . '/index.php?' . http_build_query($params);
}

function create_mercado_pago_preference(array $plan, array $user): ?string
{
    if (!mercado_pago_ready()) {
        return null;
    }

    $settings = mercado_pago_settings();
    $appUrl = rtrim((string) ($settings['app_url'] ?? ''), '/');
    $returnUrl = $appUrl !== '' ? $appUrl . '/index.php?action=payment_return' : '';
    $externalReference = $user['id'] . ':' . $plan['id'] . ':' . time();

    $payload = [
        'items' => [[
            'title' => app_name() . ' - ' . $plan['title'],
            'quantity' => 1,
            'currency_id' => 'BRL',
            'unit_price' => (float) $plan['price'],
        ]],
        'payer' => [
            'name' => $user['name'] ?? '',
            'email' => $user['email'] ?? '',
        ],
        'external_reference' => $externalReference,
        'metadata' => [
            'user_id' => $user['id'] ?? '',
            'plan_id' => $plan['id'] ?? '',
        ],
        'back_urls' => [
            'success' => $returnUrl,
            'failure' => $returnUrl,
            'pending' => $returnUrl,
        ],
        'auto_return' => 'approved',
    ];

    $webhookUrl = mercado_pago_webhook_url($settings);
    if ($webhookUrl !== '') {
        $payload['notification_url'] = $webhookUrl;
    }

    $ch = curl_init('https://api.mercadopago.com/checkout/preferences');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $settings['access_token'],
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $status < 200 || $status >= 300) {
        return null;
    }

    $data = json_decode((string) $response, true);

    return $data['init_point'] ?? null;
}

function mercado_pago_fetch_payment(string $paymentId): ?array
{
    if (!mercado_pago_ready() || $paymentId === '') {
        return null;
    }

    $settings = mercado_pago_settings();
    $ch = curl_init('https://api.mercadopago.com/v1/payments/' . rawurlencode($paymentId));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $settings['access_token'],
            'Content-Type: application/json',
        ],
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $status < 200 || $status >= 300) {
        return null;
    }

    $data = json_decode((string) $response, true);

    return is_array($data) ? $data : null;
}

function sync_mercado_pago_payment(string $paymentId, string $source = 'return'): array
{
    $payment = mercado_pago_fetch_payment($paymentId);
    if (!$payment) {
        return ['ok' => false, 'approved' => false, 'message' => 'Pagamento Mercado Pago nao encontrado.'];
    }

    $paymentCode = 'mp_' . (string) ($payment['id'] ?? $paymentId);
    $status = (string) ($payment['status'] ?? 'unknown');
    $externalReference = (string) ($payment['external_reference'] ?? '');
    $metadata = is_array($payment['metadata'] ?? null) ? $payment['metadata'] : [];

    $referenceParts = explode(':', $externalReference);
    $userId = (string) ($metadata['user_id'] ?? ($referenceParts[0] ?? ''));
    $planId = (string) ($metadata['plan_id'] ?? ($referenceParts[1] ?? ''));
    $plan = db_plan($planId);
    $amount = (float) ($payment['transaction_amount'] ?? ($plan['price'] ?? 0));
    $approved = $status === 'approved';
    $premiumGranted = false;

    db_mutate(static function (array &$database) use ($paymentCode, $paymentId, $status, $externalReference, $userId, $planId, $plan, $amount, $source, $approved, &$premiumGranted): void {
        $wasApproved = false;
        $found = false;
        foreach ($database['payments'] as &$row) {
            if (($row['id'] ?? '') !== $paymentCode) {
                continue;
            }

            $wasApproved = str_contains((string) ($row['status'] ?? ''), 'approved');
            $row = array_merge($row, [
                'user_id' => $userId,
                'plan_id' => $planId,
                'amount' => $amount,
                'status' => 'mp_' . $status,
                'external_reference' => $externalReference,
                'gateway_payment_id' => (string) $paymentId,
                'gateway' => 'mercado_pago',
                'source' => $source,
                'updated_at' => now_iso(),
            ]);
            $found = true;
            break;
        }
        unset($row);

        if (!$found) {
            $database['payments'][] = [
                'id' => $paymentCode,
                'user_id' => $userId,
                'plan_id' => $planId,
                'amount' => $amount,
                'status' => 'mp_' . $status,
                'external_reference' => $externalReference,
                'gateway_payment_id' => (string) $paymentId,
                'gateway' => 'mercado_pago',
                'source' => $source,
                'created_at' => now_iso(),
                'updated_at' => now_iso(),
            ];
        }

        if (!$approved || $wasApproved || !$plan) {
            return;
        }

        foreach ($database['users'] as &$user) {
            if (($user['id'] ?? '') !== $userId) {
                continue;
            }

            $base = user_is_premium($user)
                ? (premium_until_timestamp($user) ?? time())
                : time();
            $user['premium_until'] = date('Y-m-d', strtotime('+' . (int) ($plan['period_days'] ?? 0) . ' days', $base));
            $premiumGranted = true;
            break;
        }
    });

    return [
        'ok' => true,
        'approved' => $approved,
        'premium_granted' => $premiumGranted,
        'message' => $approved ? 'Pagamento aprovado.' : 'Pagamento registrado como ' . $status . '.',
    ];
}

function add_premium_days(string $userId, int $days): void
{
    db_mutate(static function (array &$database) use ($userId, $days): void {
        foreach ($database['users'] as &$user) {
            if (($user['id'] ?? '') !== $userId) {
                continue;
            }

            $base = user_is_premium($user)
                ? (premium_until_timestamp($user) ?? time())
                : time();

            $user['premium_until'] = date('Y-m-d', strtotime('+' . $days . ' days', $base));
            break;
        }
    });
}

function add_premium_minutes(string $userId, int $minutes): ?string
{
    $premiumUntil = null;

    db_mutate(static function (array &$database) use ($userId, $minutes, &$premiumUntil): void {
        foreach ($database['users'] as &$user) {
            if (($user['id'] ?? '') !== $userId) {
                continue;
            }

            $currentUntil = premium_until_timestamp($user);
            $base = $currentUntil && $currentUntil > time() ? $currentUntil : time();
            $user['premium_until'] = date(DATE_ATOM, strtotime('+' . max(1, $minutes) . ' minutes', $base));
            $premiumUntil = $user['premium_until'];
            break;
        }
        unset($user);
    });

    return $premiumUntil;
}
