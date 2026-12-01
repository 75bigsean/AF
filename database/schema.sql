-- =============================================================================
-- schema.sql — Sistema de Chamados (MVP Full Stack)
-- Alvo: MySQL 8.0+ / MariaDB 10.4+  |  Engine: InnoDB  |  Charset: utf8mb4
--
-- ATENÇÃO: script DESTRUTIVO (DROP TABLE). Use somente no ambiente local
-- de desenvolvimento. Nunca execute em banco com dados reais.
--
-- Ordem de execução (como administrador do SGBD):
--   1) mysql -u root -p < database/schema.sql
--   2) mysql -u root -p < database/seed.sql
--
-- O passo 1 também cria o usuário de aplicação `chamados_app`, com apenas
-- SELECT/INSERT/UPDATE/DELETE no schema `chamados` (sem DDL e sem acesso a
-- outros bancos). A senha abaixo é de LABORATÓRIO e deve ser trocada em
-- qualquer ambiente compartilhado, junto com DB_USER/DB_PASS.
-- =============================================================================

CREATE DATABASE IF NOT EXISTS chamados
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE chamados;

SET NAMES utf8mb4;

-- -----------------------------------------------------------------------------
-- Usuário de menor privilégio para a aplicação (RS04 / defesa em profundidade).
-- A aplicação nunca deve conectar como root.
-- -----------------------------------------------------------------------------
CREATE USER IF NOT EXISTS 'chamados_app'@'localhost'
  IDENTIFIED BY 'Chamados_App@2026!';
ALTER USER 'chamados_app'@'localhost'
  IDENTIFIED BY 'Chamados_App@2026!';

CREATE USER IF NOT EXISTS 'chamados_app'@'127.0.0.1'
  IDENTIFIED BY 'Chamados_App@2026!';
ALTER USER 'chamados_app'@'127.0.0.1'
  IDENTIFIED BY 'Chamados_App@2026!';

GRANT SELECT, INSERT, UPDATE, DELETE ON chamados.* TO 'chamados_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON chamados.* TO 'chamados_app'@'127.0.0.1';

-- Filhos primeiro: audit_log e tickets referenciam users.
DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS tickets;
DROP TABLE IF EXISTS users;

-- -----------------------------------------------------------------------------
-- users — funcionários e administradores
-- -----------------------------------------------------------------------------
CREATE TABLE users (
  id              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  nome            VARCHAR(100)  NOT NULL,
  email           VARCHAR(254)  NOT NULL,
  password_hash   VARCHAR(255)  NOT NULL,
  perfil          ENUM('funcionario','admin') NOT NULL DEFAULT 'funcionario',
  ativo           TINYINT(1)    NOT NULL DEFAULT 1,
  session_version INT UNSIGNED  NOT NULL DEFAULT 0,
  last_login      DATETIME      NULL,
  created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),

  -- Validação espelhada no servidor (defesa em profundidade).
  CONSTRAINT chk_users_nome
    CHECK (CHAR_LENGTH(TRIM(nome)) BETWEEN 3 AND 100),
  CONSTRAINT chk_users_ativo
    CHECK (ativo IN (0, 1))
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- tickets — chamados de suporte (1 usuário : N chamados)
-- -----------------------------------------------------------------------------
CREATE TABLE tickets (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  titulo     VARCHAR(150) NOT NULL,
  descricao  TEXT         NOT NULL,
  categoria  ENUM('hardware','software','rede','outros') NOT NULL,
  prioridade ENUM('baixa','media','alta')                NOT NULL,
  status     ENUM('pendente','em_atendimento','resolvido') NOT NULL DEFAULT 'pendente',
  resposta   TEXT         NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                          ON UPDATE CURRENT_TIMESTAMP,

  PRIMARY KEY (id),

  -- Listagem/contadores do funcionário e suporte ao índice da FK.
  KEY idx_tickets_user_status (user_id, status),
  -- Contadores globais e filtros do painel administrativo.
  KEY idx_tickets_status_prioridade (status, prioridade),

  CONSTRAINT fk_tickets_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE RESTRICT
    ON UPDATE CASCADE,

  CONSTRAINT chk_tickets_titulo
    CHECK (CHAR_LENGTH(TRIM(titulo)) BETWEEN 3 AND 150),
  CONSTRAINT chk_tickets_descricao
    CHECK (CHAR_LENGTH(TRIM(descricao)) BETWEEN 10 AND 5000),
  -- NULL = ainda sem resposta; string vazia é rejeitada.
  CONSTRAINT chk_tickets_resposta
    CHECK (resposta IS NULL OR CHAR_LENGTH(TRIM(resposta)) BETWEEN 3 AND 5000)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- login_attempts — limitação de tentativas (anti brute force / credential
-- stuffing). Guarda apenas falhas recentes; sucessos limpam o histórico do
-- e-mail. Não guarda senha nem token.
-- -----------------------------------------------------------------------------
CREATE TABLE login_attempts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email        VARCHAR(254)    NOT NULL,
  ip           VARCHAR(45)     NOT NULL,
  attempted_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (id),
  KEY idx_login_attempts_email (email, attempted_at),
  KEY idx_login_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- audit_log — trilha de eventos de segurança (sem senhas/tokens).
-- user_id pode ficar NULL após exclusão do usuário (ON DELETE SET NULL).
-- -----------------------------------------------------------------------------
CREATE TABLE audit_log (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED    NULL,
  email      VARCHAR(254)    NULL,
  event      VARCHAR(60)     NOT NULL,
  outcome    ENUM('success','failure') NOT NULL,
  ip         VARCHAR(45)     NOT NULL,
  user_agent VARCHAR(255)    NULL,
  details    VARCHAR(1000)   NULL,
  created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (id),
  KEY idx_audit_created (created_at),
  KEY idx_audit_user (user_id, created_at),
  KEY idx_audit_event (event, created_at),

  CONSTRAINT fk_audit_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Notas de operação
--
-- 1) A máquina de estados (pendente -> em_atendimento -> resolvido) é
--    validada na aplicação. Não há trigger: regra invisível no banco
--    dificultaria testes e mensagens de erro claras.
-- 2) Para revogar todas as sessões de um usuário, incremente
--    users.session_version. A aplicação derruba a sessão na requisição
--    seguinte. Para desativar o acesso, use users.ativo = 0.
-- =============================================================================
