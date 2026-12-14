-- =====================================================================
--  Football Player Stats 2022-2023 — Scouting App
--  Script 1: criação das tabelas e restantes objetos da base de dados
--  SGBD: MySQL 8 / MariaDB 10.6+ (compatível com phpMyAdmin e Hostinger)
--  Grupo 7 — Bernardo Cruz (250000847), Rodrigo Assunção (250001471)
-- =====================================================================

-- Em local (XAMPP): criar e selecionar a base de dados.
-- No Hostinger a base de dados é criada no hPanel; nesse caso comentar
-- as duas linhas seguintes e selecionar a BD no phpMyAdmin.
CREATE DATABASE IF NOT EXISTS football_db
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE football_db;

-- ---------------------------------------------------------------------
-- Limpeza (permite voltar a correr o script do início)
-- ---------------------------------------------------------------------
DROP PROCEDURE IF EXISTS sp_search_players;
DROP PROCEDURE IF EXISTS sp_top_scorers_by_competition;
DROP PROCEDURE IF EXISTS sp_compare_players;
DROP FUNCTION  IF EXISTS fn_per90;
DROP VIEW IF EXISTS vw_young_players;
DROP VIEW IF EXISTS vw_top_scorers;
DROP VIEW IF EXISTS vw_player_totals;
DROP VIEW IF EXISTS vw_player_overview;
DROP TABLE IF EXISTS login_attempt;
DROP TABLE IF EXISTS auth_token;
DROP TABLE IF EXISTS app_user;
DROP TABLE IF EXISTS statistics;
DROP TABLE IF EXISTS participation;
DROP TABLE IF EXISTS player;
DROP TABLE IF EXISTS team;
DROP TABLE IF EXISTS `position`;
DROP TABLE IF EXISTS nation;
DROP TABLE IF EXISTS competition;

-- ---------------------------------------------------------------------
-- 1. Tabelas
-- ---------------------------------------------------------------------
CREATE TABLE competition (
    id_competition INT AUTO_INCREMENT PRIMARY KEY,
    name           VARCHAR(50) NOT NULL,
    country        VARCHAR(50) NOT NULL,
    CONSTRAINT uq_competition_name UNIQUE (name)
) ENGINE=InnoDB;

