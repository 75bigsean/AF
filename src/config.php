<?php
declare(strict_types=1);

/**
 * Configuração da aplicação.
 *
 * Credenciais reais NÃO devem ser versionadas. Os valores abaixo servem para
 * o ambiente local (XAMPP/MariaDB) e podem ser sobrescritos por variáveis de
 * ambiente: DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS e APP_DEBUG.
 */
return [
    'app' => [
        'name'  => 'Chamados',
        'debug' => filter_var(getenv('APP_DEBUG') ?: '0', FILTER_VALIDATE_BOOL),
    ],
    'db' => [
        'host'    => getenv('DB_HOST') ?: '127.0.0.1',
        'port'    => getenv('DB_PORT') ?: '3306',
        'name'    => getenv('DB_NAME') ?: 'chamados',
        'user'    => getenv('DB_USER') ?: 'root',
        'pass'    => getenv('DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],
];
