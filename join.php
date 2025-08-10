<?php
session_start();

$mysqli = new mysqli("localhost", "battleship", "USA_Medusa/12345678!", "battleship");
if ($mysqli->connect_error) {
    die("DB Verbindung fehlgeschlagen: " . $mysqli->connect_error);
}

$player_name = trim($_POST['playername'] ?? '');
$game_id_to_join = $_POST['game_id'] ?? ''; // Die vom Button gesendete Game-ID

if (empty($player_name)) {
    die("Bitte gib einen Spielernamen ein.");
}

if (empty($game_id_to_join)) {
    die("Fehler: Keine Spiel-ID zum Beitreten angegeben.");
}

// Transaktion starten
$mysqli->begin_transaction();

try {
    // 1. Spieler in die 'players' Tabelle einfügen
    $player_id = uniqid('p');
    $stmt_insert_player = $mysqli->prepare("INSERT INTO players (player_id, player_name, game_id) VALUES (?, ?, ?)");
    $stmt_insert_player->bind_param("sss", $player_id, $player_name, $game_id_to_join);
    $stmt_insert_player->execute();
    $stmt_insert_player->close();

    // Speichere Spielername und ID in der Session für play.php
    $_SESSION['player_name'] = $player_name;
    $_SESSION['player_id'] = $player_id;

    // 2. Das spezifische Spiel in 'games' aktualisieren und player2 setzen
    $stmt_update_game = $mysqli->prepare("UPDATE games SET player2 = ? WHERE id = ? AND player2 IS NULL");
    $stmt_update_game->bind_param("ss", $player_id, $game_id_to_join);
    $stmt_update_game->execute();

    if ($stmt_update_game->affected_rows === 0) {
        // Dies passiert, wenn das Spiel nicht gefunden wurde oder bereits einen zweiten Spieler hat
        $mysqli->rollback();
        die("Dem ausgewählten Spiel konnte nicht beigetreten werden. Es ist möglicherweise bereits voll oder existiert nicht mehr.");
    }
    $stmt_update_game->close();

    $mysqli->commit(); // Transaktion erfolgreich, Änderungen speichern

    // Weiterleitung zur Spielansicht mit der Game-ID und Spieler-ID
    header("Location: play.php?game_id=" . urlencode($game_id_to_join) . "&player_id=" . urlencode($player_id));
    exit;

} catch (Exception $e) {
    $mysqli->rollback(); // Bei Fehlern Transaktion rückgängig machen
    die("Fehler beim Beitreten des Spiels: " . $e->getMessage());
}

$mysqli->close();
?>
