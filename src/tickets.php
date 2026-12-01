<?php
declare(strict_types=1);

/**
 * Regras de negócio dos chamados (RF03, RF04, RF05, RS06, RS09).
 *
 * Toda consulta feita para um funcionário inclui user_id na cláusula WHERE.
 * Recurso de terceiro retorna null (a rota responde 404, sem revelar o ID).
 */

const TICKET_CATEGORIES = ['hardware', 'software', 'rede', 'outros'];
const TICKET_PRIORITIES = ['baixa', 'media', 'alta'];
const TICKET_STATUSES = ['pendente', 'em_atendimento', 'resolvido'];

/** Máquina de estados única (RF04). */
const TICKET_TRANSITIONS = [
    'pendente'       => ['em_atendimento'],
    'em_atendimento' => ['resolvido'],
    'resolvido'      => [],
];

function ticket_category_label(string $value): string
{
    return match ($value) {
        'hardware' => 'Hardware',
        'software' => 'Software',
        'rede'     => 'Rede',
        default    => 'Outros',
    };
}

function ticket_priority_label(string $value): string
{
    return match ($value) {
        'baixa' => 'Baixa',
        'media' => 'Média',
        'alta'  => 'Alta',
        default => $value,
    };
}

function ticket_status_label(string $value): string
{
    return match ($value) {
        'pendente'       => 'Pendente',
        'em_atendimento' => 'Em atendimento',
        'resolvido'      => 'Resolvido',
        default          => $value,
    };
}

function ticket_status_class(string $value): string
{
    return match ($value) {
        'pendente'       => 'status-pendente',
        'em_atendimento' => 'status-atendimento',
        'resolvido'      => 'status-resolvido',
        default          => '',
    };
}

function ticket_priority_class(string $value): string
{
    return match ($value) {
        'baixa' => 'priority-baixa',
        'media' => 'priority-media',
        'alta'  => 'priority-alta',
        default => '',
    };
}

function ticket_is_pending(array $ticket): bool
{
    return ($ticket['status'] ?? '') === 'pendente';
}

function find_ticket(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT t.*, u.nome AS autor_nome, u.email AS autor_email
           FROM tickets t
           INNER JOIN users u ON u.id = t.user_id
          WHERE t.id = ?
          LIMIT 1'
    );
    $stmt->execute([$id]);
    $ticket = $stmt->fetch();

    return $ticket === false ? null : $ticket;
}

/**
 * Retorna o chamado somente se o usuário puder vê-lo. Admin vê todos;
 * funcionário vê apenas os próprios. Terceiro -> null (404).
 */
function find_ticket_for_user(int $id, array $user): ?array
{
    $ticket = find_ticket($id);
    if ($ticket === null) {
        return null;
    }

    if (($user['perfil'] ?? '') === 'admin') {
        return $ticket;
    }

    return (int) $ticket['user_id'] === (int) ($user['id'] ?? 0) ? $ticket : null;
}

/**
 * @return list<array<string, mixed>>
 */
function list_tickets_for_user(int $userId): array
{
    $stmt = db()->prepare(
        "SELECT t.*, u.nome AS autor_nome, u.email AS autor_email
           FROM tickets t
           INNER JOIN users u ON u.id = t.user_id
          WHERE t.user_id = ?
          ORDER BY CASE t.status
                     WHEN 'pendente' THEN 0
                     WHEN 'em_atendimento' THEN 1
                     ELSE 2
                   END,
                   t.updated_at DESC, t.id DESC"
    );
    $stmt->execute([$userId]);

    return $stmt->fetchAll();
}

/**
 * @return list<array<string, mixed>>
 */
function list_all_tickets(): array
{
    $stmt = db()->query(
        "SELECT t.*, u.nome AS autor_nome, u.email AS autor_email
           FROM tickets t
           INNER JOIN users u ON u.id = t.user_id
          ORDER BY CASE t.status
                     WHEN 'pendente' THEN 0
                     WHEN 'em_atendimento' THEN 1
                     ELSE 2
                   END,
                   t.updated_at DESC, t.id DESC"
    );

    return $stmt->fetchAll();
}

/**
 * Contadores por status. $userId null = contadores globais (admin).
 *
 * @return array{pendente:int, em_atendimento:int, resolvido:int, total:int}
 */
function ticket_counts(?int $userId = null): array
{
    $counts = [
        'pendente'       => 0,
        'em_atendimento' => 0,
        'resolvido'      => 0,
        'total'          => 0,
    ];

    $sql = 'SELECT status, COUNT(*) AS total FROM tickets';
    $params = [];
    if ($userId !== null) {
        $sql .= ' WHERE user_id = ?';
        $params[] = $userId;
    }
    $sql .= ' GROUP BY status';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    foreach ($stmt->fetchAll() as $row) {
        $status = (string) $row['status'];
        if (array_key_exists($status, $counts) && $status !== 'total') {
            $counts[$status] = (int) $row['total'];
            $counts['total'] += (int) $row['total'];
        }
    }

    return $counts;
}

/**
 * @return array<string, string>
 */
