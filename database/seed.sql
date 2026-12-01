-- =============================================================================
-- seed.sql — Inicialização com dados FICTÍCIOS
-- Pré-requisito: database/schema.sql já executado.
--
-- Segurança:
--   * Senhas apenas como hash bcrypt (custo 12), compatível com password_verify().
--   * Domínio .test (reservado pela RFC 2606) — nenhum e-mail real.
--   * O administrador é criado AQUI, nunca pelo cadastro público (RS10).
--   * Script idempotente e não destrutivo: pode ser reexecutado sem duplicar
--     usuários ou chamados e sem apagar dados existentes.
--
-- Credenciais de demonstração (NÃO reutilizar fora deste laboratório):
--   Administrador : roberto.admin@exemplo.test  / Admin@2026
--   Funcionário   : carlos.souza@exemplo.test   / Carlos@2026
--   Funcionária   : mariana.lima@exemplo.test   / Mariana@2026
-- =============================================================================

USE chamados;

SET NAMES utf8mb4;

START TRANSACTION;

-- -----------------------------------------------------------------------------
-- Usuários
-- ON DUPLICATE KEY UPDATE id = id  ->  no-op: não sobrescreve cadastro existente.
-- -----------------------------------------------------------------------------
INSERT INTO users (nome, email, password_hash, perfil, created_at) VALUES
  ('Roberto Almeida', 'roberto.admin@exemplo.test',
   '$2y$12$RlwERk2I/4RiY.XaJIsZ8OkQzsCQuawupO.0fJgR25TqkEmWToPfK', 'admin',
   NOW() - INTERVAL 30 DAY),
  ('Carlos Souza', 'carlos.souza@exemplo.test',
   '$2y$12$GMLr.9BQxbsRN6GjbljH0.eUVYGjDsv6KlyTGz92Gd8iTl3KVmBs.', 'funcionario',
   NOW() - INTERVAL 20 DAY),
  ('Mariana Lima', 'mariana.lima@exemplo.test',
   '$2y$12$C9cHOx5v5fSFsqniclmW9eVYn329M/g7GJGGZ6wsn3GFr4uD5px7y', 'funcionario',
   NOW() - INTERVAL 20 DAY)
ON DUPLICATE KEY UPDATE id = id;

-- -----------------------------------------------------------------------------
-- Chamados
-- user_id é resolvido pelo e-mail (não por ID fixo) e NOT EXISTS garante
-- idempotência. Carlos e Mariana possuem chamados distintos (teste de IDOR).
-- -----------------------------------------------------------------------------

-- Carlos — 4 chamados
INSERT INTO tickets (user_id, titulo, descricao, categoria, prioridade, status, resposta, created_at, updated_at)
SELECT u.id,
       'Impressora do 2º andar não imprime',
       'Ao enviar qualquer documento a fila fica parada e o painel da impressora exibe erro de comunicação.',
       'hardware', 'alta', 'pendente', NULL,
       NOW() - INTERVAL 6 DAY, NOW() - INTERVAL 6 DAY
FROM users u
WHERE u.email = 'carlos.souza@exemplo.test'
  AND NOT EXISTS (
    SELECT 1 FROM tickets t
    WHERE t.user_id = u.id AND t.titulo = 'Impressora do 2º andar não imprime'
  );

INSERT INTO tickets (user_id, titulo, descricao, categoria, prioridade, status, resposta, created_at, updated_at)
SELECT u.id,
       'Sem acesso à pasta compartilhada',
       'A pasta do setor financeiro não abre no Explorer; aparece mensagem de acesso negado.',
       'rede', 'media', 'em_atendimento',
       'Permissões de rede sendo revisadas pelo time de infraestrutura.',
       NOW() - INTERVAL 4 DAY, NOW() - INTERVAL 2 DAY
FROM users u
WHERE u.email = 'carlos.souza@exemplo.test'
  AND NOT EXISTS (
    SELECT 1 FROM tickets t
    WHERE t.user_id = u.id AND t.titulo = 'Sem acesso à pasta compartilhada'
  );

INSERT INTO tickets (user_id, titulo, descricao, categoria, prioridade, status, resposta, created_at, updated_at)
SELECT u.id,
       'Instalação do pacote Office',
       'Preciso do pacote de escritório instalado na estação nova para abrir planilhas do setor.',
       'software', 'baixa', 'resolvido',
       'Pacote instalado e ativado. Chamado encerrado.',
       NOW() - INTERVAL 9 DAY, NOW() - INTERVAL 7 DAY
