# SEGURANCA.md — Controles, evidências e limitações

Documento de segurança do Sistema de Chamados. Cada requisito obrigatório do
enunciado (RS01–RS10) é mapeado para o código que o implementa, a ameaça
mitigada e a evidência de teste.

## 1. Modelo de ameaças (resumo)

**Ativos:** credenciais, dados pessoais (nome/e-mail), conteúdo dos chamados,
respostas do suporte e trilha de auditoria.

**Atores considerados:**

- visitante não autenticado;
- funcionário autenticado tentando acessar dados de colegas ou rotas de admin;
- funcionário tentando elevar o próprio perfil;
- atacante com requisições forjadas (CSRF) ou parâmetros manipulados;
- atacante testando injeção de SQL e XSS;
- usuário desativado/rebaixado tentando continuar usando uma sessão antiga.

**Superfícies:** formulários de cadastro/login, rotas `?r=...`, parâmetros
`id`, campos de chamado, status, resposta e cookies de sessão.

## 2. Requisitos obrigatórios

| ID | Requisito | Implementação | Ameaça mitigada | Evidência |
|---|---|---|---|---|
| RS01 | Hash de senha | `password_hash(PASSWORD_DEFAULT)` no cadastro; `password_verify()` no login; `password_needs_rehash()` para migração; hash descartável para igualar tempo de resposta | Vazamento de senha em texto puro; enumeração por timing | `auth.php`; teste T08/T38–T42 |
| RS02 | Guarda de sessão no back-end | `require_login()` no início de cada rota privada; sessão só é aceita após `session_start()` e revalidação no banco | Acesso direto a URL privada sem autenticação | `auth.php`, `public/index.php`; teste T16 |
| RS03 | Autorização por perfil | `require_admin()`; política em `tickets.php` (dono ou admin); consultas de funcionário sempre filtram `user_id` | Funcionário lendo/alterando dados de terceiros ou área administrativa | `auth.php`, `tickets.php`; testes T17–T22 |
| RS04 | PDO + prepared statements | Conexão única em `db.php` com `ERRMODE_EXCEPTION` e `EMULATE_PREPARES=false`; nenhuma query concatena entrada | SQL Injection | `db.php`, `auth.php`, `tickets.php`, `audit.php`; teste T36 |
| RS05 | Escape de saída | `e()` = `htmlspecialchars(ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8')` em toda variável impressa; `nl2br(e())` em texto multilinha | XSS armazenado/refletido | `helpers.php`, views; testes T33–T34 |
| RS06 | IDOR / propriedade | Busca sempre por `id` **e** `user_id` para funcionário; recurso de terceiro retorna **404**; edição/exclusão revalidam status no banco com `FOR UPDATE` | Manipulação de `id` para acessar chamado alheio | `tickets.php`; testes T20–T22, T26, T28 |
| RS07 | CSRF | Token aleatório de 32 bytes por sessão em todo formulário; `csrf_verify()` com `hash_equals()`; todo POST exige token | Requisição forjada em nome do usuário autenticado | `csrf.php`, `index.php`; teste T35 |
| RS08 | Regeneração/invalidação de sessão | `session_regenerate_id(true)` no login e rotação periódica; logout limpa `$_SESSION`, destrói a sessão e expira o cookie; timeout idle/absoluto; `session_version` revoga sessões | Fixação de sessão; sessão eterna após logout; sessão de usuário removido | `auth.php`, `index.php`; testes T7, T45–T49 |
| RS09 | Validação server-side | Tamanhos, whitelists de categoria/prioridade/status, e-mail `filter_var`, senha com letra+número, rejeição de NUL/controles, transições de status validadas | Dados inválidos, bypass de HTML5, status forjado | `auth.php`, `tickets.php`, `index.php`; testes T23–T32, T38–T42 |
| RS10 | Impedir autoelevação | Cadastro ignora `perfil` do POST e grava `'funcionario'` no SQL; admin só existe via seed; revalidação do perfil no banco a cada requisição | Usuário se tornando admin pelo formulário ou mantendo perfil antigo após rebaixamento | `auth.php`, `index.php`; testes T41, T48 |

