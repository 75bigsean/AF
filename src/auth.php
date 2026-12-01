<?php
declare(strict_types=1);

/**
 * Autenticação, sessão e autorização (RS01, RS02, RS03, RS08, RS10).
 */

/**
 * Hash descartável usado apenas para igualar o tempo de resposta quando o
 * e-mail informado não existe (mitiga enumeração de usuários por timing).
 */
const AUTH_DUMMY_HASH = '$2y$12$.0H99S6Qr.dsI1CYa1iqcezNB5pYsTeN9N18vZHFDPs1XRLtOuW7u';

function current_user(): ?array
{
    $user = $_SESSION['user'] ?? null;
    return is_array($user) ? $user : null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && ($user['perfil'] ?? '') === 'admin';
}

/**
 * Guard de páginas privadas (RS02): sempre no back-end, antes de qualquer
 * consulta ou renderização de dado sensível.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        flash('info', 'Faça login para continuar.');
        redirect('login');
    }
}

/**
 * Guard de área administrativa (RS03).
 */
function require_admin(): void
{
    require_login();

    if (!is_admin()) {
        render_error(403, 'Acesso restrito a administradores.');
        exit;
    }
}

/**
 * Valida credenciais sem revelar se o e-mail existe.
 * Retorna os dados públicos do usuário ou null.
 */
function authenticate(string $email, string $password): ?array
{
    $stmt = db()->prepare(
        'SELECT id, nome, email, password_hash, perfil FROM users WHERE email = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user === false) {
        password_verify($password, AUTH_DUMMY_HASH);
        return null;
    }

    if (!password_verify($password, (string) $user['password_hash'])) {
        return null;
    }

    // Migração transparente caso o algoritmo/custo padrão do PHP mude.
    if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $update = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $update->execute([$newHash, $user['id']]);
    }

    unset($user['password_hash']);

    return $user;
}

/**
 * Cria a sessão autenticada e previne fixação de sessão (RS08).
 */
function login_user(array $user): void
{
    session_regenerate_id(true);

    $_SESSION['user'] = [
        'id'     => (int) $user['id'],
        'nome'   => (string) $user['nome'],
        'email'  => (string) $user['email'],
        'perfil' => (string) $user['perfil'],
    ];

    // Token novo após a troca de privilégio de sessão.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Encerra a sessão no servidor e expira o cookie (RS08).
 */
function logout_user(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'] !== '' ? $params['path'] : '/',
            'domain'   => $params['domain'] ?? '',
            'secure'   => (bool) ($params['secure'] ?? false),
            'httponly' => (bool) ($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
}

/**
 * Cadastro público.
 *
 * O perfil é sempre gravado como 'funcionario' no SQL; qualquer campo
 * "perfil" enviado pelo cliente é ignorado (RS10).
 *
 * @return array{0: bool, 1: array<string, string>}
 */
function register_user(string $nome, string $email, string $senha, string $confirmacao): array
{
    $errors = [];

    $nomeLength = text_length($nome);
    if ($nomeLength < 3 || $nomeLength > 100) {
        $errors['nome'] = 'O nome deve ter entre 3 e 100 caracteres.';
    }

    if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Informe um e-mail válido (até 254 caracteres).';
    }

    // 72 bytes é o limite do bcrypt; acima disso a senha seria truncada.
    if (strlen($senha) < 8 || strlen($senha) > 72) {
        $errors['senha'] = 'A senha deve ter entre 8 e 72 caracteres.';
    }

    if ($senha !== $confirmacao) {
        $errors['senha_confirmacao'] = 'As senhas não conferem.';
    }

    if ($errors !== []) {
        return [false, $errors];
    }

    $hash = password_hash($senha, PASSWORD_DEFAULT);

    try {
        $stmt = db()->prepare(
            "INSERT INTO users (nome, email, password_hash, perfil) VALUES (?, ?, ?, 'funcionario')"
        );
        $stmt->execute([$nome, $email, $hash]);
    } catch (PDOException $e) {
        // SQLSTATE 23000 = violação de integridade (e-mail único).
        if ((string) $e->getCode() === '23000') {
            return [false, ['email' => 'Este e-mail já está cadastrado.']];
        }
        throw $e;
    }

    return [true, []];
}
