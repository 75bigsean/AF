-- =============================================================================
-- schema.sql — Sistema de Chamados (MVP Full Stack)
-- Alvo: MySQL 8.0+ / MariaDB 10.4+  |  Engine: InnoDB  |  Charset: utf8mb4
--
-- ATENÇÃO: script DESTRUTIVO (DROP TABLE). Use somente no ambiente local
-- de desenvolvimento. Nunca execute em banco com dados reais.
--
-- Ordem de execução:
--   1) mysql -u root -p < database/schema.sql
--   2) mysql -u root -p < database/seed.sql
-- =============================================================================

CREATE DATABASE IF NOT EXISTS chamados
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE chamados;

SET NAMES utf8mb4;

-- Filhos primeiro: tickets referencia users.
DROP TABLE IF EXISTS tickets;
DROP TABLE IF EXISTS users;

-- -----------------------------------------------------------------------------
-- users — funcionários e administradores
-- -----------------------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  nome          VARCHAR(100)  NOT NULL,
  email         VARCHAR(254)  NOT NULL,
  password_hash VARCHAR(255)  NOT NULL,
  perfil        ENUM('funcionario','admin') NOT NULL DEFAULT 'funcionario',
  created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,

  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),

  -- Validação espelhada no servidor (defesa em profundidade).
  CONSTRAINT chk_users_nome
    CHECK (CHAR_LENGTH(TRIM(nome)) BETWEEN 3 AND 100)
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
  -- Contadores globais e futuros filtros do painel administrativo.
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
-- Notas de operação (não executado aqui)
--
-- 1) Menor privilégio para a aplicação (exemplo; ajuste usuário/senha):
--
--    CREATE USER 'chamados_app'@'localhost' IDENTIFIED BY 'TROQUE_ESTA_SENHA';
--    GRANT SELECT, INSERT, UPDATE, DELETE ON chamados.* TO 'chamados_app'@'localhost';
--    -- Sem DROP/ALTER/CREATE: a aplicação não precisa de DDL em runtime.
--
-- 2) A máquina de estados (pendente -> em_atendimento -> resolvido) é
--    validada na aplicação. Não há trigger: regra invisível no banco
--    dificultaria testes e mensagens de erro claras.
-- =============================================================================
