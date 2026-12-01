# Sistema de Chamados — Atividade Final Full Stack

Aplicação web em **PHP + MySQL** para abertura e atendimento de chamados de
suporte. Autenticação, autorização, validação e proteção contra os ataques
pedidos no enunciado são verificadas **no servidor**.

## Escopo implementado

- **Funcionário:** cadastro, login/logout, abertura de chamados, listagem
  apenas dos próprios chamados, edição/exclusão de chamados pendentes,
  acompanhamento de status e da resposta do suporte.
- **Administrador:** login/logout, listagem de todos os chamados com autor,
  contadores globais, alteração de status
  (`pendente → em_atendimento → resolvido`), resposta ao autor e exclusão de
  qualquer chamado.
- **Segurança:** RS01–RS10 implementados e testados (ver `SEGURANCA.md`), com
  auditoria em `audit_log`, limitação de tentativas de login e revogação de
  sessão por usuário.
- **Documentos:** `README.md`, `PLANEJAMENTO.md`, `SEGURANCA.md`, `TESTES.md`,
  `PROMPTS.md` e `database/MODELAGEM.md`.

## Requisitos de ambiente

- PHP **8.1+** com `pdo_mysql`; `mbstring` é recomendado (há fallback).
- MySQL **8.0.16+** ou MariaDB **10.4+**.
- Servidor web com DocumentRoot em `public/` (Apache/XAMPP ou `php -S`).

## Instalação

Execute como administrador do SGBD, na raiz do projeto:

```bash
mysql -u root -p < database/schema.sql
mysql -u root -p < database/seed.sql
```

O `schema.sql`:

1. cria o banco `chamados` (utf8mb4);
2. cria o usuário de aplicação `chamados_app` (senha de laboratório
   `Chamados_App@2026!`) com apenas `SELECT/INSERT/UPDATE/DELETE` no schema
   — **sem DDL**;
3. recria as tabelas `users`, `tickets`, `login_attempts` e `audit_log`.

> **Atenção:** o schema é destrutivo (`DROP TABLE`). Use apenas em ambiente
> local. Em ambiente compartilhado, troque a senha de `chamados_app` e ajuste
> `DB_PASS` (ambiente ou `src/config.local.php`).

### Configuração

A precedência é: **variáveis de ambiente > `src/config.local.php` > padrões**.

| Variável | Padrão | Observação |
|---|---|---|
| `DB_HOST` | `127.0.0.1` | |
| `DB_PORT` | `3306` | |
| `DB_NAME` | `chamados` | |
| `DB_USER` | `chamados_app` | a aplicação recusa iniciar como `root` |
| `DB_PASS` | `Chamados_App@2026!` | credencial de laboratório |
| `APP_DEBUG` | `0` | use `1` somente localmente |
| `FORCE_HTTPS` | `0` | `1` redireciona HTTP → HTTPS |
| `TRUST_PROXY` | `0` | `1` somente atrás de proxy TLS controlado |
| `CANONICAL_HOST` | vazio | host usado no redirecionamento HTTPS |

Para configuração local sem versionar segredos:

```bash
cp src/config.local.php.example src/config.local.php
# edite src/config.local.php
```

`src/config.local.php` está no `.gitignore`.

## Execução

```bash
# Na raiz do projeto
php -S 127.0.0.1:8000 -t public
```

Acesse <http://127.0.0.1:8000/>.

Com Apache/XAMPP, aponte o **DocumentRoot para `public/`**. Se for necessário
servir a partir da raiz do projeto, os arquivos `.htaccess` bloqueiam
`src/`, `database/`, `.git` e extensões sensíveis — mas essa configuração é
apenas uma contingência; o correto é usar `public/` como raiz.

## Rotas