CREATE TABLE team (
    id_team        INT AUTO_INCREMENT PRIMARY KEY,
    name           VARCHAR(60) NOT NULL,
    competition_id INT NOT NULL,
    CONSTRAINT uq_team_name UNIQUE (name),
    CONSTRAINT fk_team_competition FOREIGN KEY (competition_id)
        REFERENCES competition(id_competition) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE nation (
    id_nation INT AUTO_INCREMENT PRIMARY KEY,
    code      CHAR(3) NOT NULL,
    CONSTRAINT uq_nation_code UNIQUE (code)
) ENGINE=InnoDB;

CREATE TABLE `position` (
    id_position INT AUTO_INCREMENT PRIMARY KEY,
    code        CHAR(2) NOT NULL,
    description VARCHAR(30) NOT NULL,
    CONSTRAINT uq_position_code UNIQUE (code)
) ENGINE=InnoDB;

CREATE TABLE player (
    id_player             INT AUTO_INCREMENT PRIMARY KEY,
    name                  VARCHAR(100) NOT NULL,
    birth_year            SMALLINT NOT NULL,
    nation_id             INT NULL,
    main_position_id      INT NOT NULL,
    secondary_position_id INT NULL,
    CONSTRAINT uq_player UNIQUE (name, birth_year),
    CONSTRAINT chk_birth_year CHECK (birth_year BETWEEN 1970 AND 2010),
    CONSTRAINT fk_player_nation FOREIGN KEY (nation_id)
        REFERENCES nation(id_nation) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_player_main_position FOREIGN KEY (main_position_id)
        REFERENCES `position`(id_position) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_player_secondary_position FOREIGN KEY (secondary_position_id)
        REFERENCES `position`(id_position) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE INDEX idx_player_name ON player(name);

CREATE TABLE participation (
    id_participation INT AUTO_INCREMENT PRIMARY KEY,
    player_id        INT NOT NULL,
    team_id          INT NOT NULL,
    age              TINYINT NOT NULL,
    matches_played   SMALLINT NOT NULL DEFAULT 0,
    starts           SMALLINT NOT NULL DEFAULT 0,
    minutes          INT NOT NULL DEFAULT 0,
    nineties         DECIMAL(5,1) NULL,          -- calculado pelo trigger
    CONSTRAINT uq_player_team UNIQUE (player_id, team_id),
    CONSTRAINT chk_age CHECK (age BETWEEN 14 AND 50),
    CONSTRAINT chk_minutes CHECK (minutes >= 0),
    CONSTRAINT chk_starts CHECK (starts <= matches_played),
    CONSTRAINT fk_participation_player FOREIGN KEY (player_id)
        REFERENCES player(id_player) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_participation_team FOREIGN KEY (team_id)
        REFERENCES team(id_team) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- goals = total da época; restantes métricas = valores por 90 minutos (_p90)
CREATE TABLE statistics (
    id_statistics        INT AUTO_INCREMENT PRIMARY KEY,
    participation_id     INT NOT NULL,
    goals                SMALLINT NOT NULL DEFAULT 0,
    shots_p90            DECIMAL(5,2) NOT NULL DEFAULT 0,
    shots_on_target_p90  DECIMAL(5,2) NOT NULL DEFAULT 0,
    assists_p90          DECIMAL(5,2) NOT NULL DEFAULT 0,
    passes_completed_p90 DECIMAL(6,2) NOT NULL DEFAULT 0,
    pass_completion_pct  DECIMAL(5,1) NOT NULL DEFAULT 0,
    tackles_p90          DECIMAL(5,2) NOT NULL DEFAULT 0,
    interceptions_p90    DECIMAL(5,2) NOT NULL DEFAULT 0,
    yellow_cards_p90     DECIMAL(5,2) NOT NULL DEFAULT 0,
    red_cards_p90        DECIMAL(5,2) NOT NULL DEFAULT 0,
    CONSTRAINT uq_statistics_participation UNIQUE (participation_id),
    CONSTRAINT chk_goals CHECK (goals >= 0),
    CONSTRAINT chk_pass_pct CHECK (pass_completion_pct BETWEEN 0 AND 100),
    CONSTRAINT fk_statistics_participation FOREIGN KEY (participation_id)
        REFERENCES participation(id_participation) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- 1b. Tabelas de autenticação (usadas pela aplicação web)
-- ---------------------------------------------------------------------
CREATE TABLE app_user (
    id_app_user    INT AUTO_INCREMENT PRIMARY KEY,
    name           VARCHAR(100) NOT NULL,
    email          VARCHAR(190) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    role           ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    email_verified TINYINT(1) NOT NULL DEFAULT 0,
    active         TINYINT(1) NOT NULL DEFAULT 1,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login     DATETIME NULL,
    CONSTRAINT uq_app_user_email UNIQUE (email)
) ENGINE=InnoDB;

-- tokens de uso único (guardados em hash SHA-256)
CREATE TABLE auth_token (
    id_auth_token INT AUTO_INCREMENT PRIMARY KEY,
    app_user_id   INT NOT NULL,
    type          ENUM('email_verification', 'password_reset') NOT NULL,
    token_hash    CHAR(64) NOT NULL,
    expires_at    DATETIME NOT NULL,
    used_at       DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_auth_token_hash UNIQUE (token_hash),
    INDEX idx_auth_token_user_type (app_user_id, type),
    CONSTRAINT fk_auth_token_app_user FOREIGN KEY (app_user_id)
        REFERENCES app_user(id_app_user) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- tentativas de login / recuperação (limite por email e por IP)
CREATE TABLE login_attempt (
    id_login_attempt INT AUTO_INCREMENT PRIMARY KEY,
    action     ENUM('login', 'password_reset') NOT NULL DEFAULT 'login',
    email      VARCHAR(190) NOT NULL,
    ip         VARCHAR(45) NOT NULL,
    success    TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_attempt_email (action, email, created_at),
    INDEX idx_login_attempt_ip (action, ip, created_at)
) ENGINE=InnoDB;

-- Contas de teste: admin@futebolstats.pt / Admin123!  ·  user@futebolstats.pt / User123!
INSERT INTO app_user (name, email, password_hash, role, email_verified, active) VALUES
('Administrador', 'admin@futebolstats.pt', '$2y$12$rH7dtcGmxc8F5y1MQkLKmO9WwzPpqz7S7G7mfRMwLn3/c9ROVdieq', 'admin', 1, 1),
('Utilizador Demo', 'user@futebolstats.pt', '$2y$12$bWSThvSfjBqGpl8YYGVRhenhOIXMatN4/YQUBkeTT5NRSEgF1m9Qq', 'user', 1, 1);

-- ---------------------------------------------------------------------
-- 2. Função
-- ---------------------------------------------------------------------
DELIMITER $$

-- Converte um valor total num valor por 90 minutos
CREATE FUNCTION fn_per90(p_value DECIMAL(10,2), p_minutes INT)
RETURNS DECIMAL(6,2)
DETERMINISTIC NO SQL
BEGIN
    IF p_minutes IS NULL OR p_minutes = 0 THEN
        RETURN 0;
    END IF;
    RETURN ROUND(p_value * 90 / p_minutes, 2);
END$$

-- ---------------------------------------------------------------------
-- 3. Triggers — calculam os "jogos de 90 minutos" a partir dos minutos
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_participation_bi
BEFORE INSERT ON participation
FOR EACH ROW
BEGIN
    SET NEW.nineties = ROUND(NEW.minutes / 90, 1);
END$$

CREATE TRIGGER trg_participation_bu
BEFORE UPDATE ON participation
FOR EACH ROW
BEGIN
    SET NEW.nineties = ROUND(NEW.minutes / 90, 1);
END$$

DELIMITER ;

-- ---------------------------------------------------------------------
-- 4. Views
-- ---------------------------------------------------------------------

-- Uma linha por jogador e equipa, com toda a informação para a pesquisa
CREATE VIEW vw_player_overview AS
SELECT  p.id_player,
        pa.id_participation,
        p.name               AS player,
        p.birth_year,
        pa.age,
        n.code               AS nation,
        mp.code              AS main_position,
        sp.code              AS secondary_position,
        t.name               AS team,
        c.id_competition,
        c.name               AS competition,
        pa.matches_played,
        pa.starts,
        pa.minutes,
        pa.nineties,
        s.goals,
        fn_per90(s.goals, pa.minutes) AS goals_p90,
        s.shots_p90,
        s.shots_on_target_p90,
        s.assists_p90,
        s.passes_completed_p90,
        s.pass_completion_pct,
        s.tackles_p90,
        s.interceptions_p90,
        s.yellow_cards_p90,
        s.red_cards_p90
FROM participation pa
JOIN player p           ON p.id_player = pa.player_id
JOIN team t             ON t.id_team = pa.team_id
JOIN competition c      ON c.id_competition = t.competition_id
JOIN `position` mp        ON mp.id_position = p.main_position_id
LEFT JOIN `position` sp   ON sp.id_position = p.secondary_position_id
LEFT JOIN nation n      ON n.id_nation = p.nation_id
LEFT JOIN statistics s  ON s.participation_id = pa.id_participation;

-- Uma linha por jogador com a época toda (soma as equipas de quem mudou de clube).
-- As métricas por 90 minutos são médias ponderadas pelos minutos jogados.
CREATE VIEW vw_player_totals AS
SELECT  p.id_player,
        p.name                                   AS player,
        MAX(pa.age)                              AS age,
        n.code                                   AS nation,
        mp.code                                  AS main_position,
        GROUP_CONCAT(t.name ORDER BY t.name SEPARATOR ' / ') AS teams,
        COUNT(*)                                 AS num_teams,
        SUM(pa.matches_played)                   AS matches_played,
        SUM(pa.starts)                           AS starts,
        SUM(pa.minutes)                          AS minutes,
        SUM(s.goals)                             AS goals,
        fn_per90(SUM(s.goals), SUM(pa.minutes))  AS goals_p90,
        ROUND(SUM(s.shots_p90 * pa.minutes) / NULLIF(SUM(pa.minutes), 0), 2)            AS shots_p90,
        ROUND(SUM(s.assists_p90 * pa.minutes) / NULLIF(SUM(pa.minutes), 0), 2)          AS assists_p90,
        ROUND(SUM(s.passes_completed_p90 * pa.minutes) / NULLIF(SUM(pa.minutes), 0), 2) AS passes_completed_p90,
        ROUND(SUM(s.pass_completion_pct * pa.minutes) / NULLIF(SUM(pa.minutes), 0), 1)  AS pass_completion_pct,
        ROUND(SUM(s.tackles_p90 * pa.minutes) / NULLIF(SUM(pa.minutes), 0), 2)          AS tackles_p90,
        ROUND(SUM(s.interceptions_p90 * pa.minutes) / NULLIF(SUM(pa.minutes), 0), 2)    AS interceptions_p90
FROM player p
JOIN participation pa  ON pa.player_id = p.id_player
JOIN team t            ON t.id_team = pa.team_id
JOIN `position` mp       ON mp.id_position = p.main_position_id
LEFT JOIN nation n     ON n.id_nation = p.nation_id
LEFT JOIN statistics s ON s.participation_id = pa.id_participation
GROUP BY p.id_player, p.name, n.code, mp.code;

-- Melhores marcadores, com a posição no ranking dentro de cada competição
CREATE VIEW vw_top_scorers AS
SELECT  competition,
        RANK() OVER (PARTITION BY id_competition ORDER BY goals DESC) AS ranking,
        player, team, nation, main_position, goals, minutes, goals_p90
FROM vw_player_overview
WHERE goals > 0;

-- Jogadores jovens (até 21 anos) com mais minutos
CREATE VIEW vw_young_players AS
SELECT  player, age, nation, main_position, team, competition,
        matches_played, starts, minutes, goals
FROM vw_player_overview
WHERE age <= 21;

-- ---------------------------------------------------------------------
-- 5. Stored procedures
-- ---------------------------------------------------------------------
DELIMITER $$

-- Pesquisa com filtros. Um parâmetro a NULL significa "sem filtro".
CREATE PROCEDURE sp_search_players(
    IN p_name           VARCHAR(100),
    IN p_competition_id INT,
    IN p_position       CHAR(2),
    IN p_min_age        INT,
    IN p_max_age        INT,
    IN p_nation         CHAR(3),
    IN p_min_minutes    INT
)
BEGIN
    SELECT id_player, player, age, nation, main_position, secondary_position,
           team, competition, matches_played, minutes, goals, assists_p90
    FROM vw_player_overview
    WHERE (p_name IS NULL           OR player LIKE CONCAT('%', p_name, '%'))
      AND (p_competition_id IS NULL OR id_competition = p_competition_id)
      AND (p_position IS NULL       OR main_position = p_position
                                    OR secondary_position = p_position)
      AND (p_min_age IS NULL        OR age >= p_min_age)
      AND (p_max_age IS NULL        OR age <= p_max_age)
      AND (p_nation IS NULL         OR nation = p_nation)
      AND (p_min_minutes IS NULL    OR minutes >= p_min_minutes)
    ORDER BY minutes DESC, player;
END$$

-- Top N de marcadores de uma competição
CREATE PROCEDURE sp_top_scorers_by_competition(
    IN p_competition_id INT,
    IN p_limit          INT
)
BEGIN
    SELECT player, team, nation, main_position, goals, minutes, goals_p90
    FROM vw_player_overview
    WHERE id_competition = p_competition_id
      AND goals > 0
    ORDER BY goals DESC, goals_p90 DESC
    LIMIT p_limit;
END$$

-- Comparação de dois jogadores lado a lado (época completa)
CREATE PROCEDURE sp_compare_players(
    IN p_player_a INT,
    IN p_player_b INT
)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM player WHERE id_player = p_player_a)
       OR NOT EXISTS (SELECT 1 FROM player WHERE id_player = p_player_b) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Jogador inexistente.';
    END IF;

    SELECT *
    FROM vw_player_totals
    WHERE id_player IN (p_player_a, p_player_b)
    ORDER BY FIELD(id_player, p_player_a, p_player_b);
END$$

DELIMITER ;
