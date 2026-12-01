# Sistema de Chamados — MVP

Aplicação Full Stack (PHP + MySQL) para gerenciamento de chamados de suporte,
com autenticação e autorização verificadas **no servidor**.

## Estado atual (incremento 1)

Implementado:

- Estrutura base (front controller, PDO, helpers, layout e CSS).
- Cadastro público com perfil sempre `funcionario` (RF01, RS01, RS09, RS10).
- Login, logout, sessão regenerada no login e destruída no logout (RF02, RS08).
- Guards `require_login()` / `require_admin()` (RS02, RS03).
- CSRF em todos os POSTs (RS07).
- Escape de saída e cabeçalhos defensivos (RS05).
- Banco: `schema.sql` + `seed.sql` (ver `database/MODELAGEM.md`).

Próximo incremento: CRUD de chamados e painéis.

## Requisitos

- PHP 8.1+ com `pdo_mysql` (e, opcionalmente, `mbstring`).
- MySQL 8.0.16+ ou MariaDB 10.4+.

## Instalação

```bash
mysql -u root -p < database/schema.sql
mysql -u root -p < database/seed.sql
```

Ajuste a conexão por variáveis de ambiente (ou edite `src/config.php`):

| Variável | Padrão |
|---|---|
| `DB_HOST` | `127.0.0.1` |
| `DB_PORT` | `3306` |
| `DB_NAME` | `chamados` |
| `DB_USER` | `root` |
| `DB_PASS` | vazio |
| `APP_DEBUG` | `0` (use `1` apenas localmente) |

## Execução

```bash
# Na raiz do projeto
php -S localhost:8000 -t public
```

Acesse <http://localhost:8000/>.

> Em Apache/XAMPP, aponte o DocumentRoot para `public/` (ou acesse
> `http://localhost/AF/public/`). As rotas usam `?r=...`, sem `mod_rewrite`.

## Contas fictícias (seed)

| Perfil | E-mail | Senha |
|---|---|---|
| Administrador | `roberto.admin@exemplo.test` | `Admin@2026` |
| Funcionário | `carlos.souza@exemplo.test` | `Carlos@2026` |
| Funcionária | `mariana.lima@exemplo.test` | `Mariana@2026` |

Não reutilize essas credenciais fora do laboratório.

## Teste manual deste incremento

1. **Cadastro:** `Criar conta` → preencha nome, e-mail novo e senha (8+). Deve redirecionar ao login com aviso de sucesso.
2. **Perfil forçado:** envie o formulário com um campo extra `perfil=admin` (DevTools ou curl). O usuário criado continua `funcionario`; confira no banco.
3. **E-mail duplicado:** cadastre o mesmo e-mail (inclusive com maiúsculas). Deve exibir erro e não criar registro.
4. **Senhas diferentes:** confirmação divergente deve ser rejeitada.
5. **Login inválido:** senha errada exibe “E-mail ou senha inválidos” (sem dizer qual campo).
6. **Login válido:** redireciona para o painel e o cookie `chamados_sid` muda de valor (DevTools → Application → Cookies).
7. **Sessão:** sem cookie, acesse `?r=dashboard` → deve ir para o login.
8. **Autorização:** logado como Carlos, acesse `?r=admin.dashboard` → 403.
9. **CSRF:** remova o campo `csrf_token` de um POST (ou envie token aleatório) → 403 e nada é gravado.
10. **Logout:** use “Sair” (POST). Depois, tente voltar ao painel → deve exigir login novamente.

Para testar validação de servidor sem a validação do HTML5, use curl (veja `TESTES.md` quando for criado) ou remova os atributos pelo DevTools.

## Estrutura

```
public/index.php        front controller e rotas
public/assets/style.css
src/config.php          conexão e debug
src/db.php              PDO (prepared statements reais)
src/helpers.php         escape, URLs, flash, render
src/csrf.php            token e verificação
src/auth.php            login, logout, guards, cadastro
src/views/              layout + páginas
database/               schema, seed e modelagem
```

## Decisões de segurança já aplicadas

- Senhas com `password_hash()` / `password_verify()`; nunca em texto puro.
- Perfil definido no servidor; o campo `perfil` do formulário é ignorado.
- Sessão com `HttpOnly`, `SameSite=Lax`, `use_strict_mode` e `session_regenerate_id(true)`.
- Toda query com `PDO` e placeholders.
- Toda saída HTML com `e()` (`htmlspecialchars`).
- CSRF com token por sessão e `hash_equals()`.
- Erros internos não são exibidos quando `APP_DEBUG=0`.
