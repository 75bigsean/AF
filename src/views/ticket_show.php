<?php
if (!defined('CHAMADOS_APP')) {
    http_response_code(404);
    exit;
}

/** @var array{id:int, nome:string, email:string, perfil:string} $user */
/** @var array<string, mixed> $ticket */
/** @var bool $isAdmin */

$isOwner = (int) $ticket['user_id'] === (int) $user['id'];
$isPending = ticket_is_pending($ticket);
$canEdit = $isOwner && $isPending;
$canDelete = $isAdmin || $canEdit;
$nextStatuses = TICKET_TRANSITIONS[(string) $ticket['status']] ?? [];
$showUrl = url('tickets.show', ['id' => (int) $ticket['id']]);
?>
<section class="card hero ticket-hero">
    <div class="section-head">
        <div>
            <p class="eyebrow">Chamado #<?= e((string) $ticket['id']) ?></p>
            <h1><?= e((string) $ticket['titulo']) ?></h1>
        </div>
        <div class="ticket-badges">
            <span class="pill <?= e(ticket_status_class((string) $ticket['status'])) ?>">
                <?= e(ticket_status_label((string) $ticket['status'])) ?>
            </span>
            <span class="pill <?= e(ticket_priority_class((string) $ticket['prioridade'])) ?>">
                Prioridade <?= e(ticket_priority_label((string) $ticket['prioridade'])) ?>
            </span>
        </div>
    </div>

    <dl class="meta-grid">
        <div>
            <dt>Categoria</dt>
            <dd><?= e(ticket_category_label((string) $ticket['categoria'])) ?></dd>
        </div>
        <div>
            <dt>Aberto em</dt>
            <dd><?= e(format_datetime((string) $ticket['created_at'])) ?></dd>
        </div>
        <div>
            <dt>Atualizado em</dt>
            <dd><?= e(format_datetime((string) $ticket['updated_at'])) ?></dd>
        </div>
        <div>
            <dt>Autor</dt>
            <dd>
                <?= e((string) $ticket['autor_nome']) ?>
                <?php if ($isAdmin): ?>
                    <span class="muted small">(<?= e((string) $ticket['autor_email']) ?>)</span>
                <?php endif; ?>
            </dd>
        </div>
    </dl>
</section>

<section class="card">
    <h2>Descrição</h2>
    <div class="prose"><?= nl2br(e((string) $ticket['descricao'])) ?></div>
</section>

<section class="card">
    <h2>Resposta do suporte</h2>
    <?php if ($ticket['resposta'] === null || $ticket['resposta'] === ''): ?>
        <p class="muted">Ainda não há resposta para este chamado.</p>
    <?php else: ?>
        <div class="prose"><?= nl2br(e((string) $ticket['resposta'])) ?></div>
    <?php endif; ?>
</section>

<?php if ($isAdmin): ?>
    <section class="card">
        <h2>Ações de atendimento</h2>

        <?php if ($nextStatuses !== []): ?>
            <form method="post" action="<?= e(url('admin.status')) ?>" class="inline-actions">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= e((string) $ticket['id']) ?>">
                <label for="status">Próximo status</label>
                <select id="status" name="status" required>
                    <?php foreach ($nextStatuses as $status): ?>
                        <option value="<?= e($status) ?>"><?= e(ticket_status_label($status)) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button button-small">Atualizar status</button>
            </form>
        <?php else: ?>
            <p class="muted">Este chamado está resolvido; não há novas transições de status.</p>
        <?php endif; ?>

        <form method="post" action="<?= e(url('admin.reply')) ?>" class="stack">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= e((string) $ticket['id']) ?>">
            <div class="field">
                <label for="resposta">Resposta ao autor</label>
                <textarea id="resposta" name="resposta" rows="6" maxlength="5000" required><?= e((string) ($ticket['resposta'] ?? '')) ?></textarea>
                <p class="hint">Entre 3 e 5000 caracteres. A resposta fica visível ao autor.</p>
            </div>
            <div class="form-actions">
                <button type="submit" class="button">Salvar resposta</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php if ($canEdit || $canDelete): ?>
    <section class="card">
        <h2>Gerenciar chamado</h2>
        <?php if ($canEdit): ?>
            <p class="muted">Como autor, você pode editar ou excluir este chamado enquanto ele está pendente.</p>
            <div class="form-actions">
                <a class="button button-secondary" href="<?= e(url('tickets.edit', ['id' => (int) $ticket['id']])) ?>">
                    Editar
                </a>
            </div>
        <?php elseif (!$isAdmin): ?>
            <p class="muted">Este chamado já saiu de pendente; edição e exclusão pelo autor não estão disponíveis.</p>
        <?php endif; ?>

        <?php if ($canDelete): ?>
            <form method="post" action="<?= e(url('tickets.delete')) ?>" class="danger-zone">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= e((string) $ticket['id']) ?>">
                <p class="muted">
                    <?= $isAdmin
                        ? 'Como administrador, você pode excluir este chamado em qualquer status.'
                        : 'A exclusão é definitiva e só é permitida enquanto o chamado está pendente.' ?>
                </p>
                <button type="submit" class="button button-danger">Excluir chamado</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<p>
    <a class="button button-secondary" href="<?= e($isAdmin ? url('admin.dashboard') : url('dashboard')) ?>">
        Voltar à lista
    </a>
</p>
