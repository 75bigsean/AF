<?php
if (!defined('CHAMADOS_APP')) {
    http_response_code(404);
    exit;
}

/** @var array<string, string> $errors */
/** @var array<string, string> $old */
?>
<section class="auth-card card">
    <p class="eyebrow">Primeiro acesso</p>
    <h1>Criar conta</h1>
    <p class="muted">
        O cadastro público cria sempre um perfil de <strong>funcionário</strong>.
        Contas de administrador são provisionadas apenas pelo script de inicialização.
    </p>

    <?php if ($msg = field_error($errors, 'geral')): ?>
        <div class="alert alert-error" role="alert"><?= e($msg) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('register')) ?>" class="stack">
        <?= csrf_field() ?>

        <div class="field">
            <label for="nome">Nome completo</label>
            <input id="nome" name="nome" type="text" maxlength="100" required
                   autocomplete="name" value="<?= e($old['nome'] ?? '') ?>">
            <?php if ($msg = field_error($errors, 'nome')): ?>
                <p class="field-error"><?= e($msg) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="email">E-mail</label>
            <input id="email" name="email" type="email" maxlength="254" required
                   autocomplete="email" value="<?= e($old['email'] ?? '') ?>">
            <?php if ($msg = field_error($errors, 'email')): ?>
                <p class="field-error"><?= e($msg) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="senha">Senha</label>
            <input id="senha" name="senha" type="password" minlength="8" maxlength="72" required
                   autocomplete="new-password">
            <p class="hint">Entre 8 e 72 caracteres, com pelo menos uma letra e um número.</p>
            <?php if ($msg = field_error($errors, 'senha')): ?>
                <p class="field-error"><?= e($msg) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="senha_confirmacao">Confirmar senha</label>
            <input id="senha_confirmacao" name="senha_confirmacao" type="password"
                   minlength="8" maxlength="72" required autocomplete="new-password">
            <?php if ($msg = field_error($errors, 'senha_confirmacao')): ?>
                <p class="field-error"><?= e($msg) ?></p>
            <?php endif; ?>
        </div>

        <button type="submit" class="button">Criar conta</button>
    </form>

    <p class="switch">Já tem conta? <a href="<?= e(url('login')) ?>">Entrar</a></p>
</section>
