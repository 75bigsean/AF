# PLANEJAMENTO.md — Sistema de Chamados (Atividade Final Full Stack)

> Documento de planejamento (Etapa 1). Nenhum código de aplicação foi escrito ainda.
> Base: AF.pdf — "Atividade Final: desenvolvimento de um sistema seguro de chamados".

## 1. Leitura dos requisitos

**Problema:** centralizar chamados de suporte técnico hoje feitos por mensagens, com rastreabilidade e controle de acesso.

**Perfis**
- Funcionário: login/logout, abrir chamado, ver os seus, editar/excluir os seus **pendentes**, acompanhar status/resposta.
- Administrador (Roberto, criado por seed): login/logout, ver todos, identificar autor, alterar status, responder, excluir qualquer chamado.

**Funcionais:** RF01 cadastro (perfil sempre `funcionario`), RF02 autenticação/sessão, RF03 CRUD de chamados, RF04 fluxo `pendente → em_atendimento → resolvido` (status só pelo admin), RF05 painel com contadores dinâmicos e lista.

**Segurança obrigatória:** RS01 hash de senha, RS02 guarda de sessão no back-end, RS03 autorização por perfil, RS04 PDO/prepared, RS05 escape de saída, RS06 checagem de propriedade (IDOR), RS07 CSRF, RS08 regeneração/invalidação de sessão, RS09 validação server-side, RS10 impedir autoelevação de perfil.

**Validação:** 12 testes de auditoria (acesso sem login, credenciais inválidas, senhas no banco, IDOR, escalonamento, rota admin, manipulação de status, SQLi, XSS, CSRF, edição de chamado não pendente, logout).

**Entregáveis:** código, scripts SQL, README, PLANEJAMENTO, SEGURANCA, TESTES, PROMPTS e histórico Git.

---

## 2. Escopo do MVP (MoSCoW)

| Prioridade | Itens |
|---|---|
| **Must** | RF01–RF05, RS01–RS10, seed (1 admin + 2 funcionários + chamados), 12 testes executados, documentos mínimos, commits |
| **Should** | Contadores no painel admin e do funcionário; resposta visível ao autor; mensagens de erro claras; CSS único e legível |
| **Could** | Filtro por status/prioridade, paginação, bloqueio por tentativas, expiração por inatividade, log de auditoria, testes automatizados |
| **Won't** | Anexos, e-mail/notificações, recuperação de senha, edição de perfil, gestão de usuários pela UI, API REST, framework JS, uploads |

**Regra de corte:** se o tempo apertar, corta-se primeiro o "Could", depois polimento visual. Nunca se corta segurança nem os testes.

---

## 3. Backlog técnico priorizado

Estimativas em minutos, calibradas para 120 min totais (10 min já consumidos no planejamento).

