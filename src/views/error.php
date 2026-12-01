<?php
if (!defined('CHAMADOS_APP')) {
    http_response_code(404);
    exit;
}

/** @var int $status */
/** @var string $message */
$title = match ($status) {
    403 => 'Acesso negado',
    404 => 'Página não encontrada',
    405 => 'Método não permitido',
    422 => 'Dados inválidos',
    429 => 'Muitas tentativas',
    default => 'Algo deu errado',
};
?>
<section class="card auth-card">
    <p class="eyebrow">Erro <?= e((string) $status) ?></p>
    <h1><?= e($title) ?></h1>
    <p class="muted"><?= e($message) ?></p>
    <p>
        <a class="button" href="<?= e(url(is_logged_in() ? 'dashboard' : 'login')) ?>">Voltar</a>
    </p>
</section>
