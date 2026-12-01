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
        $user = current_user();
        audit_log('access_denied', 'failure', (int) ($user['id'] ?? 0) ?: null, $user['email'] ?? null, [
            'route' => 'admin',
        ]);
        render_error(403, 'Acesso restrito a administradores.');
        exit;
    }
}

/**
 * Recarrega o usuário do banco a cada requisição. Isso revoga imediatamente
 * sessões de usuários excluídos/desativados e impede que um perfil antigo
 * (ex.: admin rebaixado para funcionário) continue autorizado (RS03/RS10).
 */
function refresh_session_user(): void
{
    $sessionUser = $_SESSION['user'] ?? null;
    if (!is_array($sessionUser) || empty($sessionUser['id'])) {
        return;
    }

    $stmt = db()->prepare(
        'SELECT id, nome, email, perfil, ativo, session_version
           FROM users
          WHERE id = ?
          LIMIT 1'
    );
    $stmt->execute([(int) $sessionUser['id']]);
    $row = $stmt->fetch();

    $sessionVersion = (int) ($_SESSION['session_version'] ?? -1);

    if ($row === false
        || (int) $row['ativo'] !== 1
        || (int) $row['session_version'] !== $sessionVersion
    ) {
        logout_user();
        redirect('login', ['expired' => 1]);
    }

    $_SESSION['user'] = [
        'id'     => (int) $row['id'],
        'nome'   => (string) $row['nome'],
        'email'  => (string) $row['email'],
        'perfil' => (string) $row['perfil'],
    ];
}

/**
 * Timeout de inatividade + timeout absoluto + rotação periódica do ID.
 */
function enforce_session_timeout(): void
{
    if (!is_array($_SESSION['user'] ?? null)) {
        return;
    }

    $now = time();
    $idleTimeout = (int) config('app', 'session_idle_timeout');
    $absoluteTimeout = (int) config('app', 'session_absolute_timeout');
    $regenerateInterval = (int) config('app', 'session_regenerate_interval');

    $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
    $createdAt = (int) ($_SESSION['created_at'] ?? 0);

    if (($lastActivity > 0 && ($now - $lastActivity) > $idleTimeout)
        || ($createdAt > 0 && ($now - $createdAt) > $absoluteTimeout)
    ) {
        logout_user();
        redirect('login', ['expired' => 1]);
    }

    $_SESSION['last_activity'] = $now;

    $regeneratedAt = (int) ($_SESSION['regenerated_at'] ?? 0);
    if ($regenerateInterval > 0 && $regeneratedAt > 0 && ($now - $regeneratedAt) > $regenerateInterval) {
        session_regenerate_id(true);
        $_SESSION['regenerated_at'] = $now;
    }
}

/**
 * Valida credenciais sem revelar se o e-mail existe.
 * Retorna os dados públicos do usuário ou null.
 */