## 3. Defesas transversais

### Sessão e cookies

- Nome próprio `chamados_sid`; `use_strict_mode=1`, `use_only_cookies=1`,
  `use_trans_sid=0`.
- `HttpOnly`, `SameSite=Lax`; `Secure` automático sob HTTPS (direto ou proxy
  confiável com `TRUST_PROXY=1`).
- Timeout de inatividade de 30 minutos e absoluto de 8 horas; rotação do ID a
  cada 15 minutos.
- `session_version` e `ativo` são consultados no banco a cada requisição:
  desativar/excluir/rebaixar um usuário invalida o acesso na hora.

### CSRF

- Um token por sessão, gerado com `random_bytes(32)` e rotacionado no login.
- Comparação com `hash_equals()`; ausência, token vazio ou de outra sessão
  resultam em **403** e nenhuma escrita.
- Rotas de leitura só aceitam `GET`/`HEAD`; escritas só `POST`.

### Saída e navegador

- `e()` em todas as views; nenhuma interpolação direta de dado vindo do banco
  ou do usuário.
- Cabeçalhos: `Content-Security-Policy` restritiva, `X-Content-Type-Options:
  nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin`,
  `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy`,
  `Permissions-Policy`, `Cache-Control: no-store`.
- HSTS quando a requisição é HTTPS.
- `X-Powered-By` removido; erros internos só aparecem com `APP_DEBUG=1`.

### Banco e menor privilégio

- Aplicação conecta como `chamados_app`, com apenas
  `SELECT/INSERT/UPDATE/DELETE` no schema `chamados`.
- `db.php` recusa explicitamente conexão como `root`.
- DDL e criação de usuário ficam somente em `database/schema.sql`, executado
  pelo administrador do SGBD.
- FKs, `ENUM` e `CHECK` funcionam como defesa em profundidade; a validação
  principal continua na aplicação para gerar mensagens claras.

### Força bruta e abuso

- `login_attempts` registra falhas por e-mail e IP na janela de 15 minutos.
- Limite: 5 falhas por e-mail ou 20 por IP; excedeu → **429** com mensagem
  genérica.
- Login bem-sucedido limpa as falhas daquele e-mail; registros com mais de
  24 horas são removidos.
- Mensagem de credencial inválida é sempre a mesma, e um hash descartável é
  verificado quando o e-mail não existe (reduz enumeração por tempo).

### Auditoria

`audit_log` registra eventos de segurança sem senha, hash, token CSRF ou
conteúdo integral de formulário:

- `login` (sucesso/falha, motivo), `logout`, `register`;
- `access_denied` (rota admin), `csrf`;
- `ticket_create`, `ticket_update`, `ticket_delete`, `ticket_status`,
  `ticket_reply`.

Campos: usuário (quando conhecido), e-mail, evento, resultado, IP, user-agent,
detalhes limitados a 1000 caracteres e data. A FK usa `ON DELETE SET NULL`
para preservar o histórico.

### Exposição de arquivos

- DocumentRoot recomendado: `public/`.
- `.htaccess` na raiz, em `src/`, `database/` e `public/` bloqueia código,
  SQL, documentação, `.git` e listagem de diretórios no Apache.
- `src/views/*.php`, `src/*.php` e `database/*.sql` também possuem guarda
  (`CHAMADOS_APP`) ou não produzem saída quando acessados diretamente.
- O `php -S` deve ser iniciado com `-t public`.

## 4. Checklist de rotas

| Rota | Método | Guard | CSRF | Regra adicional |
|---|---|---|---|---|
| `login` | GET/POST | público | POST | rate limit; mensagem genérica |
| `register` | GET/POST | público | POST | perfil forçado; e-mail único |
| `logout` | POST | autenticado | sim | destrói sessão e cookie |
| `dashboard` | GET | `require_login` | — | apenas chamados do usuário |
| `tickets.new` | GET/POST | `require_login` | POST | autor/status vindos do servidor |
| `tickets.show` | GET | `require_login` | — | dono ou admin; senão 404 |
| `tickets.edit` | GET/POST | `require_login` | POST | dono + `pendente` |
| `tickets.delete` | POST | `require_login` | sim | dono + `pendente`, ou admin |
| `admin.dashboard` / `admin.tickets` | GET | `require_admin` | — | lista global |
| `admin.status` | POST | `require_admin` | sim | máquina de estados |
| `admin.reply` | POST | `require_admin` | sim | resposta validada |

