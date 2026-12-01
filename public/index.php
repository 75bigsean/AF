<?php
declare(strict_types=1);

/**
 * Front controller — Sistema de Chamados.
 *
 * Fluxo: rota -> guard/CSRF -> regra de negócio -> view.
 * Rotas por query string (?r=...) para funcionar sem mod_rewrite.
 */

require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/csrf.php';
require __DIR__ . '/../src/auth.php';

$debug = (bool) config('app', 'debug');
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('display_errors', $debug ? '1' : '0');

// Cabeçalhos defensivos (defesa em profundidade).
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header(
    "Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; " .
    "frame-ancestors 'none'; img-src 'self' data:; style-src 'self'"
);
header('Cache-Control: no-store');

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
    $cookiePath = base_path();

    // use_strict_mode impede que um ID de sessão inventado seja adotado.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('chamados_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $cookiePath === '' ? '/' : $cookiePath,
        'domain'   => '',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$route = $_GET['r'] ?? 'home';
$route = is_string($route) ? $route : 'home';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    switch ($route) {
        // ------------------------------------------------------------------
        // Público
        // ------------------------------------------------------------------
        case 'home':
            redirect(is_logged_in() ? 'dashboard' : 'login');
            break;

        case 'register':
            if (is_logged_in()) {
                redirect(is_admin() ? 'admin.dashboard' : 'dashboard');
            }

            if (!in_array($method, ['GET', 'POST'], true)) {
                render_error(405, 'Método não permitido.');
                break;
            }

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
                    flash('success', 'Cadastro realizado com sucesso. Faça login para continuar.');
                    redirect('login');
                }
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

            if (!in_array($method, ['GET', 'POST'], true)) {
                render_error(405, 'Método não permitido.');
                break;
            }

            $errors = [];
            $old = ['email' => ''];

            if ($method === 'POST') {
                csrf_verify();

                $email = normalize_email(post('email'));
                $senha = post_raw('senha');
                $old = ['email' => $email];

                if ($email === '' || $senha === '') {
                    $errors['geral'] = 'Informe e-mail e senha.';
                } else {
                    $user = authenticate($email, $senha);

                    if ($user === null) {
                        // Mensagem genérica: não revela se o e-mail existe.
                        $errors['geral'] = 'E-mail ou senha inválidos.';
                    } else {
                        login_user($user);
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
            if ($method !== 'POST') {
                render_error(405, 'Método não permitido.');
                break;
            }

            csrf_verify();
            logout_user();
            redirect('login', ['bye' => 1]);
            break;

        // ------------------------------------------------------------------
        // Áreas privadas
        // ------------------------------------------------------------------
        case 'dashboard':
            require_login();
            render('dashboard', [
                'pageTitle'  => 'Meu painel',
                'user'       => current_user(),
                'adminPanel' => false,
            ]);
            break;

        case 'admin.dashboard':
            require_admin();
            render('dashboard', [
                'pageTitle'  => 'Painel administrativo',
                'user'       => current_user(),
                'adminPanel' => true,
            ]);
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
