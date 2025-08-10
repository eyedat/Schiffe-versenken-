-- Datenbank erstellen (falls noch nicht vorhanden)
-- Diesen Teil auskommentiert lassen, wenn die Datenbank bereits existiert
-- CREATE DATABASE IF NOT EXISTS battleship;
-- USE battleship;

-- Wichtig: Foreign Key Checks temporär deaktivieren, um Zirkelabhängigkeiten und Löschreihenfolge zu erleichtern
SET FOREIGN_KEY_CHECKS = 0;

-- Tabellen in der richtigen Reihenfolge löschen (um Foreign Key Constraints zu vermeiden)
DROP TABLE IF EXISTS shots;
DROP TABLE IF EXISTS ships;
DROP TABLE IF EXISTS players;
DROP TABLE IF EXISTS games;

-- Tabelle für Spiele (Initial ohne FOREIGN KEYs zu players, die später hinzugefügt werden)
CREATE TABLE IF NOT EXISTS games (
    id VARCHAR(50) PRIMARY KEY, -- Eindeutige ID für jedes Spiel (z.B. generiert mit uniqid)
    player1 VARCHAR(50) DEFAULT NULL, -- ID des ersten Spielers
    player2 VARCHAR(50) DEFAULT NULL, -- ID des zweiten Spielers (NULL, bis jemand beitritt)
    current_turn VARCHAR(50) DEFAULT NULL, -- ID des Spielers, der am Zug ist
    status ENUM('waiting', 'playing', 'finished') DEFAULT 'waiting', -- Spielstatus
    winner_id VARCHAR(50) DEFAULT NULL, -- Speichert die ID des Gewinners
    start_time DATETIME DEFAULT NULL, -- NEU: Startzeit des Spiels
    end_time DATETIME DEFAULT NULL, -- NEU: Endzeit des Spiels
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Tabelle für Spieler
CREATE TABLE IF NOT EXISTS players (
    player_id VARCHAR(50) PRIMARY KEY, -- Eindeutige ID für jeden Spieler (z.B. generiert mit uniqid)
    game_id VARCHAR(50) NOT NULL, -- Verweis auf das Spiel, zu dem der Spieler gehört
    player_name VARCHAR(255) NOT NULL, -- Name des Spielers
    ready BOOLEAN DEFAULT FALSE, -- Zeigt an, ob der Spieler seine Schiffe platziert hat
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE
);

-- Tabelle für Schiffe (Koordinaten der platzierten Schiffe)
CREATE TABLE IF NOT EXISTS ships (
    id INT AUTO_INCREMENT PRIMARY KEY,
    game_id VARCHAR(50) NOT NULL,
    player_id VARCHAR(50) NOT NULL,
    x INT NOT NULL,
    y INT NOT NULL,
    UNIQUE (game_id, player_id, x, y), -- Ein Feld kann nur einmal ein Schiff beherbergen
    FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE,
    FOREIGN KEY (player_id) REFERENCES players(player_id) ON DELETE CASCADE
);

-- Tabelle für Schüsse (Protokoll der abgegebenen Schüsse)
CREATE TABLE IF NOT EXISTS shots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    game_id VARCHAR(50) NOT NULL,
    player_id VARCHAR(50) NOT NULL, -- Der Spieler, der den Schuss abgegeben hat
    x INT NOT NULL,
    y INT NOT NULL,
    hit BOOLEAN NOT NULL DEFAULT FALSE, -- TRUE, wenn ein Schiff getroffen wurde, FALSE sonst
    shot_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (game_id, player_id, x, y), -- Ein Spieler kann ein Feld nur einmal beschießen
    FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE,
    FOREIGN KEY (player_id) REFERENCES players(player_id) ON DELETE CASCADE
);

-- Foreign Key Checks wieder aktivieren
SET FOREIGN_KEY_CHECKS = 1;
