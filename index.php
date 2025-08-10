<?php
session_start();

$mysqli = new mysqli("localhost", "battleship", "USA_Medusa/12345678!", "battleship");
if ($mysqli->connect_error) {
    die("DB Verbindung fehlgeschlagen: " . $mysqli->connect_error);
}

// Prüfen, ob offene Spiele existieren (wo player2 noch NULL ist)
// Hole auch die Game-ID und den Namen von Player1
$stmt = $mysqli->prepare("SELECT g.id, p1.player_name 
                          FROM games g
                          JOIN players p1 ON g.player1 = p1.player_id
                          WHERE g.player2 IS NULL");
$stmt->execute();
$result = $stmt->get_result();
$open_games = $result->fetch_all(MYSQLI_ASSOC); // Hol alle offenen Spiele
$stmt->close();
$mysqli->close(); // Datenbankverbindung schließen, wenn nicht mehr benötigt

$show_join_option = !empty($open_games); // Zeige Option, wenn es offene Spiele gibt
?>
<?php
$bildPfad = "sound/cover.png"; // Passe den Pfad zu deinem Bild an
$bildAltText = "Schlachtschiff-Cover";
?>


<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Schiffe versenken - Startseite</title>
    <link rel="stylesheet" href="style.css">
    <style>
        /* Zusätzliche Styles für die Liste der offenen Spiele */
        .game-list {
            list-style: none;
            padding: 0;
        }
        .game-list li {
            background-color: #e9e9e9;
            margin-bottom: 8px;
            padding: 10px;
            border-radius: 5px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .game-list li button {
            margin-left: 15px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Willkommen bei Schiffe versenken!</h2>
        <p>Wähle eine Option, um zu beginnen:</p>
<div style="text-align: center;">
    <img src="<?php echo $bildPfad; ?>" alt="<?php echo $bildAltText; ?>" style="display: block; margin: 0 auto;">
</div>
        <div class="option-box">
            <h3>Neues Spiel starten</h3>
            <p>Erstelle ein neues Spiel und warte auf einen Gegner.</p>
            <form action="create_game.php" method="POST">
                <label for="playername_new">Dein Name:</label>
                <input type="text" name="playername" id="playername_new" required>
                <button type="submit">Spiel erstellen</button>
            </form>
        </div>

        <?php if ($show_join_option): ?>
        <div class="option-box">
            <h3>Einem Spiel beitreten</h3>
            <p>Wähle ein Spiel aus, dem du beitreten möchtest:</p>
            <form action="join.php" method="POST">
                <label for="playername_join">Dein Name:</label>
                <input type="text" name="playername" id="playername_join" required>
                
                <ul class="game-list">
                    <?php foreach ($open_games as $game): ?>
                        <li>
                            <span>Spiel von **<?php echo htmlspecialchars($game['player_name']); ?>** (ID: <?php echo htmlspecialchars($game['id']); ?>)</span>
                            <button type="submit" name="game_id" value="<?php echo htmlspecialchars($game['id']); ?>">Beitreten</button>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p style="font-size: 0.9em; color: #666;">*Dein Name wird für das ausgewählte Spiel verwendet.</p>
            </form>
        </div>
        <?php else: ?>
        <div class="option-box no-games">
            <h3>Keine offenen Spiele verfügbar</h3>
            <p>Derzeit wartet kein Spiel auf einen Gegner. Bitte starte ein neues Spiel.</p>
        </div>
        <?php endif; ?>
<?php
// Andere PHP-Code hier

echo "Dies ist der Inhalt vor dem Include.<br>";

include 'leaderboard.php';

echo "Dies ist der Inhalt nach dem Include.<br>";

// Weiterer PHP-Code
?>
    </div>
</body>
</html>