| Método | Rota | Acesso |
|---|---|---|
| GET | `?r=login` | público |
| POST | `?r=login` | público |
| GET | `?r=register` | público |
| POST | `?r=register` | público |
| POST | `?r=logout` | autenticado |
| GET | `?r=dashboard` | autenticado (funcionário) |
| GET/POST | `?r=tickets.new` | autenticado |
| GET | `?r=tickets.show&id=` | dono ou admin |
| GET/POST | `?r=tickets.edit&id=` | dono, somente `pendente` |
| POST | `?r=tickets.delete` | dono + `pendente`, ou admin |
| GET | `?r=admin.dashboard` | admin |
| GET | `?r=admin.tickets` | admin |
| POST | `?r=admin.status` | admin |
| POST | `?r=admin.reply` | admin |

Rotas de leitura só aceitam `GET`/`HEAD`; escritas só aceitam `POST` e exigem
token CSRF.

## Contas fictícias (seed)

| Perfil | E-mail | Senha |
|---|---|---|
| Administrador | `roberto.admin@exemplo.test` | `Admin@2026` |
| Funcionário | `carlos.souza@exemplo.test` | `Carlos@2026` |
| Funcionária | `mariana.lima@exemplo.test` | `Mariana@2026` |

Dados fictícios, domínio reservado `.test`. **Não reutilize fora do
laboratório.**

## Roteiro rápido de verificação

1. Suba o banco e o servidor; acesse `?r=login` e confirme o cookie
   `chamados_sid` com `HttpOnly` e `SameSite=Lax`.
2. Entre como Carlos: o painel mostra apenas os chamados dele; abrir, editar e
   excluir funcionam apenas enquanto o chamado está **pendente**.
3. Tente `?r=admin.dashboard` como Carlos → **403**; tente abrir um ID de
   Mariana → **404**.
4. Entre como Roberto: veja todos os chamados, altere status nas transições
   válidas e responda. Saltos de status são rejeitados.
5. Envie um POST sem `csrf_token` → **403**. Tente login com
   `' OR '1'='1` → não autentica.
6. Cadastre um chamado com `<script>alert(1)</script>` no título → o texto
   aparece escapado, sem execução.
7. Faça logout e tente voltar ao painel → redireciona ao login.

Evidências completas em `TESTES.md`.

## Estrutura

```
public/
  index.php            front controller, headers e rotas
  assets/style.css     CSS único, sem build
  .htaccess            cabeçalhos e proteção de diretório
src/
  config.php           configuração (env > local > padrões)
  config.local.php.example
  db.php               PDO singleton, prepared statements reais
  helpers.php          escape, URLs, métodos, flash, render
  auth.php             cadastro, login/logout, sessão, guards, rate limit
  audit.php            trilha de auditoria (sem senhas/tokens)
  csrf.php             token por sessão + hash_equals
  tickets.php          CRUD, propriedade e máquina de estados
  views/               layout e páginas
database/
  schema.sql           DDL, usuário de aplicação e grants
  seed.sql             dados fictícios idempotentes
  MODELAGEM.md         decisões de modelagem
```

## Decisões de segurança (resumo)

- Senhas com `password_hash()` / `password_verify()` (bcrypt) e rehash
  transparente.
- Perfil definido no servidor; o campo `perfil` do POST é ignorado.
- Sessão com `HttpOnly`, `SameSite=Lax`, `use_strict_mode`, `Secure` sob
  HTTPS, regeneração no login e rotação periódica; logout destrói a sessão e
  expira o cookie.
- Timeout de inatividade (30 min) e absoluto (8 h).
- Revalidação do usuário no banco a cada requisição (`ativo` e
  `session_version`), revogando sessões de usuários desativados/rebaixados.
- Toda query com PDO e placeholders; `EMULATE_PREPARES = false`.
- Toda saída HTML com `e()` (`htmlspecialchars`).
- CSRF com token por sessão e `hash_equals()` em todo POST.
- Recursos de terceiros respondem **404** para não confirmar a existência do
  ID (IDOR).
- Validação server-side de tamanhos, formatos, whitelists e política de senha.
- Rate limiting de login por e-mail e por IP.
- Cabeçalhos `CSP`, `nosniff`, `X-Frame-Options`, `Referrer-Policy`,
  `Permissions-Policy`, `Cache-Control: no-store` e HSTS sob HTTPS.
- Erros internos não são exibidos com `APP_DEBUG=0`.
