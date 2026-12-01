<?php
declare(strict_types=1);

/**
 * Conexão PDO única (RS04).
 *
 * - ERRMODE_EXCEPTION: falhas de SQL viram exceção, nunca resultado silencioso.
 * - EMULATE_PREPARES = false: o MySQL recebe prepared statements de verdade.
 * - Toda query da aplicação usa placeholders (?), nunca concatenação.
 * - A aplicação recusa conectar como root: use o usuário `chamados_app`
 *   criado por database/schema.sql (somente DML no schema chamados).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = config('db');
    $user = strtolower((string) ($db['user'] ?? ''));

    if ($user === 'root') {
        throw new RuntimeException(
            'Configuração insegura: a aplicação não deve conectar como root. ' .
            'Use o usuário chamados_app criado por database/schema.sql.'
        );
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $db['host'],
        $db['port'],
        $db['name'],
        $db['charset']
    );

    $pdo = new PDO($dsn, (string) $db['user'], (string) $db['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_PERSISTENT         => false,
    ]);

    return $pdo;
}
