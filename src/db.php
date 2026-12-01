<?php
declare(strict_types=1);

/**
 * Conexão PDO única (RS04).
 *
 * - ERRMODE_EXCEPTION: falhas de SQL viram exceção, nunca resultado silencioso.
 * - EMULATE_PREPARES = false: o MySQL recebe prepared statements de verdade.
 * - Toda query da aplicação usa placeholders (?), nunca concatenação.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = config('db');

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
    ]);

    return $pdo;
}
