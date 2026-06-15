<?php

$user = current_user();
$settings = reward_settings();
$shop = array_values(array_filter($settings['reward_shop'] ?? [], static fn (array $item): bool => (bool) ($item['active'] ?? true)));
$missions = array_values(array_filter($settings['missions'] ?? [], static fn (array $mission): bool => (bool) ($mission['active'] ?? true)));
$checkedToday = ($user['last_checkin'] ?? '') === today();
$checkinStreak = user_checkin_streak($user);
$nextCheckinDay = $checkedToday ? $checkinStreak : (($checkinStreak > 0 && $checkinStreak < 7) ? $checkinStreak + 1 : 1);
$checkinReward = (int) ($settings['checkin_days'][$nextCheckinDay - 1] ?? 0);
?>

<section class="wallet-card">
    <div>
        <span class="eyebrow">Carteira</span>
        <h1 class="wallet-balance" data-coin-balance><?= coin_amount((int) ($user['coins'] ?? 0)) ?></h1>
        <p><?= user_is_premium($user) ? 'Seu Premium esta ativo.' : 'Use coins para liberar dias VIP.' ?></p>
    </div>
    <form method="post" action="<?= e(action_url('checkin')) ?>" data-async-form="checkin">
        <?= csrf_field() ?>
        <button class="btn primary checkin-button" type="submit" data-checkin-button <?= ($checkedToday || !$settings['enabled']) ? 'disabled' : '' ?>>
            <span data-checkin-button-label><?= $checkedToday ? 'Coletado hoje' : 'Check-in +' ?></span><?= ($checkedToday || !$settings['enabled']) ? '' : coin_amount($checkinReward, 'coin-amount compact checkin-reward-amount') ?>
        </button>
    </form>
</section>

<section class="content-section">
    <div class="section-title">
        <h2>Check-in diario</h2>
        <span data-checkin-status><?= $settings['enabled'] ? 'Dia ' . $nextCheckinDay . ' pronto' : 'Desativado' ?></span>
    </div>
    <div class="checkin-grid" data-checkin-grid>
        <?php for ($day = 1; $day <= 7; $day++): ?>
            <?php $isDone = $checkedToday && $day <= $checkinStreak; ?>
            <div class="<?= $isDone ? 'done' : '' ?>" data-checkin-day="<?= $day ?>">
                <strong><?= $day ?></strong>
                <span><?= coin_amount((int) ($settings['checkin_days'][$day - 1] ?? 0), 'coin-amount compact') ?></span>
            </div>
        <?php endfor; ?>
    </div>
</section>

<section class="content-section">
    <div class="section-title">
        <h2>Missoes</h2>
        <span>Engajamento</span>
    </div>
    <div class="mission-list">
        <?php foreach ($missions as $mission): ?>
            <?php
                $missionId = (string) ($mission['id'] ?? '');
                $missionReady = mission_requirement_met($user, $missionId);
                $missionDone = user_completed_mission_today($user, $missionId);
            ?>
            <form class="mission-card" method="post" action="<?= e(action_url('claim_mission')) ?>" data-async-form="mission" data-mission-id="<?= e($missionId) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="mission_id" value="<?= e($missionId) ?>">
                <div>
                    <strong><?= e($mission['title']) ?></strong>
                    <p><?= e($mission['subtitle']) ?></p>
                </div>
                <div class="mission-reward">
                    <?= coin_amount((int) ($mission['coins'] ?? 0), 'coin-amount compact') ?>
                    <button class="btn compact" type="submit" <?= ($missionDone || !$missionReady || !$settings['enabled']) ? 'disabled' : '' ?>>
                        <?= $missionDone ? 'Coletada' : ($missionReady ? 'Coletar' : 'Pendente') ?>
                    </button>
                </div>
            </form>
        <?php endforeach; ?>
        <?php if (!$missions): ?>
            <div class="empty-state compact"><p>Nenhuma missao ativa no momento.</p></div>
        <?php endif; ?>
    </div>
</section>

<section class="content-section">
    <div class="section-title">
        <h2>Loja VIP</h2>
        <span>Troque coins por acesso</span>
    </div>
    <div class="plan-grid">
        <?php foreach ($shop as $item): ?>
            <?php $canRedeem = (int) ($user['coins'] ?? 0) >= (int) ($item['cost'] ?? 0); ?>
            <form class="plan-card" method="post" action="<?= e(action_url('redeem_reward')) ?>" data-async-form="redeem" data-cost="<?= e((int) $item['cost']) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="shop_id" value="<?= e($item['id']) ?>">
                <h3><?= e($item['title']) ?></h3>
                <p><?= (int) $item['days'] ?> dias de Premium</p>
                <strong><?= coin_amount((int) $item['cost'], 'coin-amount compact') ?></strong>
                <button class="btn compact" type="submit" <?= ($canRedeem && $settings['enabled']) ? '' : 'disabled' ?>><?= $canRedeem ? 'Trocar' : 'Coins insuficientes' ?></button>
            </form>
        <?php endforeach; ?>
        <?php if (!$shop): ?>
            <div class="empty-state compact"><p>Nenhum item ativo na loja.</p></div>
        <?php endif; ?>
    </div>
</section>
