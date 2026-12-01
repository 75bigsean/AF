# TESTES.md — Evidências (incremento 1: autenticação)

Ambiente da validação automatizada:

- PHP 8.4.28 (NTS, Windows x64) com `pdo_mysql` e `mbstring`.
- MariaDB 11.4.14 executando localmente em `127.0.0.1:3307`.
- Banco recriado com `database/schema.sql` + `database/seed.sql`.
- Servidor embutido: `php -S 127.0.0.1:8123 -t public` com `APP_DEBUG=1`.

Resultado: **31/31 verificações aprovadas**. Nenhum warning, notice ou
deprecation foi registrado no log do servidor durante os testes.

| Grupo | Verificações | Resultado |
|---|---|---|
| Seed idempotente (reexecução) | 2 | 2/2 |
| Cadastro, perfil forçado e hash | 5 | 5/5 |
| E-mail duplicado (case-insensitive) | 3 | 3/3 |
| Login, sessão e painel | 5 | 5/5 |
| Autorização administrativa | 3 | 3/3 |
| Credenciais inválidas e SQL Injection | 5 | 5/5 |
| CSRF | 3 | 3/3 |
| XSS armazenado no nome | 2 | 2/2 |
| Logout e método | 3 | 3/3 |

## O que foi verificado

1. `seed.sql` reexecutado não duplica usuários (3) nem chamados (8).
2. Cadastro válido retorna 302 e cria usuário; `perfil=admin` enviado no corpo é ignorado (permanece `funcionario`).
3. `password_hash` no banco começa com `$2y$`; nenhuma senha em texto puro.
4. E-mail duplicado com maiúsculas é rejeitado e não cria novo registro.
5. Login válido retorna 302; o ID da sessão (`chamados_sid`) muda após autenticar.
6. Dashboard exibe o nome do usuário autenticado.
7. Funcionário autenticado recebe **403** em `?r=admin.dashboard`.
8. Admin autentica e acessa o painel administrativo.
9. Senha incorreta não autentica e exibe mensagem genérica.
10. `' OR '1'='1` no e-mail não autentica (prepared statement).
11. POST de cadastro sem token ou com token inválido retorna **403** e não grava.
12. `<script>alert(1)</script>` no nome é renderizado como `&lt;script&gt;...`, sem HTML cru.
13. Logout via POST retorna 302; depois disso o dashboard volta a exigir login.
14. Logout via GET retorna **405**.

Os usuários criados durante os testes (`ana.teste@` e `xss.teste@`) foram
removidos ao final; o banco ficou no estado do seed (3 usuários, 8 chamados).

## Reprodução manual (ambiente local)

Pré-requisito: banco carregado e aplicação rodando (`php -S localhost:8000 -t public`).

### 1. Cadastro e perfil forçado

1. Acesse **Criar conta** e cadastre um e-mail novo.
2. Confirme no banco:

```sql
SELECT email, perfil, LEFT(password_hash, 4) FROM users WHERE email = 'seu@email.test';
-- perfil deve ser 'funcionario' e o hash deve começar com $2y$
```

3. Repita o cadastro enviando `perfil=admin` pelo DevTools (campo escondido) ou via curl. O perfil continua `funcionario`.

### 2. CSRF

Com uma sessão aberta, envie um POST sem o campo `csrf_token`:

```bash
curl -i -X POST "http://localhost:8000/index.php?r=register" \
  --data "nome=Teste CSRF&email=csrf@exemplo.test&senha=Senha@2026&senha_confirmacao=Senha@2026"
# Esperado: HTTP/1.1 403
```

### 3. Sessão e autorização

1. Faça login como Carlos e copie o valor do cookie `chamados_sid` antes e depois: ele deve mudar.
2. Acesse `?r=admin.dashboard`: esperado **403**.
3. Faça logout e tente `?r=dashboard`: esperado redirecionamento para o login.
4. Acesse `?r=logout` por GET: esperado **405**.

### 4. XSS

1. Cadastre um usuário com nome `<script>alert(1)</script>`.
2. Faça login e abra o painel.
3. Verifique no código-fonte que o texto aparece como `&lt;script&gt;...` e que nenhum alerta é executado.

### 5. SQL Injection

No login, use e-mail `' OR '1'='1` e qualquer senha: a autenticação deve falhar.
