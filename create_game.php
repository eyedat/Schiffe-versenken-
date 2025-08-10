<?php
session_start();
$mysqli = new mysqli("localhost", "battleship", "USA_Medusa/12345678!", "battleship");
if ($mysqli->connect_error) {
    die("DB Verbindung fehlgeschlagen: " . $mysqli->connect_error);
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['playername'])) {
    $playername = trim($_POST['playername']); // Hier den Spielernamen verwenden!

    $game_id = uniqid("game_");
    $player_id = uniqid("player_");
    $current_turn = $player_id; // Initialer Zug für den Ersteller

    $stmt = $mysqli->prepare("INSERT INTO games (id, player1, current_turn) VALUES (?, ?, ?)");
    if ($stmt === false) { // Überprüfung, ob Prepare erfolgreich war
        die("Fehler beim Vorbereiten des Games-Statements: " . $mysqli->error);
    }
    $stmt->bind_param("sss", $game_id, $player_id, $current_turn);
    $stmt->execute();
    $stmt->close(); // Statement schließen

    $stmt2 = $mysqli->prepare("INSERT INTO players (game_id, player_id, player_name, ready) VALUES (?, ?, ?, 0)");
    if ($stmt2 === false) { // Überprüfung, ob Prepare erfolgreich war
        die("Fehler beim Vorbereiten des Players-Statements: " . $mysqli->error);
    }
    $stmt2->bind_param("sss", $game_id, $player_id, $playername); // 'player_name' hinzugefügt
    $stmt2->execute();
    $stmt2->close(); // Statement schließen

    $_SESSION['game_id'] = $game_id;
    $_SESSION['player_id'] = $player_id;
    $_SESSION['player_name'] = $playername; // Optional, für Anzeige im Spiel

    header("Location: play.php?game_id=$game_id&player_id=$player_id");
    exit;

} else {
    header("Location: index.php");
    exit;
}
?>
