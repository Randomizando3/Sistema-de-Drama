<section class="auth-page">
    <div class="auth-copy">
        <span class="eyebrow">Acesso</span>
        <h1>Bem-vindo de volta</h1>
        <p>Entre para continuar episodios, salvar favoritos e ativar seu bonus de VIP gratis pelo app.</p>
        <div class="demo-credentials">
            <strong>Admin local</strong>
            <span><?= e((string) env('ADMIN_EMAIL')) ?> / <?= e((string) env('ADMIN_PASSWORD')) ?></span>
            <strong>Usuário local</strong>
            <span><?= e((string) env('USER_EMAIL')) ?> / <?= e((string) env('USER_PASSWORD')) ?></span>
        </div>
    </div>

    <form class="form-card" method="post" action="<?= e(action_url('login')) ?>">
        <?= csrf_field() ?>
        <label>Email
            <input type="email" name="email" placeholder="seuemail@dominio.com" required>
        </label>
        <label>Senha
            <input type="password" name="password" placeholder="sua senha" required>
        </label>
        <button class="btn primary full" type="submit">Entrar</button>
        <a class="btn soft full" href="<?= e(url('register')) ?>">Criar conta</a>
    </form>
</section>
