<?php
/** @var string $view */
$current = current_user();
$flashes = consume_flashes();
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= e($pageTitle ?? 'Chamados') ?> · Chamados</title>
    <link rel="stylesheet" href="<?= e(asset('style.css')) ?>">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="<?= e(url(is_logged_in() ? 'dashboard' : 'login')) ?>">
            <span class="brand-mark" aria-hidden="true">C</span>
            Chamados
        </a>

        <nav class="nav" aria-label="Navegação principal">
            <?php if ($current !== null): ?>
                <span class="whoami">
                    <?= e($current['nome']) ?>
                    <span class="badge <?= ($current['perfil'] ?? '') === 'admin' ? 'badge-admin' : 'badge-user' ?>">
                        <?= e($current['perfil'] ?? '') ?>
                    </span>
                </span>
                <a class="nav-link" href="<?= e(url('dashboard')) ?>">Painel</a>
                <form method="post" action="<?= e(url('logout')) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="link-button">Sair</button>
                </form>
            <?php else: ?>
                <a class="nav-link" href="<?= e(url('login')) ?>">Entrar</a>
                <a class="nav-link" href="<?= e(url('register')) ?>">Criar conta</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="container">
    <?php foreach ($flashes as $flash): ?>
        <?php
        $type = is_array($flash) && in_array($flash['type'] ?? '', ['success', 'error', 'info'], true)
            ? $flash['type']
            : 'info';
        ?>
        <div class="alert alert-<?= e($type) ?>" role="status">
            <?= e((string) ($flash['message'] ?? '')) ?>
        </div>
    <?php endforeach; ?>

    <?php require __DIR__ . '/' . $view . '.php'; ?>
</main>

<footer class="footer">
    <div class="footer-inner">
        MVP acadêmico · PHP + MySQL · Segurança verificada no servidor
    </div>
</footer>
</body>
</html>
