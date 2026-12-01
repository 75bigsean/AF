<?php
declare(strict_types=1);

/**
 * Proteção CSRF (RS07).
 *
 * Um token aleatório por sessão é incluído em todo formulário que altera
 * estado e comparado com hash_equals() no servidor. Requisições sem token,
 * com token vazio ou de outra sessão recebem 403 e não executam a ação.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    $expected = csrf_token();

    if (!is_string($sent) || $sent === '' || !hash_equals($expected, $sent)) {
        $user = $_SESSION['user'] ?? null;
        audit_log(
            'csrf',
            'failure',
            is_array($user) ? (int) ($user['id'] ?? 0) ?: null : null,
            is_array($user) ? ($user['email'] ?? null) : null
        );
        render_error(403, 'Requisição inválida ou expirada. Recarregue a página e tente novamente.');
        exit;
    }
}
