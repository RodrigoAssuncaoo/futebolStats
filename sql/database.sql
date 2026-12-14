-- ============================================================================
-- Base de Dados: Futebol Stats 2022-2023 + Autenticação e Segurança--
-- NOTA para a Hostinger: no phpMyAdmin da Hostinger (onde a BD já existe e tem
-- nome atribuído pelo professor), comente as 3 linhas DROP/CREATE/USE abaixo.
-- ============================================================================

DROP DATABASE IF EXISTS futebol;
CREATE DATABASE futebol CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE futebol;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------- Tabelas de referência (modelo BD) ----------



CREATE TABLE IF NOT EXISTS Competicao (
    id_competicao INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(50) NOT NULL,
    pais VARCHAR(50) NOT NULL,
    CONSTRAINT uq_competicao_nome UNIQUE (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Nacao (
    id_nacao INT AUTO_INCREMENT PRIMARY KEY,
    codigo CHAR(3) NOT NULL,
    CONSTRAINT uq_nacao_codigo UNIQUE (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Posicao (
    id_posicao INT AUTO_INCREMENT PRIMARY KEY,
    codigo CHAR(2) NOT NULL,
    descricao VARCHAR(30) NOT NULL,
    CONSTRAINT uq_posicao_codigo UNIQUE (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Entidades principais (modelo BD) ----------

CREATE TABLE IF NOT EXISTS Equipa (
    id_equipa INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(60) NOT NULL,
    id_competicao INT NOT NULL,
    CONSTRAINT uq_equipa_nome_comp UNIQUE (nome, id_competicao),
    CONSTRAINT fk_equipa_competicao
        FOREIGN KEY (id_competicao) REFERENCES Competicao (id_competicao)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Jogador (
    id_jogador INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    ano_nascimento SMALLINT NOT NULL,
    id_nacao INT NULL,
    id_posicao_principal INT NOT NULL,
    id_posicao_secundaria INT NULL,
    INDEX idx_jogador_nome (nome),
    CONSTRAINT fk_jogador_nacao
        FOREIGN KEY (id_nacao) REFERENCES Nacao (id_nacao)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_jogador_pos_principal
        FOREIGN KEY (id_posicao_principal) REFERENCES Posicao (id_posicao)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_jogador_pos_secundaria
        FOREIGN KEY (id_posicao_secundaria) REFERENCES Posicao (id_posicao)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Participacao (
    id_participacao INT AUTO_INCREMENT PRIMARY KEY,
    id_jogador INT NOT NULL,
    id_equipa INT NOT NULL,
    idade TINYINT UNSIGNED,
    jogos SMALLINT,
    titularidades SMALLINT,
    minutos INT,
    jogos_90 DECIMAL(5,1),
    INDEX idx_participacao_jogador (id_jogador),
    INDEX idx_participacao_equipa (id_equipa),
    CONSTRAINT fk_participacao_jogador
        FOREIGN KEY (id_jogador) REFERENCES Jogador (id_jogador)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_participacao_equipa
        FOREIGN KEY (id_equipa) REFERENCES Equipa (id_equipa)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Relação 1:0..1 com Participacao (PK = FK)
CREATE TABLE IF NOT EXISTS Estatistica (
    id_participacao INT PRIMARY KEY,
    golos SMALLINT,
    remates_p90 DECIMAL(5,2),
    remates_alvo_p90 DECIMAL(5,2),
    assistencias_p90 DECIMAL(5,2),
    passes_cmp_p90 DECIMAL(6,2),
    passes_pct DECIMAL(5,1),
    desarmes_p90 DECIMAL(5,2),
    intercecoes_p90 DECIMAL(5,2),
    amarelos_p90 DECIMAL(5,2),
    vermelhos_p90 DECIMAL(5,2),
    CONSTRAINT fk_estatistica_participacao
        FOREIGN KEY (id_participacao) REFERENCES Participacao (id_participacao)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Tabelas de autenticação e segurança (Programação para a Web) ----------

CREATE TABLE IF NOT EXISTS Utilizador (
    id_utilizador INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('utilizador', 'admin') NOT NULL DEFAULT 'utilizador',
    email_verificado TINYINT(1) NOT NULL DEFAULT 0,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultimo_login DATETIME NULL,
    CONSTRAINT uq_utilizador_email UNIQUE (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS TokenAutenticacao (
    id_token INT AUTO_INCREMENT PRIMARY KEY,
    id_utilizador INT NOT NULL,
    tipo ENUM('verificacao_email', 'recuperacao_password') NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expira_em DATETIME NOT NULL,
    usado_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_token_hash UNIQUE (token_hash),
    INDEX idx_token_utilizador_tipo (id_utilizador, tipo),
    CONSTRAINT fk_token_utilizador
        FOREIGN KEY (id_utilizador) REFERENCES Utilizador (id_utilizador)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS TentativaLogin (
    id_tentativa INT AUTO_INCREMENT PRIMARY KEY,
    acao ENUM('login', 'recuperacao') NOT NULL DEFAULT 'login',
    email VARCHAR(190) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    sucesso TINYINT(1) NOT NULL DEFAULT 0,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tentativa_email_tempo (acao, email, criado_em),
    INDEX idx_tentativa_ip_tempo (acao, ip, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------- Contas de teste iniciais ----------
-- Administrador: admin@futebolstats.pt / Admin123!
-- Utilizador:    user@futebolstats.pt  / User123!
INSERT IGNORE INTO Utilizador (nome, email, password_hash, role, email_verificado, ativo) VALUES
('Administrador', 'admin@futebolstats.pt', '$2y$12$rH7dtcGmxc8F5y1MQkLKmO9WwzPpqz7S7G7mfRMwLn3/c9ROVdieq', 'admin', 1, 1),
('Utilizador Demo', 'user@futebolstats.pt', '$2y$12$bWSThvSfjBqGpl8YYGVRhenhOIXMatN4/YQUBkeTT5NRSEgF1m9Qq', 'utilizador', 1, 1);