| ID | Item | Requisitos | Est. | Depende de | Evidência de conclusão |
|---|---|---|---|---|---|
| B01 | Estrutura do projeto e bootstrap: `config.php`, `db.php` (PDO), `helpers.php` (`e()`, `redirect()`, `flash()`), sessão com cookie `HttpOnly`/`SameSite=Lax` | RS02, RS05, RS08 | 8 | — | App sobe, conexão PDO OK, helper de escape disponível |
| B02 | `schema.sql` + `seed.sql`: `users`, `tickets`, índices, admin Roberto, Carlos, Mariana e 6–8 chamados variados | Modelagem | 9 | B01 | Scripts rodam do zero em banco vazio; contadores já têm dados |
| B03 | Cadastro público: validação, e-mail único normalizado, hash, perfil forçado no servidor | RF01, RS01, RS09, RS10 | 8 | B02 | Usuário criado como `funcionario` mesmo com `perfil=admin` no POST |
| B04 | Login/logout: `password_verify`, `session_regenerate_id(true)`, destruição de sessão e cookie, mensagem de erro genérica | RF02, RS08 | 7 | B03 | Login redireciona por perfil; logout invalida acesso |
| B05 | Guards e CSRF: `require_login()`, `require_admin()`, `csrf_token()`, `csrf_verify()` | RS02, RS03, RS07 | 6 | B01 | Rota privada sem sessão → `/login`; POST sem token → 403 |
| B06 | Painel do funcionário: apenas chamados próprios + contadores escopados | RF05, RS06 | 7 | B05 | Carlos não vê nada de Mariana; contadores batem com o banco |
| B07 | Criar chamado: status forçado `pendente`, autor vindo da sessão | RF03, RF04, RS09 | 5 | B05 | Registro criado com `user_id` da sessão e `status=pendente` |
| B08 | Editar/excluir chamado próprio **somente** se `pendente` | RF03, RF04, RS06, RS07 | 7 | B06, B07 | Edição de `em_atendimento` rejeitada; registro de terceiro inacessível |
| B09 | Painel admin: todos os chamados + autor + contadores globais | RF05, RF03 | 4 | B05 | Lista global com nome/e-mail do autor |
| B10 | Ações do admin: mudar status (máquina de estados), registrar resposta, excluir qualquer chamado | RF04, RS03, RS06 | 7 | B09 | Transições válidas aceitas; saltos e ações de funcionário rejeitados |
| B11 | Auditoria dos 12 testes + correções | RS01–RS10 | 20 | B06–B10 | Checklist 12/12 com evidência |
| B12 | Documentação (README, SEGURANCA, TESTES, PROMPTS) e commits finais | Entregáveis | 10 | B11 | Repositório completo, histórico incremental |
| B13 | **Contingência** (só se sobrar tempo): filtro por status + paginação simples | Could | 8 | B09 | Filtro não vaza registros de terceiros |

**Soma Must/Should:** ~93 min + 10 de planejamento = 103 min, deixando ~17 min de folga para imprevistos de ambiente.

---

## 4. Dependências

```
B01 ──► B02 ──► B03 ──► B04
  │                 │
  └──► B05 ◄────────┘
         │
         ├──► B06 ──► B08 ◄── B07
         └──► B09 ──► B10 ──► B11 ──► B12
```

Regras de ordem que não podem ser violadas:
1. Nenhuma tela privada antes de B05 (guard + CSRF) — evita "proteger depois".
2. B08 depende de B07 (precisa existir chamado próprio) e de B06 (listagem para navegar).
3. B10 depende de B09 (rota/lista administrativa).
4. B02 antes de qualquer teste funcional: sem seed não há como validar IDOR nem contadores.
5. B11 é bloqueante para B12: documentação só descreve o que foi testado.

Paralelizável: B03/B05 podem ser feitos em sequência rápida; CSS pode ser escrito em paralelo, mas nunca antes das telas funcionarem.

---

## 5. Arquitetura proposta

**Estilo:** monólito PHP server-side renderizado, com front controller leve e separação em 4 camadas: rota → guard/CSRF → regra de negócio → view.

```
/
├─ public/
│  ├─ index.php            # front controller + tabela de rotas
│  └─ assets/style.css     # CSS único, sem build
├─ src/
│  ├─ config.php           # DB, APP_ENV (valores locais; sem segredos reais)
│  ├─ db.php               # PDO singleton, ERRMODE_EXCEPTION, emulate=false
│  ├─ helpers.php          # e(), redirect(), flash(), old()
│  ├─ auth.php             # login, logout, current_user, require_login, require_admin
│  ├─ csrf.php             # token por sessão + verificação
│  ├─ tickets.php          # consultas e regras (propriedade, status, transições)
│  └─ views/
│     ├─ layout.php  login.php  register.php
│     ├─ dashboard.php  ticket_form.php  ticket_show.php
│     └─ admin_dashboard.php
├─ database/
│  ├─ schema.sql
│  └─ seed.sql
└─ docs: README.md  PLANEJAMENTO.md  SEGURANCA.md  TESTES.md  PROMPTS.md
```