function authenticate(string $email, string $password): ?array
{
    // Bcrypt rejeita byte NUL em algumas versões e trunca em 72 bytes; trate
    // como credencial inválida e mantenha o custo de tempo com um hash
    // descartável. O cadastro já rejeita esses casos.
    if (strpos($password, "\0") !== false || strlen($password) > 72) {
        password_verify('invalid-password', AUTH_DUMMY_HASH);
        return null;
    }

    $stmt = db()->prepare(
        'SELECT id, nome, email, password_hash, perfil, ativo, session_version
           FROM users
          WHERE email = ?
          LIMIT 1'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user === false) {
        password_verify($password, AUTH_DUMMY_HASH);
        return null;
    }

    $valid = password_verify($password, (string) $user['password_hash']);

    // Usuário desativado tem o mesmo tratamento de credencial inválida.
    if (!$valid || (int) $user['ativo'] !== 1) {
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

    $now = time();
    $_SESSION['user'] = [
        'id'     => (int) $user['id'],
        'nome'   => (string) $user['nome'],
        'email'  => (string) $user['email'],
        'perfil' => (string) $user['perfil'],
    ];
    $_SESSION['session_version'] = (int) ($user['session_version'] ?? 0);
    $_SESSION['created_at'] = $now;
    $_SESSION['last_activity'] = $now;
    $_SESSION['regenerated_at'] = $now;

    // Token novo após a troca de privilégio de sessão.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    try {
        $stmt = db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?');
        $stmt->execute([(int) $user['id']]);
    } catch (Throwable $e) {
        error_log('[chamados] falha ao atualizar last_login: ' . $e->getMessage());
    }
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
 * Política de senha (RS09). Mantém o mínimo de 8 caracteres do enunciado,
 * mas conta caracteres (não bytes), exige letra + número, rejeita controles,
 * NUL, senhas comuns e o excesso de 72 bytes do bcrypt.
 */
function password_validation_error(string $senha): ?string
{
    if (strpos($senha, "\0") !== false) {
        return 'A senha não pode conter caracteres nulos.';
    }

    if (preg_match('/[\x00-\x1F\x7F]/', $senha) === 1) {
        return 'A senha não pode conter caracteres de controle.';
    }

    if (text_length($senha) < 8) {
        return 'A senha deve ter pelo menos 8 caracteres.';
    }

    if (strlen($senha) > 72) {
        return 'A senha deve ter no máximo 72 bytes (limite do bcrypt).';
    }

    if (preg_match('/\p{L}/u', $senha) !== 1 || preg_match('/\d/', $senha) !== 1) {
        return 'A senha deve conter pelo menos uma letra e um número.';
    }

    $normalized = function_exists('mb_strtolower')
        ? mb_strtolower($senha, 'UTF-8')
        : strtolower($senha);

    $common = [
        '12345678', '123456789', '1234567890', 'password', 'password1',
        'senha123', 'senha1234', 'qwerty123', 'admin123', 'administrador',
        '11111111', 'abc12345', 'abcd1234', 'chamados',
    ];

    if (in_array($normalized, $common, true)) {
        return 'Escolha uma senha menos previsível.';
    }

    return null;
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
    } elseif (preg_match('/[\x00-\x1F\x7F]/', $nome) === 1) {
        $errors['nome'] = 'O nome não pode conter caracteres de controle.';
    }

    if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Informe um e-mail válido (até 254 caracteres).';
    }

    $passwordError = password_validation_error($senha);
    if ($passwordError !== null) {
        $errors['senha'] = $passwordError;
    }

    if ($senha !== $confirmacao) {
        $errors['senha_confirmacao'] = 'As senhas não conferem.';
    }

    if ($errors !== []) {
        return [false, $errors];
    }

    try {
        $hash = password_hash($senha, PASSWORD_DEFAULT);
    } catch (ValueError $e) {
        return [false, ['senha' => 'Não foi possível processar esta senha. Escolha outra.']];
    }

    try {
        $stmt = db()->prepare(
            "INSERT INTO users (nome, email, password_hash, perfil) VALUES (?, ?, ?, 'funcionario')"
        );
        $stmt->execute([$nome, $email, $hash]);
    } catch (PDOException $e) {
        // SQLSTATE 23000 = violação de integridade (e-mail único).
        if ((string) $e->getCode() === '23000') {
            // Mensagem genérica: não confirma a existência do e-mail.
            audit_log('register', 'failure', null, $email, ['reason' => 'duplicate_email']);
            return [false, ['geral' => 'Não foi possível concluir o cadastro. Verifique os dados e tente novamente.']];
        }
        throw $e;
    }

    return [true, []];
}

/**
 * Janela/configuração da limitação de tentativas de login.
 */
function login_window_start(): string
{
    $minutes = max(1, (int) config('app', 'login_window_minutes'));
    return date('Y-m-d H:i:s', time() - ($minutes * 60));
}

function login_is_throttled(string $email): bool
{
    $windowStart = login_window_start();

    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > ?'
    );
    $stmt->execute([$email, $windowStart]);
    $emailFailures = (int) $stmt->fetchColumn();

    if ($emailFailures >= max(1, (int) config('app', 'login_max_email'))) {
        return true;
    }

    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > ?'
    );
    $stmt->execute([client_ip(), $windowStart]);
    $ipFailures = (int) $stmt->fetchColumn();

    return $ipFailures >= max(1, (int) config('app', 'login_max_ip'));
}

function record_login_failure(string $email): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO login_attempts (email, ip) VALUES (?, ?)'
        );
        $stmt->execute([$email, client_ip()]);

        // Retenção curta: evita crescimento indefinido da tabela.
        $cutoff = date('Y-m-d H:i:s', time() - 86400);
        $cleanup = db()->prepare('DELETE FROM login_attempts WHERE attempted_at < ?');
        $cleanup->execute([$cutoff]);
    } catch (Throwable $e) {
        error_log('[chamados] falha ao registrar tentativa de login: ' . $e->getMessage());
    }
}

function clear_login_failures(string $email): void
{
    try {
        $stmt = db()->prepare('DELETE FROM login_attempts WHERE email = ?');
        $stmt->execute([$email]);
    } catch (Throwable $e) {
        error_log('[chamados] falha ao limpar tentativas de login: ' . $e->getMessage());
    }
}
