# MODELAGEM.md — Banco de dados do Sistema de Chamados

Complemento da Etapa 2. Scripts: `database/schema.sql` (DDL) e `database/seed.sql` (dados fictícios).

## 1. Visão geral

```
users (1) ─────< (N) tickets
  PK id                PK id
                       FK user_id  → users.id  (ON DELETE RESTRICT)

users (1) ─────< (N) audit_log        (FK opcional, ON DELETE SET NULL)
login_attempts                        (tabela independente, sem FK)
```

Um usuário possui vários chamados; cada chamado pertence a exatamente um usuário. O administrador é apenas um usuário com `perfil = 'admin'` — não há tabela separada, o que evita duplicar credenciais e mantém a autenticação única.

As tabelas `login_attempts` e `audit_log` dão suporte ao hardening (rate limiting e trilha de segurança) sem alterar o domínio principal.

## 2. Dicionário de dados

### users

| Coluna | Tipo | Nulo | Padrão | Função |
|---|---|---|---|---|
| `id` | `INT UNSIGNED` AI | não | — | PK substituta, estável e compacta |
| `nome` | `VARCHAR(100)` | não | — | Nome de exibição; 3–100 caracteres (CHECK) |
| `email` | `VARCHAR(254)` | não | — | Login e contato; **UNIQUE** |
| `password_hash` | `VARCHAR(255)` | não | — | Hash bcrypt/argon2id; nunca senha |
| `perfil` | `ENUM('funcionario','admin')` | não | `'funcionario'` | Autorização (RS03/RS10) |
| `ativo` | `TINYINT(1)` | não | `1` | Permite revogar acesso sem excluir o histórico |
| `session_version` | `INT UNSIGNED` | não | `0` | Revoga sessões existentes quando incrementado |
| `last_login` | `DATETIME` | **sim** | `NULL` | Último login bem-sucedido |
| `created_at` | `DATETIME` | não | `CURRENT_TIMESTAMP` | Auditoria mínima |

### tickets

| Coluna | Tipo | Nulo | Padrão | Função |
|---|---|---|---|---|
| `id` | `INT UNSIGNED` AI | não | — | PK |
| `user_id` | `INT UNSIGNED` | não | — | FK → `users.id` (autor) |
| `titulo` | `VARCHAR(150)` | não | — | Resumo; 3–150 caracteres (CHECK) |
| `descricao` | `TEXT` | não | — | Problema relatado; 10–5000 caracteres (CHECK) |
| `categoria` | `ENUM('hardware','software','rede','outros')` | não | — | Classificação (RF03) |
| `prioridade` | `ENUM('baixa','media','alta')` | não | — | Urgência (RF03) |
| `status` | `ENUM('pendente','em_atendimento','resolvido')` | não | `'pendente'` | Fluxo (RF04) |
| `resposta` | `TEXT` | **sim** | `NULL` | Resposta do admin; `NULL` = sem resposta |
| `created_at` | `DATETIME` | não | `CURRENT_TIMESTAMP` | Data de abertura |
| `updated_at` | `DATETIME` | não | `CURRENT_TIMESTAMP ON UPDATE` | Última alteração (status/resposta) |

### login_attempts

