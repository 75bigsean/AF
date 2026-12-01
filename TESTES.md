# TESTES.md — Evidências da validação final

## Ambiente

- PHP **8.4.28** (NTS, Windows x64) com `pdo_mysql` e `mbstring`.
- MariaDB **11.4.14** em `127.0.0.1:3307`.
- Banco recriado com `database/schema.sql` + `database/seed.sql`.
- Aplicação: `php -S 127.0.0.1:8123 -t public`, com `APP_DEBUG=1` e
  `DB_PORT=3307` apenas para o teste.
- Cliente HTTP: `curl` com cookie jar (sessões isoladas por usuário).

**Resultado: 50/50 verificações aprovadas.**

| Grupo | Verificações | Aprovadas |
|---|---|---|
| A. Ambiente e banco | 6 | 6/6 |
| B. Autenticação e sessão | 9 | 9/9 |
| C. Autorização e IDOR | 7 | 7/7 |
| D. CRUD e fluxo de status | 10 | 10/10 |
| E. Ataques (XSS, CSRF, SQLi, auditoria) | 5 | 5/5 |
| F. Validação, senha e rate limit | 7 | 7/7 |
| G. Métodos, logout e revogação | 6 | 6/6 |

> Respostas 403/404/405/429 são **resultados esperados** nos testes negativos;
> não indicam falha.

## A. Ambiente e banco

| # | Verificação | Esperado | Obtido |
|---|---|---|---|
| T01 | `php -l` em todos os arquivos PHP | 0 erros | 16 arquivos OK |
| T02 | Executar `schema.sql` | Banco/tabelas/usuário criados | OK |
| T03 | Executar `seed.sql` | Dados fictícios carregados | OK |
| T04 | Contagem de usuários | 3 (1 admin, 2 funcionários) | 3 (1/2) |
| T05 | Contagem de chamados | 8 (3 pendentes, 2 em atendimento, 3 resolvidos) | 8 (3/2/3) |
| T06 | Conexão como `chamados_app` e grants | SELECT funciona; apenas DML | OK |

## B. Autenticação e sessão

| # | Verificação | Esperado | Obtido |
|---|---|---|---|
| T07 | `GET ?r=login` | 200 | 200 |
| T08 | Login do admin | 302 → `admin.dashboard` 200 | 302 / 200 |
| T09 | Login do funcionário | 302 → `dashboard` 200 | 302 / 200 |
| T10 | Senha incorreta | Não autentica; mensagem genérica | 200, sem `Location`, “E-mail ou senha inválidos” |
| T11 | ID de sessão antes/depois do login | Muda | `sid_changed=True` |
| T12 | Atributos do cookie `chamados_sid` | `HttpOnly`, `SameSite=Lax` | Confirmados no `Set-Cookie` |
| T13 | Painel admin | Mostra todos os chamados com autor | “Painel administrativo”, “Carlos Souza”, 8 linhas |
| T14 | Painel do funcionário | Só os próprios chamados | Título próprio presente; título de Mariana ausente |
| T15 | Login correto após falhas | Limpa `login_attempts` do e-mail | 2 falhas → 0 após sucesso |

## C. Autorização e IDOR

| # | Verificação | Esperado | Obtido |
|---|---|---|---|
| T16 | `dashboard` sem sessão | Redireciona ao login | 302 → `?r=login` |
| T17 | Funcionário em `admin.dashboard` | 403 | 403 |
| T18 | Funcionário em `admin.status` | 403 | 403 |
| T19 | Funcionário em `admin.reply` | 403 | 403 |
| T20 | Funcionário vendo chamado de terceiro | 404 | 404 (`id=5`) |
| T21 | Funcionário editando chamado de terceiro | 404 | 404 |
| T22 | Funcionário excluindo chamado de terceiro | 404 e registro intacto | 404; `COUNT(id=5)=1` |

## D. CRUD e fluxo de status

