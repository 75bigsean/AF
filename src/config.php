<?php
declare(strict_types=1);

/**
 * Configuração da aplicação.
 *
 * Precedência: variáveis de ambiente > src/config.local.php > padrões abaixo.
 *
 * Os padrões usam o usuário de aplicação `chamados_app`, criado por
 * database/schema.sql com apenas SELECT/INSERT/UPDATE/DELETE no schema
 * `chamados`. NUNCA use root na aplicação.
 *
 * Credenciais reais NÃO devem ser versionadas: copie
 * src/config.local.php.example para src/config.local.php (ignorado pelo Git)
 * e/ou defina DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, APP_DEBUG,
 * FORCE_HTTPS, TRUST_PROXY e CANONICAL_HOST no ambiente.
 */
$config = [
    'app' => [
        'name'  => 'Chamados',
        'debug' => false,

        // Produção: FORCE_HTTPS=1 e TRUST_PROXY=1 atrás de proxy TLS confiável.
        'force_https'    => false,
        'trust_proxy'    => false,
        'canonical_host' => '',

        // Sessão: 30 min de inatividade, 8 h absolutas, rotação a cada 15 min.
        'session_idle_timeout'         => 1800,
        'session_absolute_timeout'     => 28800,
        'session_regenerate_interval'  => 900,

        // Limitação de tentativas de login.
        'login_window_minutes' => 15,
        'login_max_email'      => 5,
        'login_max_ip'         => 20,
    ],
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => '3306',
        'name'    => 'chamados',
        'user'    => 'chamados_app',
        'pass'    => 'Chamados_App@2026!',
        'charset' => 'utf8mb4',
    ],
];

// Sobrescritas locais opcionais (arquivo ignorado pelo Git).
$localFile = __DIR__ . '/config.local.php';
if (is_file($localFile)) {
    $local = require $localFile;
    if (is_array($local)) {
        $config = array_replace_recursive($config, $local);
    }
}

// Variáveis de ambiente têm precedência final.
$envString = static function (string $name) use (&$config): void {
    $value = getenv($name);
    if ($value === false || $value === '') {
        return;
    }

    switch ($name) {
        case 'APP_DEBUG':
            $config['app']['debug'] = filter_var($value, FILTER_VALIDATE_BOOL);
            break;
        case 'FORCE_HTTPS':
            $config['app']['force_https'] = filter_var($value, FILTER_VALIDATE_BOOL);
            break;
        case 'TRUST_PROXY':
            $config['app']['trust_proxy'] = filter_var($value, FILTER_VALIDATE_BOOL);
            break;
        case 'CANONICAL_HOST':
            $config['app']['canonical_host'] = $value;
            break;
        case 'DB_HOST':
            $config['db']['host'] = $value;
            break;
        case 'DB_PORT':
            $config['db']['port'] = $value;
            break;
        case 'DB_NAME':
            $config['db']['name'] = $value;
            break;
        case 'DB_USER':
            $config['db']['user'] = $value;
            break;
        case 'DB_PASS':
            $config['db']['pass'] = $value;
            break;
    }
};

foreach ([
    'APP_DEBUG', 'FORCE_HTTPS', 'TRUST_PROXY', 'CANONICAL_HOST',
    'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS',
] as $envName) {
    $envString($envName);
}

return $config;