| Coluna | Tipo | Nulo | Padrão | Função |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` AI | não | — | PK |
| `email` | `VARCHAR(254)` | não | — | E-mail tentado (normalizado pela aplicação) |
| `ip` | `VARCHAR(45)` | não | — | IPv4/IPv6 de origem |
| `attempted_at` | `DATETIME` | não | `CURRENT_TIMESTAMP` | Momento da falha |

Índices `(email, attempted_at)` e `(ip, attempted_at)` atendem à janela de
rate limiting. A aplicação remove registros com mais de 24 horas.

### audit_log

| Coluna | Tipo | Nulo | Padrão | Função |
|---|---|---|---|---|
| `id` | `BIGINT UNSIGNED` AI | não | — | PK |
| `user_id` | `INT UNSIGNED` | **sim** | `NULL` | Usuário relacionado; vira `NULL` se excluído |
| `email` | `VARCHAR(254)` | **sim** | `NULL` | E-mail informado/relacionado |
| `event` | `VARCHAR(60)` | não | — | Ex.: `login`, `csrf`, `ticket_delete` |
| `outcome` | `ENUM('success','failure')` | não | — | Resultado do evento |
| `ip` | `VARCHAR(45)` | não | — | Origem |
| `user_agent` | `VARCHAR(255)` | **sim** | `NULL` | Agente, truncado |
| `details` | `VARCHAR(1000)` | **sim** | `NULL` | JSON curto, sem senha/token/conteúdo integral |
| `created_at` | `DATETIME` | não | `CURRENT_TIMESTAMP` | Momento do evento |

Índices por data, por usuário e por evento permitem investigação sem varrer a
tabela inteira.

## 3. Justificativa das decisões

### Tipos de dados
- **`INT UNSIGNED` + `AUTO_INCREMENT`**: chave substituta compacta (4 bytes), sem risco de colisão e sem expor regra de negócio. `UNSIGNED` dobra o limite e impede IDs negativos. A FK usa **exatamente o mesmo tipo** para evitar conversão implícita e perda de índice.
- **`VARCHAR` para textos curtos**: comprimento variável, sem padding do `CHAR`. `nome` 100 e `titulo` 150 são folgados para o domínio; `email` 254 cobre o limite de caminho da RFC 5321.
- **`TEXT` para `descricao`/`resposta`**: conteúdo longo fica fora da linha, sem pressionar o limite de tamanho de registro; o `CHECK` limita a 5.000 caracteres, evitando abuso de armazenamento.
- **`ENUM` para domínios fechados**: o próprio banco rejeita categoria, prioridade ou status inválidos; ocupa 1–2 bytes e dispensa `JOIN` com tabelas de domínio. *Trade-off:* incluir um valor novo exige `ALTER TABLE` — aceitável porque o enunciado fixa as listas. A ordem do ENUM **não** deve ser usada como ordem de negócio (usar `FIELD()`/`CASE` na consulta).
- **`DATETIME` em vez de `TIMESTAMP`**: não sofre conversão pelo fuso da sessão, não tem o limite de 2038 e representa data/hora local da aplicação de forma previsível. O fuso é definido na aplicação (ex.: `America/Sao_Paulo`).
- **`resposta` anulável**: `NULL` significa "ainda não respondido", semanticamente diferente de string vazia; o `CHECK` rejeita resposta vazia. Isso permite ao front-end distinguir os dois estados sem coluna booleana extra.
- **`ativo` + `session_version`**: `ativo = 0` revoga o acesso sem apagar o usuário (preservando chamados e auditoria). Incrementar `session_version` invalida todas as sessões daquele usuário na requisição seguinte. A aplicação relê esses campos no banco a cada requisição.
- **`last_login` anulável**: `NULL` representa "nunca autenticou"; datas válidas são atualizadas apenas em login bem-sucedido.
- **`login_attempts`**: guarda somente falhas recentes, sem senha ou token; é uma tabela operacional e pode ser limpa sem afetar o domínio.
- **`audit_log`**: trilha append-only na prática (a aplicação só insere). `ON DELETE SET NULL` preserva o evento mesmo após exclusão do usuário.

### Chaves e integridade
- **PK `id`** em `users` e `tickets`: identificador estável para URL e FKs; o e-mail, apesar de único, é dado mutable e não deve ser chave.
- **`UNIQUE (email)`**: impede duplicidade no cadastro. A collation `utf8mb4_unicode_ci` torna a comparação **case-insensitive**, então `Carlos@...` e `carlos@...` colidem como esperado; a aplicação ainda normaliza com `trim` + minúsculas.
- **FK `tickets.user_id → users.id` com `ON DELETE RESTRICT`**: o MVP não exclui usuários e o histórico de chamados não deve desaparecer por um `DELETE` acidental. `ON UPDATE CASCADE` mantém a integridade caso a PK mude (não muda na prática).
- **`status DEFAULT 'pendente'`**: RF04 garantido também no banco, não só na aplicação.
- **`categoria`/`prioridade` sem default**: obrigam escolha consciente no formulário; um default silencioso mascararia dados ausentes.

### Índices
- `uq_users_email`: login e unicidade.
- `idx_tickets_user_status (user_id, status)`: listagem e contadores do funcionário; também atende à exigência de índice da FK (prefixo `user_id`), sem índice redundante.
- `idx_tickets_status_prioridade (status, prioridade)`: contadores globais do admin e futuros filtros; o prefixo `status` já serve consultas só por status.
- **Não** foram criados índices em `tickets.created_at` ou `tickets.titulo`: com o volume do MVP o ganho é irrelevante e todo índice custa escrita. Paginação/ordenação podem justificá-los depois. `audit_log` tem índice em `created_at` porque consultas de investigação são esperadas.

### Restrições de validação (CHECK)
- `nome` 3–100, `titulo` 3–150, `descricao` 10–5000 e `resposta` 3–5000 espelham a validação do servidor (RS09) como **defesa em profundidade**.
- Requer **MySQL 8.0.16+** (versões anteriores aceitam a sintaxe e ignoram a checagem) ou **MariaDB 10.2+**. A validação na aplicação continua sendo a principal, pois é ela que gera mensagens amigáveis.

### O que deliberadamente não foi modelado
- **Tabela de histórico de status**: o MVP só precisa do estado atual; histórico completo é "Could". A trilha de auditoria registra a transição em `audit_log`.
- **Trigger de transição de status**: regra escondida no banco dificulta testes e mensagens de erro. A máquina de estados fica em uma função única da aplicação (`pendente → em_atendimento → resolvido`).
- **Soft delete**: exclusão física atende ao enunciado; soft delete adicionaria filtros em todas as consultas.
- **Tabela de sessões**: a sessão nativa do PHP é suficiente para uma instância local; a revogação usa `session_version`. A auditoria, antes prevista como "Could", foi implementada porque o enunciado pede verificação de segurança e rastreabilidade.

## 4. Segurança aplicada na inicialização

| Medida | Como |
|---|---|
| Senhas nunca em texto puro (RS01) | `seed.sql` grava apenas hashes bcrypt (custo 12), verificáveis por `password_verify()` |
| Admin criado só por script (RS10) | Seed insere `perfil = 'admin'`; o cadastro público sempre grava `funcionario` (default do banco + regra no servidor) |
| Dados fictícios | E-mails no domínio reservado `.test` (RFC 2606) e nomes/senhas de demonstração |
| Seed não destrutivo | Sem `DROP`/`TRUNCATE`; usuários usam `ON DUPLICATE KEY UPDATE id = id` e chamados usam `NOT EXISTS`, permitindo reexecução |
| Menor privilégio | `schema.sql` cria `chamados_app` (hosts `localhost` e `127.0.0.1`) com apenas `SELECT/INSERT/UPDATE/DELETE` em `chamados`; a aplicação recusa conectar como `root` |
| Revogação de sessão | `users.ativo` e `users.session_version` são revalidados no banco a cada requisição |
| Força bruta | `login_attempts` + limites por e-mail/IP configurados em `config.php` |
| Rastreabilidade | `audit_log` registra login, logout, cadastro, CSRF, acesso negado e operações em chamados, sem senhas/tokens |
| Segredos | Credenciais ficam em `src/config.local.php` (ignorado pelo Git) ou variáveis de ambiente; as senhas do seed são apenas de laboratório e devem ser trocadas em qualquer ambiente compartilhado |

## 5. Execução

```bash
# 1) Estrutura (DESTRUTIVO — somente ambiente local)
#    Também cria/ajusta o usuário de aplicação chamados_app.
mysql -u root -p < database/schema.sql

