# PROMPTS.md — Registro de uso de IA

Registro dos prompts e instruções usados no desenvolvimento, com as decisões e
ajustes feitos após cada resposta. Os textos são resumos fiéis das solicitações
feitas ao assistente; não incluem dados pessoais nem credenciais reais.

## 1. Leitura do enunciado e planejamento

**Prompt (resumo):**
> Leia o PDF da Atividade Final, extraia requisitos funcionais, requisitos de
> segurança RS01–RS10, entregáveis e critérios de auditoria. Não implemente
> ainda: proponha escopo MoSCoW, backlog priorizado para 120 minutos,
> arquitetura, dependências, critérios de aceitação e riscos.

**Resultado:** `PLANEJAMENTO.md` com escopo Must/Should/Could/Won't, backlog
B01–B13, arquitetura em camadas, matriz de autorização e 12 testes de
auditoria.

**Ajustes:**
- Mantido PHP puro com front controller e rotas por query string, para evitar
  dependência de `mod_rewrite`.
- Definido que recurso de terceiro responde **404**, não 403, para não revelar
  IDs.
- Segurança tratada como requisito bloqueante, não como polimento.

## 2. Modelagem do banco

**Prompt (resumo):**
> Projete o schema MySQL/MariaDB para usuários e chamados, com tipos,
> restrições, índices, FKs e justificativas. Inclua seed idempotente com 1
> admin, 2 funcionários e 8 chamados fictícios. Não use dados ou credenciais
> reais.

**Resultado:** `database/schema.sql`, `database/seed.sql` e
`database/MODELAGEM.md`.

**Ajustes:**
- `INT UNSIGNED` + `AUTO_INCREMENT`; `ENUM` para domínios fechados.
- `ON DELETE RESTRICT` na FK de chamados; `ON DELETE SET NULL` na auditoria.
- `CHECK` como defesa em profundidade, com validação principal na aplicação.
- Seed com `ON DUPLICATE KEY UPDATE id = id` e `NOT EXISTS` para idempotência.

## 3. Incremento de autenticação

**Prompt (resumo):**
> Implemente cadastro, login, logout, guards e CSRF em PHP. O perfil deve ser
> sempre `funcionario` no cadastro público. Use `password_hash`,
> `password_verify`, `session_regenerate_id(true)`, cookie `HttpOnly` e
> `SameSite=Lax`, PDO com prepared statements e escape de saída. Explique onde
> cada RS é atendido.

**Resultado:** `config.php`, `db.php`, `helpers.php`, `csrf.php`, `auth.php`,
views de login/cadastro/layout e front controller inicial.

**Ajustes:**
- Mensagem de login sempre genérica, com hash descartável para reduzir
  diferença de tempo entre e-mail existente e inexistente.
- `csrf_verify()` aplicado a todo POST, inclusive logout.
- Cookie de sessão renomeado para `chamados_sid`.
- Perfil ignorado no POST e gravado literalmente como `'funcionario'` no SQL.

## 4. Auditoria de segurança

**Prompt (resumo):**
> Audite o incremento de autenticação sem presumir que está seguro. Verifique
> autenticação, autorização, SQL Injection, XSS, CSRF, IDOR, sessões e
> escalonamento de privilégios. Liste achados com impacto, evidência e
> correção recomendada. Não altere funcionalidades validadas sem necessidade.

**Resultado:** achados e plano de correção.

**Ajustes incorporados:**
- Revalidação do usuário no banco a cada requisição (`ativo`,
  `session_version`).
- Timeout de inatividade/absoluto e rotação periódica do ID de sessão.
- Rate limiting de login por e-mail e IP.
- Política de senha mais forte (letra+número, limite de 72 bytes, rejeição de
  NUL/controles/senhas comuns).
- Usuário de banco `chamados_app` com apenas DML; aplicação recusa `root`.
- Registro de auditoria sem dados sensíveis.
- Cabeçalhos CSP, `nosniff`, `X-Frame-Options`, `Referrer-Policy`,
  `Permissions-Policy`, `no-store` e HSTS condicional.
- `.htaccess` e guardas contra exposição de código/SQL.

## 5. CRUD de chamados e painéis

**Prompt (resumo):**
> Complete B06–B10: painel do funcionário com contadores escopados, criação com
> autor/status vindos da sessão, edição/exclusão apenas de chamados pendentes
> do dono, painel admin com todos os chamados e autor, transições
> `pendente → em_atendimento → resolvido`, resposta do admin e exclusão por
> admin. Use POST + CSRF e valide tudo no servidor.

**Resultado:** `src/tickets.php`, views `dashboard.php`,
`admin_dashboard.php`, `ticket_form.php`, `ticket_show.php`, rotas e CSS.

**Ajustes:**
- Consultas de funcionário sempre com `user_id`; admin usa consulta global.
- Edição/exclusão com transação e `SELECT ... FOR UPDATE` para revalidar o
  status, evitando corrida entre checagem e escrita.
- Transições inválidas retornam mensagem e não alteram o banco.
- Exclusão por admin permitida em qualquer status; autoria do chamado não é
  alterada por admin.
- `int_param()` aceita apenas dígitos e retorna 0 para entradas malformadas.

## 6. Testes e correções de integração

**Prompt (resumo):**
> Execute os fluxos com curl e banco real: login dos três perfis, CRUD,
> IDOR, CSRF, XSS, SQLi, status inválido, rate limit, revogação de sessão e
> métodos HTTP. Corrija falhas encontradas e registre evidências em
> `TESTES.md`.

**Falhas encontradas e corrigidas:**
- A rota `tickets.delete` lia `id` de `GET`; como a ação é POST, passou a ler
  de `POST` (`int_param('id', 'post')`).
- O servidor de teste precisou de `DB_PORT=3307`; sem isso, a conexão falhava.
- O teste de revogação de sessão exigia incrementar `session_version` sem
  ambiguidade de coluna; o SQL de teste foi ajustado.
- Massa de teste e usuários temporários foram removidos ao final; banco
  restaurado ao seed.

## 7. Documentação final

**Prompt (resumo):**
> Atualize README, SEGURANCA, TESTES, PROMPTS e MODELAGEM para refletir o
> estado final. Inclua instalação, variáveis, rotas, credenciais fictícias,
> matriz RS01–RS10, evidências, limitações e operação segura. Não invente
> resultados: registre apenas o que foi executado.

**Resultado:** documentos na raiz e em `database/`, com 50 verificações
registradas e ressalvas honestas sobre o que não foi testado (por exemplo,
HTTPS real).

## 8. Regras usadas em todas as etapas

- Não implementar funcionalidade fora do backlog aprovado.
- Não alterar comportamento validado sem necessidade.
- Não usar credenciais reais nem dados pessoais.
- Não confiar em validação de HTML5, JavaScript ou parâmetros de URL.
- Toda decisão de segurança precisa apontar arquivo/função e teste.
- Em caso de dúvida entre conveniência e segurança, prevalece a segurança.
