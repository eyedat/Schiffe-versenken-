<?php
session_start();
$game_id = $_GET['game_id'] ?? '';
$player_id = $_GET['player_id'] ?? '';
$player_name = $_SESSION['player_name'] ?? 'Unbekannter Spieler'; // Hol den Namen aus der Session

if (!$game_id || !$player_id) {
    die("Spiel oder Spieler nicht gefunden");
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Schiffe versenken</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="play_style.css">
</head>
<body>
    <div class="container">
        <h2>Spiel ID: <?php echo htmlspecialchars($game_id); ?></h2>
        <h3>Spieler: <?php echo htmlspecialchars($player_name); ?> (ID: <?php echo htmlspecialchars($player_id); ?>)</h3>

        <div id="status">Lade Status...</div>
        <div id="status-detail"></div>

        <div id="placement-section">
            <h3>Schiffe platzieren</h3>
            <p>Platziere:<br>
            - 2x (2 Felder) Minensucher & Aufklärer <br>
            - 2x (3 Felder) Fregatte & Uboot <br>
            - 1x (4 Felder) Kreuzer <br>
            - 1x (5 Felder) Schlachtschiff<br>
            (Horizontal oder vertikal, kein Kontakt)</p>

<script>
var audio = new Audio('/x/sound/trap-beat-loop-by-marie-louise-janneman-21310.mp3');
audio.loop = false;   // Endlosschleife false oder true
audio.play();
</script>

            <div id="board" class="board-grid"></div>
            <div>
                <label>Ausrichtung:
                    <select id="orientation">
                        <option value="horizontal">Horizontal</option>
                        <option value="vertical">Vertikal</option>
                    </select>
                </label>
            </div>
            <button id="btnReady" disabled>Fertig mit Platzieren</button>
        </div>

        <div id="game-boards-wrapper" style="display: none;">
            <h3 id="turn-info"></h3>
            <div id="game-boards-container">
            </div>
            <div id="opponent-fleet-status">
                <h4>Flottenstatus des Gegners:</h4>
                <ul id="fleet-list">
                    </ul>
            </div>
            <div id="game-over-message" class="game-over-message"></div>
        </div>
    </div>

    <script src="play.js"></script>
    <script>
        // Initialisiere das Spiel, sobald das DOM vollständig geladen ist.
        // Die PHP-Variablen werden hier an das JavaScript übergeben.
        document.addEventListener('DOMContentLoaded', () => {
            initGame("<?php echo $game_id; ?>", "<?php echo $player_id; ?>");
        });
    </script>
</body>
</html>
