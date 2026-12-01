<?php
if (!defined('CHAMADOS_APP')) {
    http_response_code(404);
    exit;
}

/** @var string $mode */
/** @var array<string, mixed>|null $ticket */
/** @var array{titulo:string, descricao:string, categoria:string, prioridade:string} $data */
/** @var array<string, string> $errors */

$isEdit = $mode === 'edit' && is_array($ticket);
$action = $isEdit
    ? url('tickets.edit', ['id' => (int) $ticket['id']])
    : url('tickets.new');
$cancel = $isEdit
    ? url('tickets.show', ['id' => (int) $ticket['id']])
    : url('dashboard');
?>
<section class="card form-card">
    <p class="eyebrow"><?= $isEdit ? 'Editar chamado' : 'Novo chamado' ?></p>
    <h1><?= $isEdit ? 'Editar chamado #' . e((string) $ticket['id']) : 'Abrir chamado' ?></h1>
    <p class="muted">
        <?= $isEdit
            ? 'Somente chamados pendentes podem ser editados pelo autor.'
            : 'O chamado nasce como pendente e será atendido pela equipe de suporte.' ?>
    </p>

    <?php if ($msg = field_error($errors, 'geral')): ?>
        <div class="alert alert-error" role="alert"><?= e($msg) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e($action) ?>" class="stack">
        <?= csrf_field() ?>

        <div class="field">
            <label for="titulo">Título</label>
            <input id="titulo" name="titulo" type="text" maxlength="150" required
                   value="<?= e($data['titulo']) ?>">
            <p class="hint">Entre 3 e 150 caracteres.</p>
            <?php if ($msg = field_error($errors, 'titulo')): ?>
                <p class="field-error"><?= e($msg) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="descricao">Descrição</label>
            <textarea id="descricao" name="descricao" rows="8" maxlength="5000" required><?= e($data['descricao']) ?></textarea>
            <p class="hint">Entre 10 e 5000 caracteres. Descreva o problema e o que já foi tentado.</p>
            <?php if ($msg = field_error($errors, 'descricao')): ?>
                <p class="field-error"><?= e($msg) ?></p>
            <?php endif; ?>
        </div>

        <div class="field-row">
            <div class="field">
                <label for="categoria">Categoria</label>
                <select id="categoria" name="categoria" required>
                    <?php foreach (TICKET_CATEGORIES as $category): ?>
                        <option value="<?= e($category) ?>" <?= $data['categoria'] === $category ? 'selected' : '' ?>>
                            <?= e(ticket_category_label($category)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($msg = field_error($errors, 'categoria')): ?>
                    <p class="field-error"><?= e($msg) ?></p>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="prioridade">Prioridade</label>
                <select id="prioridade" name="prioridade" required>
                    <?php foreach (TICKET_PRIORITIES as $priority): ?>
                        <option value="<?= e($priority) ?>" <?= $data['prioridade'] === $priority ? 'selected' : '' ?>>
                            <?= e(ticket_priority_label($priority)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($msg = field_error($errors, 'prioridade')): ?>
                    <p class="field-error"><?= e($msg) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="button"><?= $isEdit ? 'Salvar alterações' : 'Abrir chamado' ?></button>
            <a class="button button-secondary" href="<?= e($cancel) ?>">Cancelar</a>
        </div>
    </form>
</section>
