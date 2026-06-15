<section class="auth-page">
    <div class="auth-copy">
        <span class="eyebrow">Cadastro</span>
        <h1>Crie sua conta</h1>
        <p>Crie sua conta, toque no botao + e adicione o app ao celular para liberar seu VIP gratis.</p>
    </div>

    <form class="form-card" method="post" action="<?= e(action_url('register')) ?>">
        <?= csrf_field() ?>
        <label>Nome
            <input type="text" name="name" placeholder="Seu nome" required>
        </label>
        <label>Email
            <input type="email" name="email" placeholder="seuemail@dominio.com" required>
        </label>
        <label>Senha
            <input type="password" name="password" minlength="6" placeholder="mínimo 6 caracteres" required>
        </label>
        <button class="btn primary full" type="submit">Criar conta</button>
        <a class="btn soft full" href="<?= e(url('login')) ?>">Já tenho conta</a>
    </form>
</section>
