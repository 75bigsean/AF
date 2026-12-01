<?php
if (!defined('CHAMADOS_APP')) {
    http_response_code(404);
    exit;
}

/** @var array{id:int, nome:string, email:string, perfil:string} $user */
/** @var list<array<string, mixed>> $tickets */
/** @var array{pendente:int, em_atendimento:int, resolvido:int, total:int} $counts */
?>
<section class="card hero">
    <p class="eyebrow">Administração</p>
    <h1>Painel administrativo</h1>
    <p class="muted">
        Olá, <?= e($user['nome']) ?>. Todos os chamados, com autor identificado.
    </p>
    <p>
        <a class="button" href="<?= e(url('tickets.new')) ?>">Abrir chamado</a>
    </p>
</section>

<section class="stats-grid" aria-label="Contadores globais">
    <article class="stat-card">
        <span class="stat-label">Pendentes</span>
        <strong class="stat-value"><?= e((string) $counts['pendente']) ?></strong>
    </article>
    <article class="stat-card">
        <span class="stat-label">Em atendimento</span>
        <strong class="stat-value"><?= e((string) $counts['em_atendimento']) ?></strong>
    </article>
    <article class="stat-card">
        <span class="stat-label">Resolvidos</span>
        <strong class="stat-value"><?= e((string) $counts['resolvido']) ?></strong>
    </article>
    <article class="stat-card stat-total">
        <span class="stat-label">Total</span>
        <strong class="stat-value"><?= e((string) $counts['total']) ?></strong>
    </article>
</section>

<section class="card">
    <div class="section-head">
        <h2>Todos os chamados</h2>
        <span class="tag"><?= e((string) $counts['total']) ?> no total</span>
    </div>

    <?php if ($tickets === []): ?>
        <p class="muted">Nenhum chamado cadastrado.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Título</th>
                    <th>Autor</th>
                    <th>Prioridade</th>
                    <th>Status</th>
                    <th>Atualizado</th>
                    <th>Ação</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($tickets as $ticket): ?>
                    <tr>
                        <td><?= e((string) $ticket['id']) ?></td>
                        <td>
                            <a href="<?= e(url('tickets.show', ['id' => (int) $ticket['id']])) ?>">
                                <?= e((string) $ticket['titulo']) ?>
                            </a>
                            <div class="muted small">
                                <?= e(ticket_category_label((string) $ticket['categoria'])) ?>
                            </div>
                        </td>
                        <td>
                            <?= e((string) $ticket['autor_nome']) ?>
                            <div class="muted small"><?= e((string) $ticket['autor_email']) ?></div>
                        </td>
                        <td>
                            <span class="pill <?= e(ticket_priority_class((string) $ticket['prioridade'])) ?>">
                                <?= e(ticket_priority_label((string) $ticket['prioridade'])) ?>
                            </span>
                        </td>
                        <td>
                            <span class="pill <?= e(ticket_status_class((string) $ticket['status'])) ?>">
                                <?= e(ticket_status_label((string) $ticket['status'])) ?>
                            </span>
                        </td>
                        <td class="nowrap"><?= e(format_datetime((string) $ticket['updated_at'])) ?></td>
                        <td>
                            <a class="button button-small" href="<?= e(url('tickets.show', ['id' => (int) $ticket['id']])) ?>">
                                Ver
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
