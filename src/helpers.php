<?php
declare(strict_types=1);

/**
 * Carrega a configuração uma única vez.
 */
function config(string $section, ?string $key = null): mixed
{
    static $config = null;

    if ($config === null) {
        $config = require __DIR__ . '/config.php';
    }

    $value = $config[$section] ?? null;
    if ($key !== null && is_array($value)) {
        return $value[$key] ?? null;
    }

    return $value;
}

/**
 * Escape de saída (RS05). Use em TODA variável impressa em HTML.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Caminho base da aplicação, com suporte a subdiretório (ex.: /AF/public).
 */
function base_path(): string
{
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    return $dir === '/' || $dir === '.' ? '' : rtrim($dir, '/');
}

function url(string $route = 'dashboard', array $params = []): string
{
    $query = http_build_query(['r' => $route] + $params);
    return base_path() . '/index.php?' . $query;
}

function asset(string $file): string
{
    return base_path() . '/assets/' . ltrim($file, '/');
}

function redirect(string $route, array $params = []): void
{
    header('Location: ' . url($route, $params), true, 302);
    exit;
}

/**
 * Campo de formulário já normalizado (trim).
 */
function post(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/**
 * Campo de formulário sem trim — usado em senhas.
 */
function post_raw(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function normalize_email(string $email): string
{
    $email = trim($email);
    return function_exists('mb_strtolower') ? mb_strtolower($email, 'UTF-8') : strtolower($email);
}

function flash(string $type, string $message): void
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function consume_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($flashes) ? $flashes : [];
}

function field_error(array $errors, string $field): ?string
{
    return isset($errors[$field]) ? (string) $errors[$field] : null;
}

/**
 * Renderiza uma view dentro do layout.
 * O nome da view é fixo no código; basename() é defesa extra.
 */
function render(string $view, array $data = []): void
{
    $view = basename($view);
    $data['view'] = $view;
    extract($data, EXTR_SKIP);
    require __DIR__ . '/views/layout.php';
}

function render_error(int $status, string $message): void
{
    http_response_code($status);
    render('error', [
        'pageTitle' => 'Erro ' . $status,
        'status'    => $status,
        'message'   => $message,
    ]);
}