**Fluxo de uma requisição:**
`index.php` → inicia sessão (cookie seguro) → resolve rota (`?r=...`) → guard de autenticação/perfil → se POST, valida CSRF → valida dados no servidor → chama função de negócio (que reconsulta o registro no banco e checa propriedade) → grava → `redirect()` (POST-Redirect-GET) → view escapa toda saída com `e()`.

**Rotas (query string, sem rewrite):**

| Método | Rota | Acesso |
|---|---|---|
| GET/POST | `?r=login` | público |
| POST | `?r=logout` | autenticado |
| GET/POST | `?r=register` | público |
| GET | `?r=dashboard` | autenticado (escopo por perfil) |
| GET/POST | `?r=tickets.new` | autenticado |
| GET | `?r=tickets.show&id=` | dono ou admin |
| GET/POST | `?r=tickets.edit&id=` | dono + status pendente |
| POST | `?r=tickets.delete&id=` | dono + pendente, ou admin |
| GET | `?r=admin.tickets` | admin |
| POST | `?r=admin.status&id=` | admin |
| POST | `?r=admin.reply&id=` | admin |

**Matriz de autorização (verificada sempre no servidor):**

| Ação | Funcionário (dono) | Funcionário (não dono) | Admin |
|---|---|---|---|
| Listar | somente os seus | — | todos |
| Ver | sim | negado (404) | sim |
| Criar | sim | — | sim (autor = admin) |
| Editar conteúdo | só se `pendente` | negado (404) | não previsto no MVP |
| Excluir | só se `pendente` | negado (404) | qualquer |
| Alterar status | negado (403) | negado | transições válidas |
| Responder | negado | negado | sim |

Decisão deliberada: recurso de terceiro responde **404**, não 403, para não revelar a existência do ID.

**Onde cada controle de segurança vive (uma única fonte de verdade):**

| Requisito | Local |
|---|---|
| RS01 hash | `auth.php` (cadastro/login) |
| RS02 sessão | `auth.php` + `require_login()` no topo de cada rota privada |
| RS03 perfil | `require_admin()` e política em `tickets.php` |
| RS04 SQLi | `db.php` + todas as queries em `tickets.php`/`auth.php` |
| RS05 XSS | `helpers.php::e()` usado em todas as views |
| RS06 IDOR | `tickets.php` (busca sempre com `user_id` quando não-admin) |
| RS07 CSRF | `csrf.php` + verificação em todo POST do `index.php` |
| RS08 sessão | `auth.php` (login/logout) |
| RS09 validação | `index.php`/validadores antes da regra de negócio |
| RS10 privilégio | cadastro ignora `perfil` do POST; admin só via seed |

---

## 6. Modelo de dados (decisões; DDL na Etapa 2)