## 5. Auditoria realizada e correções aplicadas

A revisão partiu do incremento de autenticação e **não presumiu segurança**.
Foram verificados: autenticação, autorização, SQL Injection, XSS, CSRF, IDOR,
sessões e escalonamento de privilégios. As correções incorporadas foram:

1. **Sessão revogável:** colunas `ativo` e `session_version` e revalidação no
   banco a cada requisição.
2. **Expiração e rotação:** timeout idle/absoluto e rotação periódica do ID.
3. **CSRF em todo POST**, inclusive logout, com auditoria de falha.
4. **Rate limiting** de login por e-mail/IP.
5. **Política de senha** mais forte (8 caracteres, letra+número, limite de 72
   bytes do bcrypt, rejeição de NUL/controles/senhas comuns).
6. **IDOR:** consultas de funcionário sempre com `user_id`; terceiros recebem
   404.
7. **Máquina de estados** validada no back-end com bloqueio de linha
   (`FOR UPDATE`), impedindo saltos e regressões.
8. **Menor privilégio no banco:** usuário `chamados_app` só com DML.
9. **Auditoria** de eventos de segurança.
10. **Cabeçalhos defensivos**, HSTS condicional, `no-store`, CSP.
11. **Proteção de exposição** via `.htaccess` e guarda nas views.
12. **Métodos HTTP restritos** e POST-Redirect-GET em todas as escritas.

## 6. Limitações conhecidas (e por que são aceitáveis no MVP)

| Limitação | Impacto | Mitigação/observação |
|---|---|---|
| Sessões em arquivo no servidor local | Não há compartilhamento entre múltiplas instâncias | Suficiente para uma instância; em produção usar store compartilhado |
| Sem MFA | Conta comprometida por senha dá acesso | Fora do escopo do enunciado; rate limit e auditoria reduzem abuso |
| Sem recuperação de senha | Usuário esqueceu a senha precisa de admin/seed | Fora do escopo declarado |
| Token CSRF único por sessão | Token vazado vale até logout/rotação | `SameSite=Lax`, CSP e escape reduzem a superfície; rotação no login |
| Rate limit em tabela do próprio banco | Ataque distribuído pode contornar por IP | Limite por e-mail + IP; suficiente para o laboratório |
| `audit_log` sem assinatura/WORM | Admin do banco pode alterar registros | Auditoria é operacional, não jurídica; acesso ao banco é restrito |
| HTTPS/HSTS não testado localmente | `php -S` é HTTP | Código ativa `Secure` e HSTS sob HTTPS; produção deve usar `FORCE_HTTPS=1` |
| Admin não edita conteúdo do chamado | Decisão de escopo (RF04) | Admin altera status, responde e exclui; autoria preservada |
| Exclusão física de chamados | Sem `soft delete` | Escopo do MVP; FK `RESTRICT` preserva usuários |

## 7. Operação segura

Revogar todas as sessões de um usuário:

```sql
UPDATE users SET session_version = session_version + 1 WHERE id = ?;
```

Desativar o acesso imediatamente:

```sql
UPDATE users SET ativo = 0, session_version = session_version + 1 WHERE id = ?;
```

Consultar falhas de login recentes:

```sql
SELECT email, ip, attempted_at
FROM login_attempts
WHERE attempted_at > NOW() - INTERVAL 1 HOUR
ORDER BY attempted_at DESC;
```

Consultar eventos de segurança:

```sql
SELECT created_at, event, outcome, email, ip, details
FROM audit_log
ORDER BY created_at DESC
LIMIT 100;
```

Em produção: `APP_DEBUG=0`, `FORCE_HTTPS=1`, `TRUST_PROXY` apenas se houver
proxy controlado, senha de banco trocada e backups testados.