| # | Verificação | Esperado | Obtido |
|---|---|---|---|
| T23 | Criar chamado | 302; autor da sessão; status `pendente` | 302; `user_id=2`; `pendente` |
| T24 | Abrir o chamado criado | 200 | 200 |
| T25 | Editar chamado próprio pendente | 302 e conteúdo atualizado | 302; título novo visível |
| T26 | Excluir chamado próprio pendente | 302 e depois 404 | 302; 404 |
| T27 | Editar chamado próprio não pendente | 403 | 403 |
| T28 | Excluir chamado próprio não pendente | Rejeitado; registro intacto | 302 com erro; status inalterado |
| T29 | Transição válida `pendente → em_atendimento` | Aceita | 302; banco `em_atendimento` |
| T30 | Transição inválida `pendente → resolvido` | Rejeitada; status inalterado | 302 com erro; status inalterado |
| T31 | Resposta do admin | Salva e visível ao autor | 302; `resposta` gravada |
| T32 | Exclusão de qualquer chamado pelo admin | 302 e registro removido | 302; `COUNT=0` |

## E. Ataques

| # | Verificação | Esperado | Obtido |
|---|---|---|---|
| T33 | `<script>` no título | Texto escapado, sem HTML cru | `&lt;script&gt;`; sem `<script>alert` |
| T34 | `<img onerror>` na descrição | Texto escapado | `&lt;img ...`; sem tag crua |
| T35 | POST sem `csrf_token` | 403 e nenhuma escrita | 403 |
| T36 | SQL Injection no login (`' OR '1'='1`) | Não autentica; mensagem genérica | 200, sem `Location`, mensagem genérica |
| T37 | Trilha de auditoria | Eventos de sucesso/falha registrados | `login`, `csrf`, `access_denied`, `ticket_*`, `register`, `logout` presentes |

## F. Validação, senha e rate limit

| # | Verificação | Esperado | Obtido |
|---|---|---|---|
| T38 | Senha comum `12345678` | Rejeitada | 200 com erro; usuário não criado |
| T39 | Senha só com emojis | Rejeitada (sem letra/número) | 200 com erro; não criado |
| T40 | Senha com byte NUL | Rejeitada | 200 com erro; não criado |
| T41 | Cadastro válido | 302; usuário criado | 302; registro presente |
| T42 | E-mail duplicado (admin existente) | Rejeitado; sem novo registro | 200 com erro; sem duplicata |
| T43 | 6ª tentativa de login inválida | 429 | 429 na 6ª; mensagem “Muitas tentativas” |
| T44 | Registro de falhas por e-mail | `login_attempts` preenchido | 2 falhas contabilizadas |

## G. Métodos, logout e revogação de sessão

| # | Verificação | Esperado | Obtido |
|---|---|---|---|
| T45 | `GET ?r=logout` | 405 | 405 |
| T46 | `POST ?r=dashboard` | 405 | 405 |
| T47 | Logout via POST e acesso ao painel | 302 e painel exige login | 302; painel 302 → login |
| T48 | Admin rebaixado no banco | Perde admin na hora; mantém acesso de funcionário | `admin.dashboard` 403; `dashboard` 200 |
| T49 | Usuário excluído no banco | Sessão revogada | 302 → `login&expired=1` |
| T50 | Cabeçalhos defensivos | CSP, nosniff, X-Frame-Options, Referrer-Policy, no-store | Todos presentes |

## Reprodução dos testes negativos

### CSRF

```bash
curl -i -X POST "http://127.0.0.1:8000/index.php?r=tickets.new" \
  --data "titulo=Sem token&descricao=Descricao suficientemente longa&categoria=outros&prioridade=baixa"
# Esperado: HTTP/1.1 403
```

### IDOR

Com a sessão de Carlos:

```bash
curl -i -b cookies.txt "http://127.0.0.1:8000/index.php?r=tickets.show&id=5"
# id=5 pertence a Mariana → HTTP/1.1 404
```

### XSS armazenado

Crie um chamado com título `<script>alert(1)</script>` e abra o detalhe.
No código-fonte deve aparecer `&lt;script&gt;alert(1)&lt;/script&gt;`, sem
tag executável.

### SQL Injection

No login, use e-mail `' OR '1'='1' -- ` e qualquer senha. A resposta deve ser
a mensagem genérica, sem redirecionamento.

### Força bruta

Repita o login com senha errada para o mesmo e-mail. A partir da 6ª tentativa
na janela de 15 minutos, a resposta é **429**.

## Estado final do banco

Após os testes, o banco foi recriado/restaurado ao estado do seed:

- **3 usuários** (1 admin, 2 funcionários);
- **8 chamados** (3 pendentes, 2 em atendimento, 3 resolvidos);
- `audit_log` e `login_attempts` vazios;
- nenhum usuário temporário (`audit.%`) restante.