FROM users u
WHERE u.email = 'carlos.souza@exemplo.test'
  AND NOT EXISTS (
    SELECT 1 FROM tickets t
    WHERE t.user_id = u.id AND t.titulo = 'Instalação do pacote Office'
  );

INSERT INTO tickets (user_id, titulo, descricao, categoria, prioridade, status, resposta, created_at, updated_at)
SELECT u.id,
       'Notebook reiniciando sozinho',
       'O notebook reinicia sem aviso durante o expediente, inclusive com a fonte conectada.',
       'hardware', 'media', 'pendente', NULL,
       NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 2 DAY
FROM users u
WHERE u.email = 'carlos.souza@exemplo.test'
  AND NOT EXISTS (
    SELECT 1 FROM tickets t
    WHERE t.user_id = u.id AND t.titulo = 'Notebook reiniciando sozinho'
  );

-- Mariana — 4 chamados
INSERT INTO tickets (user_id, titulo, descricao, categoria, prioridade, status, resposta, created_at, updated_at)
SELECT u.id,
       'Falha de conexão com a VPN',
       'A VPN autentica mas cai após poucos minutos, impedindo o acesso aos sistemas internos.',
       'rede', 'alta', 'em_atendimento',
       'Coletando logs do cliente VPN para análise do time de redes.',
       NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 1 DAY
FROM users u
WHERE u.email = 'mariana.lima@exemplo.test'
  AND NOT EXISTS (
    SELECT 1 FROM tickets t
    WHERE t.user_id = u.id AND t.titulo = 'Falha de conexão com a VPN'
  );

INSERT INTO tickets (user_id, titulo, descricao, categoria, prioridade, status, resposta, created_at, updated_at)
SELECT u.id,
       'Erro ao abrir o sistema de ponto',
       'Ao clicar em registrar ponto o sistema exibe erro 500 e não grava o horário.',
       'software', 'media', 'pendente', NULL,
       NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY
FROM users u
WHERE u.email = 'mariana.lima@exemplo.test'
  AND NOT EXISTS (
    SELECT 1 FROM tickets t
    WHERE t.user_id = u.id AND t.titulo = 'Erro ao abrir o sistema de ponto'
  );

INSERT INTO tickets (user_id, titulo, descricao, categoria, prioridade, status, resposta, created_at, updated_at)
SELECT u.id,
       'Solicitação de segundo monitor',
       'Preciso de um segundo monitor para acompanhar relatórios e planilhas ao mesmo tempo.',
       'hardware', 'baixa', 'resolvido',
       'Monitor entregue e configurado na estação de trabalho.',
       NOW() - INTERVAL 12 DAY, NOW() - INTERVAL 5 DAY
FROM users u
WHERE u.email = 'mariana.lima@exemplo.test'
  AND NOT EXISTS (
    SELECT 1 FROM tickets t
    WHERE t.user_id = u.id AND t.titulo = 'Solicitação de segundo monitor'
  );

INSERT INTO tickets (user_id, titulo, descricao, categoria, prioridade, status, resposta, created_at, updated_at)
SELECT u.id,
       'Dúvida sobre política de backup',
       'Gostaria de saber com que frequência os arquivos da minha estação são copiados.',
       'outros', 'baixa', 'resolvido',
       'Orientada a consultar a política de backup na intranet; dúvida esclarecida.',
       NOW() - INTERVAL 15 DAY, NOW() - INTERVAL 10 DAY
FROM users u
WHERE u.email = 'mariana.lima@exemplo.test'
  AND NOT EXISTS (
    SELECT 1 FROM tickets t
    WHERE t.user_id = u.id AND t.titulo = 'Dúvida sobre política de backup'
  );

COMMIT;

-- -----------------------------------------------------------------------------
-- Conferência rápida (esperado após a primeira execução):
--   users  = 3  (1 admin, 2 funcionários)
--   tickets = 8 (pendentes 3, em_atendimento 2, resolvidos 3)
--   Carlos: 2 pendentes, 1 em atendimento, 1 resolvido
--   Mariana: 1 pendente, 1 em atendimento, 2 resolvidos
-- -----------------------------------------------------------------------------
SELECT perfil, COUNT(*) AS total FROM users GROUP BY perfil;
SELECT status, COUNT(*) AS total FROM tickets GROUP BY status;
