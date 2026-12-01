<?php
declare(strict_types=1);

/**
 * Front controller — Sistema de Chamados.
 *
 * Fluxo: rota -> guard/CSRF -> validação -> regra de negócio -> view.
 * Rotas por query string (?r=...) para funcionar sem mod_rewrite.
 */

define('CHAMADOS_APP', true);

require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/audit.php';
require __DIR__ . '/../src/csrf.php';
require __DIR__ . '/../src/auth.php';
require __DIR__ . '/../src/tickets.php';

$debug = (bool) config('app', 'debug');
date_default_timezone_set('America/Sao_Paulo');

error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('display_errors', $debug ? '1' : '0');
header_remove('X-Powered-By');

// Produção: redireciona HTTP -> HTTPS antes de qualquer conteúdo.
if (config('app', 'force_https') && !is_https()) {
    $host = (string) config('app', 'canonical_host');
    if ($host === '') {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?? 'localhost';
    if ($host === '') {
        $host = 'localhost';
    }
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    header('Location: https://' . $host . $uri, true, 301);
    exit;
}

// Cabeçalhos defensivos (defesa em profundidade).
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header(
    "Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; " .
    "frame-ancestors 'none'; object-src 'none'; img-src 'self' data:; style-src 'self'"
);
header('Cross-Origin-Opener-Policy: same-origin');
header('Cross-Origin-Resource-Policy: same-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
header('Cache-Control: no-store');

if (is_https()) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    $cookiePath = base_path();

    // use_strict_mode impede que um ID de sessão inventado seja adotado.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    session_name('chamados_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $cookiePath === '' ? '/' : $cookiePath,
        'domain'   => '',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Timeout e revalidação do usuário no banco a cada requisição.
enforce_session_timeout();
refresh_session_user();

$route = $_GET['r'] ?? 'home';
$route = is_string($route) ? $route : 'home';
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    switch ($route) {
        // ------------------------------------------------------------------
        // Público
        // ------------------------------------------------------------------
        case 'home':
            require_method(['GET', 'HEAD']);
            if (is_logged_in()) {
                redirect(is_admin() ? 'admin.dashboard' : 'dashboard');
            }
            redirect('login');
            break;

        case 'register':
            if (is_logged_in()) {
                redirect(is_admin() ? 'admin.dashboard' : 'dashboard');
            }

            require_method(['GET', 'HEAD', 'POST']);

            $errors = [];
            $old = ['nome' => '', 'email' => ''];

            if ($method === 'POST') {
                csrf_verify();

                $nome = post('nome');
                $email = normalize_email(post('email'));
                $senha = post_raw('senha');
                $confirmacao = post_raw('senha_confirmacao');
                $old = ['nome' => $nome, 'email' => $email];

                [$ok, $errors] = register_user($nome, $email, $senha, $confirmacao);

                if ($ok) {
                    audit_log('register', 'success', null, $email);
                    flash('success', 'Cadastro realizado com sucesso. Faça login para continuar.');
                    redirect('login');
                }

                audit_log('register', 'failure', null, $email, ['fields' => array_keys($errors)]);
            }

            render('register', [
                'pageTitle' => 'Criar conta',
                'errors'    => $errors,
                'old'       => $old,
            ]);
            break;

        case 'login':
            if (is_logged_in()) {
                redirect(is_admin() ? 'admin.dashboard' : 'dashboard');
            }

            require_method(['GET', 'HEAD', 'POST']);

            $errors = [];
            $old = ['email' => ''];

            if ($method === 'POST') {
                csrf_verify();

                $email = normalize_email(post('email'));
                $senha = post_raw('senha');
                $old = ['email' => $email];

                if ($email === '' || $senha === '') {
                    $errors['geral'] = 'Informe e-mail e senha.';
                    audit_log('login', 'failure', null, $email, ['reason' => 'campos_vazios']);
                } elseif (login_is_throttled($email)) {
                    http_response_code(429);
                    $errors['geral'] = 'Muitas tentativas. Aguarde alguns minutos e tente novamente.';
                    audit_log('login', 'failure', null, $email, ['reason' => 'throttled']);
                } else {
                    $user = authenticate($email, $senha);

                    if ($user === null) {
                        record_login_failure($email);
                        audit_log('login', 'failure', null, $email, ['reason' => 'credenciais_invalidas']);
                        // Mensagem genérica: não revela se o e-mail existe.
                        $errors['geral'] = 'E-mail ou senha inválidos.';
                    } else {
                        clear_login_failures($email);
                        login_user($user);
                        audit_log('login', 'success', (int) $user['id'], (string) $user['email']);
                        flash('success', 'Bem-vindo(a), ' . $user['nome'] . '!');
                        redirect($user['perfil'] === 'admin' ? 'admin.dashboard' : 'dashboard');
                    }
                }
            }

            render('login', [
                'pageTitle' => 'Entrar',
                'errors'    => $errors,
                'old'       => $old,
            ]);
            break;

        // ------------------------------------------------------------------
        // Sessão
        // ------------------------------------------------------------------
        case 'logout':
            require_method(['POST']);
            csrf_verify();

            $user = current_user();
            audit_log(
                'logout',
                'success',
                (int) ($user['id'] ?? 0) ?: null,
                $user['email'] ?? null
            );
            logout_user();
            redirect('login', ['bye' => 1]);
            break;

        // ------------------------------------------------------------------
        // Área do funcionário
        // ------------------------------------------------------------------
        case 'dashboard':
            require_method(['GET', 'HEAD']);
            require_login();

            if (is_admin()) {
                redirect('admin.dashboard');
            }

            $user = current_user();
            $userId = (int) $user['id'];

            render('dashboard', [
                'pageTitle' => 'Meu painel',
                'user'      => $user,
                'tickets'   => list_tickets_for_user($userId),
                'counts'    => ticket_counts($userId),
            ]);
            break;

        case 'tickets.new':
            require_login();
            require_method(['GET', 'HEAD', 'POST']);

            $user = current_user();
            $errors = [];
            $data = [
                'titulo'     => '',
                'descricao'  => '',
                'categoria'  => 'hardware',
                'prioridade' => 'media',
            ];

            if ($method === 'POST') {
                csrf_verify();

                $data = [
                    'titulo'     => post('titulo'),
                    'descricao'  => post('descricao'),
                    'categoria'  => post('categoria'),
                    'prioridade' => post('prioridade'),
                ];

                [$ok, $errors, $id] = create_ticket((int) $user['id'], $data);

                if ($ok) {
                    audit_log('ticket_create', 'success', (int) $user['id'], (string) $user['email'], [
                        'ticket_id' => $id,
                    ]);
                    flash('success', 'Chamado aberto com sucesso.');
                    redirect('tickets.show', ['id' => $id]);
                }

                audit_log('ticket_create', 'failure', (int) $user['id'], (string) $user['email'], [
                    'fields' => array_keys($errors),
                ]);
            }

            render('ticket_form', [
                'pageTitle' => 'Abrir chamado',
                'mode'      => 'create',
                'ticket'    => null,
                'data'      => $data,
                'errors'    => $errors,
            ]);
            break;

        case 'tickets.show':
            require_login();
            require_method(['GET', 'HEAD']);

            $user = current_user();
            $id = int_param('id');
            if ($id === 0) {
                render_error(404, 'Chamado não encontrado.');
                break;
            }

            $ticket = find_ticket_for_user($id, $user);
            if ($ticket === null) {
                // 404 para não confirmar a existência de recurso de terceiro (RS06).
                render_error(404, 'Chamado não encontrado.');
                break;
            }

            render('ticket_show', [
                'pageTitle' => 'Chamado #' . $id,
                'user'      => $user,
                'ticket'    => $ticket,
                'isAdmin'   => is_admin(),
            ]);
            break;

        case 'tickets.edit':
            require_login();
            require_method(['GET', 'HEAD', 'POST']);

            $user = current_user();
            $id = int_param('id');
            if ($id === 0) {
                render_error(404, 'Chamado não encontrado.');
                break;
            }

            $ticket = find_ticket($id);
            if ($ticket === null) {
                render_error(404, 'Chamado não encontrado.');
                break;
            }

            // Edição de conteúdo é exclusiva do dono; terceiro (inclusive admin
            // nesta tela) recebe 404 para não confirmar o ID.
            if ((int) $ticket['user_id'] !== (int) $user['id']) {
                render_error(404, 'Chamado não encontrado.');
                break;
            }

            if (!ticket_is_pending($ticket)) {
                render_error(403, 'Somente chamados pendentes podem ser editados.');
                break;
            }

            $errors = [];
            $data = [
                'titulo'     => (string) $ticket['titulo'],
                'descricao'  => (string) $ticket['descricao'],
                'categoria'  => (string) $ticket['categoria'],
                'prioridade' => (string) $ticket['prioridade'],
            ];

            if ($method === 'POST') {
                csrf_verify();

                $data = [
                    'titulo'     => post('titulo'),
                    'descricao'  => post('descricao'),
                    'categoria'  => post('categoria'),
                    'prioridade' => post('prioridade'),
                ];

                [$ok, $errors] = update_own_ticket($id, (int) $user['id'], $data);

                if ($ok) {
                    audit_log('ticket_update', 'success', (int) $user['id'], (string) $user['email'], [
                        'ticket_id' => $id,
                    ]);
                    flash('success', 'Chamado atualizado com sucesso.');
                    redirect('tickets.show', ['id' => $id]);
                }

                audit_log('ticket_update', 'failure', (int) $user['id'], (string) $user['email'], [
                    'ticket_id' => $id,
                    'fields'    => array_keys($errors),
                ]);
            }

            render('ticket_form', [
                'pageTitle' => 'Editar chamado #' . $id,
                'mode'      => 'edit',
                'ticket'    => $ticket,
                'data'      => $data,
                'errors'    => $errors,
            ]);
            break;

        case 'tickets.delete':
            require_login();
            require_method(['POST']);
            csrf_verify();

            $user = current_user();
            $id = int_param('id', 'post');
            if ($id === 0) {
                render_error(404, 'Chamado não encontrado.');
                break;
            }

            $ticket = find_ticket($id);
            if ($ticket === null) {
                render_error(404, 'Chamado não encontrado.');
                break;
            }

            if (is_admin()) {
                $deleted = delete_ticket_admin($id);
                audit_log('ticket_delete', $deleted ? 'success' : 'failure', (int) $user['id'], (string) $user['email'], [
                    'ticket_id' => $id,
                    'as_admin'  => true,
                ]);
                flash($deleted ? 'success' : 'error', $deleted ? 'Chamado excluído.' : 'Chamado não encontrado.');
                redirect('admin.dashboard');
            }

            if ((int) $ticket['user_id'] !== (int) $user['id']) {
                render_error(404, 'Chamado não encontrado.');
                break;
            }

            [$ok, $message] = delete_own_ticket($id, (int) $user['id']);
            audit_log('ticket_delete', $ok ? 'success' : 'failure', (int) $user['id'], (string) $user['email'], [
                'ticket_id' => $id,
                'reason'    => $ok ? null : $message,
            ]);

            if ($ok) {
                flash('success', 'Chamado excluído com sucesso.');
                redirect('dashboard');
            }

            flash('error', $message);
            redirect('tickets.show', ['id' => $id]);
            break;

        // ------------------------------------------------------------------
        // Área administrativa
        // ------------------------------------------------------------------
        case 'admin.dashboard':
        case 'admin.tickets':
            require_method(['GET', 'HEAD']);
            require_admin();

            render('admin_dashboard', [
                'pageTitle' => 'Painel administrativo',
                'user'      => current_user(),
                'tickets'   => list_all_tickets(),
                'counts'    => ticket_counts(null),
            ]);
            break;

        case 'admin.status':
            require_admin();
            require_method(['POST']);
            csrf_verify();

            $user = current_user();
            $id = int_param('id', 'post');
            if ($id === 0) {
                render_error(404, 'Chamado não encontrado.');
                break;
            }

            $newStatus = post('status');
            [$ok, $message] = change_ticket_status($id, $newStatus);

            audit_log('ticket_status', $ok ? 'success' : 'failure', (int) $user['id'], (string) $user['email'], [
                'ticket_id' => $id,
                'status'    => $newStatus,
                'reason'    => $ok ? null : $message,
            ]);

            flash($ok ? 'success' : 'error', $ok ? 'Status atualizado.' : $message);
            redirect('tickets.show', ['id' => $id]);
            break;

        case 'admin.reply':
            require_admin();
            require_method(['POST']);
            csrf_verify();

            $user = current_user();
            $id = int_param('id', 'post');
            if ($id === 0) {
                render_error(404, 'Chamado não encontrado.');
                break;
            }

            [$ok, $message] = reply_ticket($id, post('resposta'));

            audit_log('ticket_reply', $ok ? 'success' : 'failure', (int) $user['id'], (string) $user['email'], [
                'ticket_id' => $id,
                'reason'    => $ok ? null : $message,
            ]);

            flash($ok ? 'success' : 'error', $ok ? 'Resposta registrada.' : $message);
            redirect('tickets.show', ['id' => $id]);
            break;

        default:
            render_error(404, 'Página não encontrada.');
    }
} catch (Throwable $e) {
    error_log(sprintf(
        '[chamados] %s em %s:%d',
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    ));

    render_error(
        500,
        $debug
            ? 'Erro interno: ' . $e->getMessage()
            : 'Erro interno. Tente novamente mais tarde.'
    );
}