function validate_ticket_input(
    string $titulo,
    string $descricao,
    string $categoria,
    string $prioridade
): array {
    $errors = [];

    $tituloLength = text_length($titulo);
    if ($tituloLength < 3 || $tituloLength > 150) {
        $errors['titulo'] = 'O título deve ter entre 3 e 150 caracteres.';
    } elseif (strpos($titulo, "\0") !== false) {
        $errors['titulo'] = 'O título não pode conter caracteres nulos.';
    }

    $descricaoLength = text_length($descricao);
    if ($descricaoLength < 10 || $descricaoLength > 5000) {
        $errors['descricao'] = 'A descrição deve ter entre 10 e 5000 caracteres.';
    } elseif (strpos($descricao, "\0") !== false) {
        $errors['descricao'] = 'A descrição não pode conter caracteres nulos.';
    }

    if (!in_array($categoria, TICKET_CATEGORIES, true)) {
        $errors['categoria'] = 'Selecione uma categoria válida.';
    }

    if (!in_array($prioridade, TICKET_PRIORITIES, true)) {
        $errors['prioridade'] = 'Selecione uma prioridade válida.';
    }

    return $errors;
}

/**
 * @param array{titulo:string, descricao:string, categoria:string, prioridade:string} $data
 * @return array{0: bool, 1: array<string, string>, 2: int}
 */
function create_ticket(int $userId, array $data): array
{
    $errors = validate_ticket_input(
        $data['titulo'],
        $data['descricao'],
        $data['categoria'],
        $data['prioridade']
    );

    if ($errors !== []) {
        return [false, $errors, 0];
    }

    // Status e autor nunca vêm do cliente.
    $stmt = db()->prepare(
        "INSERT INTO tickets (user_id, titulo, descricao, categoria, prioridade, status)
         VALUES (?, ?, ?, ?, ?, 'pendente')"
    );
    $stmt->execute([
        $userId,
        $data['titulo'],
        $data['descricao'],
        $data['categoria'],
        $data['prioridade'],
    ]);

    return [true, [], (int) db()->lastInsertId()];
}

/**
 * Edição pelo dono, exclusivamente enquanto o chamado está pendente.
 *
 * @param array{titulo:string, descricao:string, categoria:string, prioridade:string} $data
 * @return array{0: bool, 1: array<string, string>}
 */
function update_own_ticket(int $id, int $userId, array $data): array
{
    $errors = validate_ticket_input(
        $data['titulo'],
        $data['descricao'],
        $data['categoria'],
        $data['prioridade']
    );

    if ($errors !== []) {
        return [false, $errors];
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            'SELECT status FROM tickets WHERE id = ? AND user_id = ? FOR UPDATE'
        );
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();

        if ($row === false) {
            $pdo->rollBack();
            return [false, ['geral' => 'Chamado não encontrado.']];
        }

        if ((string) $row['status'] !== 'pendente') {
            $pdo->rollBack();
            return [false, ['geral' => 'Somente chamados pendentes podem ser editados.']];
        }

        $update = $pdo->prepare(
            'UPDATE tickets
                SET titulo = ?, descricao = ?, categoria = ?, prioridade = ?
              WHERE id = ? AND user_id = ? AND status = \'pendente\''
        );
        $update->execute([
            $data['titulo'],
            $data['descricao'],
            $data['categoria'],
            $data['prioridade'],
            $id,
            $userId,
        ]);

        $pdo->commit();
        return [true, []];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * @return array{0: bool, 1: string}
 */
function delete_own_ticket(int $id, int $userId): array
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            'SELECT status FROM tickets WHERE id = ? AND user_id = ? FOR UPDATE'
        );
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();

        if ($row === false) {
            $pdo->rollBack();
            return [false, 'Chamado não encontrado.'];
        }

        if ((string) $row['status'] !== 'pendente') {
            $pdo->rollBack();
            return [false, 'Somente chamados pendentes podem ser excluídos.'];
        }

        $delete = $pdo->prepare('DELETE FROM tickets WHERE id = ? AND user_id = ?');
        $delete->execute([$id, $userId]);

        $pdo->commit();
        return [true, ''];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function delete_ticket_admin(int $id): bool
{
    $stmt = db()->prepare('DELETE FROM tickets WHERE id = ?');
    $stmt->execute([$id]);

    return $stmt->rowCount() > 0;
}

/**
 * Transição de status validada no servidor (RF04).
 *
 * @return array{0: bool, 1: string}
 */
function change_ticket_status(int $id, string $newStatus): array
{
    if (!in_array($newStatus, TICKET_STATUSES, true)) {
        return [false, 'Status inválido.'];
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare('SELECT status FROM tickets WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if ($row === false) {
            $pdo->rollBack();
            return [false, 'Chamado não encontrado.'];
        }

        $current = (string) $row['status'];

        if ($current === $newStatus) {
            $pdo->rollBack();
            return [false, 'O chamado já está neste status.'];
        }

        $allowed = TICKET_TRANSITIONS[$current] ?? [];
        if (!in_array($newStatus, $allowed, true)) {
            $pdo->rollBack();
            return [false, sprintf(
                'Transição inválida: %s → %s.',
                ticket_status_label($current),
                ticket_status_label($newStatus)
            )];
        }

        $update = $pdo->prepare('UPDATE tickets SET status = ? WHERE id = ?');
        $update->execute([$newStatus, $id]);

        $pdo->commit();
        return [true, ''];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * @return array{0: bool, 1: string}
 */
function reply_ticket(int $id, string $resposta): array
{
    $resposta = trim($resposta);
    $length = text_length($resposta);

    if ($length < 3 || $length > 5000) {
        return [false, 'A resposta deve ter entre 3 e 5000 caracteres.'];
    }

    if (strpos($resposta, "\0") !== false) {
        return [false, 'A resposta não pode conter caracteres nulos.'];
    }

    $stmt = db()->prepare('SELECT id FROM tickets WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    if ($stmt->fetchColumn() === false) {
        return [false, 'Chamado não encontrado.'];
    }

    $update = db()->prepare('UPDATE tickets SET resposta = ? WHERE id = ?');
    $update->execute([$resposta, $id]);

    return [true, ''];
}