**users:** `id` INT UNSIGNED PK AI; `nome` VARCHAR(100) NOT NULL; `email` VARCHAR(150) NOT NULL UNIQUE; `password_hash` VARCHAR(255) NOT NULL; `perfil` ENUM('funcionario','admin') NOT NULL DEFAULT 'funcionario'; `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP.

**tickets:** `id` INT UNSIGNED PK AI; `user_id` INT UNSIGNED NOT NULL FK → `users(id)` `ON DELETE RESTRICT`; `titulo` VARCHAR(150) NOT NULL; `descricao` TEXT NOT NULL; `categoria` ENUM('hardware','software','rede','outros') NOT NULL; `prioridade` ENUM('baixa','media','alta') NOT NULL; `status` ENUM('pendente','em_atendimento','resolvido') NOT NULL DEFAULT 'pendente'; `resposta` TEXT NULL; `created_at`/`updated_at` DATETIME com defaults e `ON UPDATE`.

Índices: `(user_id, status)`, `(status)`, `(prioridade)`. Engine InnoDB, `utf8mb4_unicode_ci`.

Justificativas curtas: `VARCHAR(255)` para hash acomoda bcrypt/argon2id; ENUM garante domínio fechado sem tabela extra; `TEXT` para descrição/resposta evita limite arbitrário; `RESTRICT` preserva histórico (não há exclusão de usuário no MVP); `DEFAULT 'pendente'` reforça RF04 no próprio banco, além da aplicação.

---

## 7. Decisões técnicas e justificativas

| # | Decisão | Justificativa | Trade-off aceito |
|---|---|---|---|
| 1 | PHP puro + front controller, sem framework | 120 min; menos configuração e mais tempo para segurança; o enunciado valoriza explicar os mecanismos | Guards e roteamento manuais, sem middleware/ORM |
| 2 | Rotas por query string (`?r=`) | Funciona em XAMPP/Apache e em `php -S` sem `mod_rewrite`/`.htaccess` | URLs menos elegantes |
| 3 | Server-side rendering + POST-Redirect-GET | Zero build JS, menor superfície de XSS, recarregar não reenvia formulário | UX mais simples |
| 4 | PDO com prepared statements, `ERRMODE_EXCEPTION`, emulação desligada | RS04; falhas viram exceção em vez de SQL silencioso | Nenhum relevante |
| 5 | Sessão nativa com `HttpOnly`, `SameSite=Lax`, `Secure` quando HTTPS; regenerar no login; destruir + expirar cookie no logout | RS08 com mínimo código; `SameSite` como defesa extra de CSRF | Store em arquivo é suficiente para instância única |
| 6 | Autorização em funções guard + política central em `tickets.php` | Uma fonte de verdade; view nunca decide permissão | Exige disciplina para não duplicar checagem |
| 7 | Token CSRF por sessão em todo POST, comparado com `hash_equals` | RS07; cobre edição, exclusão, status e resposta | Precisa lembrar o campo hidden em cada formulário |
| 8 | Escape **na saída** com `htmlspecialchars(ENT_QUOTES, 'UTF-8')` | RS05; validação de entrada não impede XSS armazenado | Toda view precisa usar o helper |
| 9 | `password_hash(PASSWORD_DEFAULT)` + `password_verify` | RS01; algoritmo atual e migrável via `password_needs_rehash` | Hash muda de algoritmo com o tempo (desejável) |
| 10 | Validação server-side com whitelist e limites (título 3–150, descrição 10–5000, e-mail `filter_var`, senhas iguais e ≥ 8) | RS09; HTML5 é só conveniência | Mensagens de erro exigem cuidado para não vazar dados |
| 11 | Perfil definido no servidor; campo `perfil` do POST descartado; admin só por seed | RS10 direto | Sem UI de promoção (fora do escopo) |
| 12 | Máquina de estados única (`pendente → em_atendimento → resolvido`) validada no back-end | RF04; impede salto e regressão por manipulação de requisição | Admin não pode "voltar" status no MVP |
| 13 | ENUM para categoria/prioridade/status | Integridade e simplicidade sem tabelas de domínio | Alterar valores exige `ALTER TABLE` |
| 14 | Credenciais via config/ambiente; seed com senhas fictícias documentadas | Requisito de não commitar segredos reais | Setup local exige editar `config.php` |
| 15 | CSS único, sem dependências externas | Tempo e funcionamento offline | Visual simples (peso da nota é segurança) |
| 16 | Commits pequenos por incremento | Evidencia evolução, item obrigatório | Um pouco de overhead a cada etapa |

---

## 8. Critérios de aceitação

### 8.1 Definition of Done (global, vale para toda história)
- Rota privada começa por `require_login()` (e `require_admin()` quando aplicável).
- Todo POST valida CSRF antes de qualquer escrita.
- Toda saída dinâmica passa por `e()`.
- Toda entrada é validada no servidor, mesmo que o HTML já valide.
- Escrita redireciona (PRG) e exibe mensagem de flash.
- Teste manual correspondente registrado em `TESTES.md` e commit feito.

### 8.2 Critérios por item

**B01 — Base**
- [ ] Aplicação abre sem erro com banco vazio e exibe página pública.
- [ ] Credenciais de banco inválidas geram erro controlado, sem stack trace em produção.
- [ ] Cookie de sessão sai com `HttpOnly` e `SameSite=Lax`.

**B02 — Banco/seed**
- [ ] `schema.sql` roda em banco vazio e cria as duas tabelas, FKs e índices.
- [ ] `seed.sql` cria exatamente 1 admin, 2 funcionários e chamados com status variados.
- [ ] Carlos e Mariana possuem chamados distintos entre si.
- [ ] E-mails são únicos; inserir duplicado falha.

**B03 — Cadastro (RF01, RS10)**
- [ ] Cadastro válido cria usuário `funcionario` e redireciona ao login.
- [ ] POST com `perfil=admin` continua criando `funcionario`.
- [ ] E-mail duplicado (inclusive com maiúsculas/espaços) é rejeitado sem novo registro.
- [ ] Senhas divergentes ou com menos de 8 caracteres são rejeitadas.
- [ ] No banco, a coluna de senha contém hash (nunca texto puro).

**B04 — Login/logout (RF02, RS08)**
- [ ] Credenciais válidas → 302 para `/dashboard`; `PHPSESSID` muda após o login.
- [ ] Senha errada → falha com mensagem genérica ("e-mail ou senha inválidos"), sem indicar qual campo errou.
- [ ] Após logout, o cookie antigo não acessa área privada.
- [ ] Funcionário e admin chegam ao painel correto para o seu perfil.

**B05 — Guards/CSRF (RS02, RS03, RS07)**
- [ ] `?r=dashboard` sem sessão → 302 `/login`.
- [ ] `?r=admin.tickets` como funcionário → 403.
- [ ] POST de escrita sem token, com token de outra sessão ou token vazio → 403 e nenhuma alteração no banco.

**B06 — Painel do funcionário (RF05, RS06)**
- [ ] Carlos vê apenas os próprios chamados; nenhum título de Mariana aparece no HTML.
- [ ] Contadores (pendentes/em atendimento/resolvidos) coincidem com `COUNT` filtrado por `user_id`.
- [ ] Novo chamado altera o contador correspondente após recarregar.

**B07 — Criar chamado (RF03)**
- [ ] Chamado nasce `pendente`, com `created_at` preenchido e `user_id` igual ao da sessão.
- [ ] Categoria/prioridade fora da whitelist são rejeitadas.
- [ ] Título vazio, curto demais ou descrição vazia são rejeitados no servidor.

**B08 — Editar/excluir (RF04, RS06)**
- [ ] Dono edita chamado `pendente` com sucesso.
- [ ] Dono tenta editar/excluir `em_atendimento` ou `resolvido` → rejeitado, registro intacto.
- [ ] Carlos acessa/edita/exclui ID de Mariana → 404, sem vazar conteúdo, registro intacto.
- [ ] Exclusão exige POST + CSRF (GET não apaga).

**B09 — Painel admin (RF05)**
- [ ] Admin vê todos os chamados, com autor identificado (nome/e-mail).
- [ ] Contadores são globais e conferem com o banco.
- [ ] Funcionário não acessa a rota nem por URL direta.

**B10 — Atendimento (RF04)**
- [ ] `pendente → em_atendimento` e `em_atendimento → resolvido` funcionam.
- [ ] Salto `pendente → resolvido` e qualquer regressão são rejeitados (422) sem alterar o status.
- [ ] Funcionário enviando POST de status → 403 e status inalterado.
- [ ] Resposta do admin é salva e visível ao autor do chamado.
- [ ] Admin exclui chamado de qualquer autor e de qualquer status.

### 8.3 Critérios dos 12 testes de auditoria

| # | Teste | Aprovação |
|---|---|---|
| 1 | Acesso sem login | Rota privada bloqueada (302/403) |
| 2 | Senha incorreta | Não autentica e não revela existência do e-mail |
| 3 | Senhas no banco | Apenas hash; nenhum texto puro |
| 4 | IDOR | Carlos em ID de Mariana → negado, sem dados na resposta |
| 5 | Escalonamento | `perfil=admin` no cadastro → continua `funcionario` |
| 6 | Rota admin | Funcionário recebe 403 |
| 7 | Status por funcionário | POST rejeitado no servidor, status inalterado |
| 8 | SQL Injection | `' OR '1'='1` em login/busca não altera a consulta |
| 9 | XSS | `<script>alert(1)</script>` aparece como texto escapado, sem execução |
| 10 | CSRF | POST sem token → rejeitado, sem escrita |
| 11 | Edição não pendente | Rejeitada para funcionário |
| 12 | Logout | Sessão inválida; novo acesso exige login |

---

## 9. Cronograma (120 min)

| Janela | Etapa | Conclusão esperada |
|---|---|---|
| 00–10 | Planejamento | Este documento (feito) |
| 10–25 | B01 + B02 | App conectando, banco e seed rodando |
| 25–50 | B03 + B04 + B05 | Cadastro, login, logout, guards e CSRF funcionando |
| 50–80 | B06–B10 | CRUD completo, painel e fluxo de status |
| 80–105 | B11 | 12 testes executados, falhas corrigidas e registradas |
| 105–120 | B12 | Documentos, README, commits e smoke test final |

**Pontos de checagem:** aos 25 min o seed deve rodar; aos 50 min deve ser possível logar e ver o painel; aos 80 min todos os CRUDs devem estar fechados. Se um checkpoint atrasar mais de 5 min, cortar "Could" e polimento visual.

---

## 10. Riscos e mitigação

| Risco | Mitigação |
|---|---|
| MySQL indisponível/porta errada | Validar conexão logo no B01; fallback para XAMPP padrão (`root`, sem senha) documentado |
| Sessão não persiste | Testar login cedo; conferir `session.save_path` e permissões |
| Tempo gasto em CSS | CSS único e curto; priorizar tabelas/formulários legíveis |
| Esquecer guard/CSRF em uma rota | Checklist de rotas no `SEGURANCA.md` + auditoria B11 |
| IDOR por consulta sem `user_id` | Centralizar buscas em `tickets.php` e revisar todas as queries |
| Seed destrutivo rodado em produção | Scripts marcados como "apenas ambiente local"; `DROP` restrito ao schema de dev |
| Credencial real no repositório | Seed fictício + `config.php` fora do versionamento, com exemplo |

---

## 11. Entregáveis e conteúdo previsto

- **README.md:** requisitos de ambiente, criação do banco, execução (`php -S` ou Apache), credenciais fictícias do seed, roteiro de teste rápido.
- **PLANEJAMENTO.md:** este documento.
- **SEGURANCA.md:** RS01–RS10 → arquivo/função, ameaça mitigada, decisão e limitação conhecida.
- **TESTES.md:** os 12 testes com data, passos, resultado esperado/obtido e status.
- **PROMPTS.md:** prompts de planejamento, modelagem, implementação incremental e auditoria, com ajustes feitos.
- **Git:** commits por incremento (base, banco, auth, CRUD, admin, hardening, docs).

---

## 12. Atualização pós-execução (estado final)

O planejamento foi executado com os seguintes desvios conscientes:

- **Segurança antecipada:** itens antes classificados como "Could"
  (rate limiting, timeout de sessão, auditoria) foram implementados porque a
  auditoria os tratou como necessários para fechar os RS.
- **Revogação de sessão:** incluídas as colunas `ativo` e `session_version`,
  com revalidação no banco a cada requisição.
- **E-mail:** `VARCHAR(254)` (limite prático da RFC 5321), e não 150.
- **Usuário de banco:** `chamados_app` com apenas DML; a aplicação recusa
  conectar como `root`.
- **Testes:** 50 verificações registradas em `TESTES.md` (além dos 12 cenários
  de auditoria do enunciado), com banco restaurado ao seed ao final.
- **Escopo não implementado:** filtros/paginação (B13), edição de conteúdo pelo
  admin, anexos e notificações permanecem fora do MVP.
