<?php
if (!defined('CHAMADOS_APP')) {
    http_response_code(404);
    exit;
}

/** @var array<string, string> $errors */
/** @var array<string, string> $old */
$bye = isset($_GET['bye']);
$expired = isset($_GET['expired']);
?>
<section class="auth-card card">
    <p class="eyebrow">Área restrita</p>
    <h1>Entrar</h1>
    <p class="muted">Acesse com o e-mail e a senha cadastrados.</p>

    <?php if ($bye): ?>
        <div class="alert alert-success" role="status">Sessão encerrada com sucesso.</div>
    <?php endif; ?>

    <?php if ($expired): ?>
        <div class="alert alert-info" role="status">
            Sua sessão expirou ou foi revogada. Entre novamente.
        </div>
    <?php endif; ?>

    <?php if ($msg = field_error($errors, 'geral')): ?>
        <div class="alert alert-error" role="alert"><?= e($msg) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('login')) ?>" class="stack">
        <?= csrf_field() ?>

        <div class="field">
            <label for="email">E-mail</label>
            <input id="email" name="email" type="email" maxlength="254" required
                   autocomplete="username" value="<?= e($old['email'] ?? '') ?>">
        </div>

        <div class="field">
            <label for="senha">Senha</label>
            <input id="senha" name="senha" type="password" required autocomplete="current-password">
        </div>

        <button type="submit" class="button">Entrar</button>
    </form>

    <p class="switch">Ainda não tem conta? <a href="<?= e(url('register')) ?>">Cadastre-se</a></p>
</section>
