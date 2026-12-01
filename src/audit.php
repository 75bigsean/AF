<?php
declare(strict_types=1);

/**
 * Auditoria de eventos de segurança (RS03/RS07/RS08 e hardening).
 *
 * Nunca registre senha, hash, token CSRF ou conteúdo integral de formulário.
 * O logger falha silenciosamente (com error_log) para não derrubar a
 * requisição caso a tabela de auditoria esteja indisponível.
 */

function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

    // Só confie em cabeçalhos de proxy quando isso for configurado
    // explicitamente (TRUST_PROXY=1) e o proxy for controlado.
    if (config('app', 'trust_proxy')) {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        if (is_string($forwarded) && $forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                $ip = $first;
            }
        }
    }

    return substr($ip, 0, 45);
}

/**
 * @param array<string, scalar|null> $details
 */
function audit_log(
    string $event,
    string $outcome = 'success',
    ?int $userId = null,
    ?string $email = null,
    array $details = []
): void {
    $outcome = $outcome === 'failure' ? 'failure' : 'success';
    $event = substr(preg_replace('/[^a-z0-9_.-]/i', '_', $event) ?? 'event', 0, 60);
    $email = $email !== null ? substr($email, 0, 254) : null;

    $detailText = null;
    if ($details !== []) {
        $encoded = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($encoded)) {
            $detailText = substr($encoded, 0, 1000);
        }
    }

    try {
        $stmt = db()->prepare(
            'INSERT INTO audit_log (user_id, email, event, outcome, ip, user_agent, details)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $email,
            $event,
            $outcome,
            client_ip(),
            substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            $detailText,
        ]);
    } catch (Throwable $e) {
        error_log('[chamados] audit_log falhou: ' . $e->getMessage());
    }
}
