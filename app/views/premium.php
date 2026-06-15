<?php

$plans = array_values(array_filter(db()['plans'] ?? [], static fn (array $plan): bool => (bool) ($plan['active'] ?? true)));
$user = current_user();
?>

<section class="premium-hero">
    <span class="eyebrow">Premium</span>
    <h1>Desbloqueie todos os episodios VIP</h1>
    <p>Planos conectados ao Mercado Pago quando o gateway estiver ativo. Configure o checkout no admin para receber pagamentos reais.</p>
    <div class="meta-row">
        <span>Episodios VIP</span>
        <span>Continuacao automatica</span>
        <?php if (false): // Recompensas/moedas ocultas temporariamente. ?>
            <span>Recompensas</span>
        <?php endif; ?>
    </div>
</section>

<section class="content-section">
    <div class="plan-grid">
        <?php foreach ($plans as $plan): ?>
            <form class="plan-card premium" method="post" action="<?= e(action_url('premium_checkout')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="plan_id" value="<?= e($plan['id']) ?>">
                <span><?= e($plan['title']) ?></span>
                <h2><?= money($plan['price']) ?></h2>
                <p><?= e($plan['description']) ?></p>
                <ul>
                    <?php foreach ($plan['benefits'] ?? [] as $benefit): ?>
                        <li><?= e($benefit) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($user): ?>
                    <button class="btn primary full" type="submit">Assinar</button>
                <?php else: ?>
                    <a class="btn primary full" href="<?= e(url('login')) ?>">Entrar para assinar</a>
                <?php endif; ?>
            </form>
        <?php endforeach; ?>
    </div>
</section>
