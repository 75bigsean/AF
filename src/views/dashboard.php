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
    <p class="eyebrow">Área do funcionário</p>
    <h1>Olá, <?= e($user['nome']) ?>.</h1>
    <p class="muted">
        Sessão autenticada como <strong><?= e($user['perfil']) ?></strong>
        (<?= e($user['email']) ?>).
    </p>
    <p>
        <a class="button" href="<?= e(url('tickets.new')) ?>">Abrir novo chamado</a>
    </p>
</section>

<section class="stats-grid" aria-label="Contadores dos meus chamados">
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
        <h2>Meus chamados</h2>
        <span class="tag"><?= e((string) $counts['total']) ?> no total</span>
    </div>

    <?php if ($tickets === []): ?>
        <p class="muted">Você ainda não abriu nenhum chamado.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Título</th>
                    <th>Categoria</th>
                    <th>Prioridade</th>
                    <th>Status</th>
                    <th>Atualizado</th>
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
                        </td>
                        <td><?= e(ticket_category_label((string) $ticket['categoria'])) ?></td>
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
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
