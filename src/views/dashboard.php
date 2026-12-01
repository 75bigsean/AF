<?php
/** @var array{id:int, nome:string, email:string, perfil:string} $user */
/** @var bool $adminPanel */
?>
<section class="card hero">
    <p class="eyebrow"><?= $adminPanel ? 'Administração' : 'Área do funcionário' ?></p>
    <h1>Olá, <?= e($user['nome']) ?>.</h1>
    <p class="muted">
        Sessão autenticada como <strong><?= e($user['perfil']) ?></strong>
        (<?= e($user['email']) ?>).
    </p>
    <p class="muted">
        <?= $adminPanel
            ? 'Este é o ponto de partida do painel administrativo.'
            : 'Este é o ponto de partida do painel do funcionário.' ?>
        Os chamados entram no próximo incremento do backlog.
    </p>
</section>

<div class="cards-grid">
    <?php if ($adminPanel): ?>
        <article class="card">
            <p class="eyebrow">Próximo passo</p>
            <h2>Todos os chamados</h2>
            <p class="muted">Listagem global, identificação do autor, contadores por status e ações de atendimento.</p>
            <span class="tag">Em construção</span>
        </article>
        <article class="card">
            <p class="eyebrow">Controle de acesso</p>
            <h2>Área protegida</h2>
            <p class="muted">Esta rota exige perfil <code>admin</code> verificado no servidor. Um funcionário recebe 403.</p>
            <span class="tag tag-ok">Guard ativo</span>
        </article>
    <?php else: ?>
        <article class="card">
            <p class="eyebrow">Próximo passo</p>
            <h2>Abrir chamado</h2>
            <p class="muted">Formulário com título, descrição, categoria e prioridade, sempre criado como pendente.</p>
            <span class="tag">Em construção</span>
        </article>
        <article class="card">
            <p class="eyebrow">Acompanhamento</p>
            <h2>Meus chamados</h2>
            <p class="muted">Lista restrita aos chamados do próprio usuário, com contadores por status.</p>
            <span class="tag">Em construção</span>
        </article>
    <?php endif; ?>
</div>