# 2) Dados fictícios (idempotente)
mysql -u root -p < database/seed.sql
```

> Em ambiente compartilhado, troque a senha de `chamados_app` no `schema.sql`
> e ajuste `DB_PASS` (variável de ambiente ou `src/config.local.php`).

Ou importe os dois arquivos, nesta ordem, pelo phpMyAdmin.

### Credenciais de demonstração

| Perfil | E-mail | Senha |
|---|---|---|
| Administrador | `roberto.admin@exemplo.test` | `Admin@2026` |
| Funcionário | `carlos.souza@exemplo.test` | `Carlos@2026` |
| Funcionária | `mariana.lima@exemplo.test` | `Mariana@2026` |

> Essas senhas existem apenas para o laboratório. Não reutilize em nenhum ambiente real.

## 6. Conferência após a carga

```sql
-- 3 usuários: 1 admin + 2 funcionários
SELECT perfil, COUNT(*) FROM users GROUP BY perfil;

-- 8 chamados: 3 pendentes, 2 em atendimento, 3 resolvidos
SELECT status, COUNT(*) FROM tickets GROUP BY status;

-- Chamados distintos por funcionário (base do teste de IDOR)
SELECT u.nome, t.status, COUNT(*) AS total
FROM tickets t JOIN users u ON u.id = t.user_id
GROUP BY u.nome, t.status
ORDER BY u.nome, t.status;

-- Nenhum hash em texto puro
SELECT email, LEFT(password_hash, 4) AS prefixo FROM users;

-- Tabelas auxiliares vazias após o seed
SELECT COUNT(*) AS tentativas FROM login_attempts;
SELECT COUNT(*) AS eventos FROM audit_log;

-- Usuários ativos e versão de sessão inicial
SELECT email, perfil, ativo, session_version FROM users ORDER BY id;
```

Testes de restrição (execute em transação e desfaça):

```sql
START TRANSACTION;
-- Deve falhar: usuário com chamados não pode ser excluído (RESTRICT)
DELETE FROM users WHERE email = 'carlos.souza@exemplo.test';
ROLLBACK;

START TRANSACTION;
-- Deve falhar: título com menos de 3 caracteres (CHECK)
INSERT INTO tickets (user_id, titulo, descricao, categoria, prioridade)
SELECT id, 'ab', 'Descrição suficientemente longa para o teste.', 'outros', 'baixa'
FROM users WHERE email = 'carlos.souza@exemplo.test';
ROLLBACK;

-- Revogação de sessão: na próxima requisição o usuário é deslogado
UPDATE users SET session_version = session_version + 1 WHERE id = 2;
```

## 7. Manutenção

- `login_attempts` é limpa automaticamente pela aplicação (registros com mais
  de 24 horas são removidos a cada falha registrada).
- `audit_log` não é limpa automaticamente; em produção, defina uma política de
  retenção e faça backups antes de expurgar.
- Para desativar um usuário sem excluir chamados:
  `UPDATE users SET ativo = 0, session_version = session_version + 1 WHERE id = ?;`
- Para promover/rebaixar perfil (operação administrativa fora da UI):
  `UPDATE users SET perfil = 'admin', session_version = session_version + 1 WHERE id = ?;`
