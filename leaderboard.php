<?php
// leaderboard.php
session_start();
$mysqli = new mysqli("localhost", "battleship", "USA_Medusa/12345678!", "battleship");

if ($mysqli->connect_error) {
    die("Verbindung zur Datenbank fehlgeschlagen: " . $mysqli->connect_error);
}

$leaderboard_data = [];

// Abfrage, um die Bestenliste zu erhalten
// Wir wählen Spiele aus, die 'finished' sind und einen Gewinner haben,
// berechnen die Dauer in Sekunden und holen die Spielernamen.
$query = "
    SELECT
        g.id AS game_id,
        g.winner_id,
        p.player_name AS winner_name,
        g.start_time,
        g.end_time,
        TIMESTAMPDIFF(SECOND, g.start_time, g.end_time) AS duration_seconds
    FROM
        games g
    JOIN
        players p ON g.winner_id = p.player_id
    WHERE
        g.status = 'finished' AND g.winner_id IS NOT NULL AND g.start_time IS NOT NULL AND g.end_time IS NOT NULL
    ORDER BY
        duration_seconds ASC, g.end_time DESC
    LIMIT 100; -- Limitiere auf die Top 100
";

$result = $mysqli->query($query);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $leaderboard_data[] = $row;
    }
    $result->free();
} else {
    // Fehlerbehandlung, falls die Abfrage fehlschlägt
    error_log("Fehler bei der Bestenlisten-Abfrage: " . $mysqli->error);
    $leaderboard_data = null; // Setze es auf null, um dies im Frontend zu behandeln
}

$mysqli->close();

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Bestenliste - Schiffe versenken</title>
    <link rel="stylesheet" href="style.css">
    <style>
        /* Spezifische Styles für die Bestenliste */
        #leaderboard-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        #leaderboard-table th, #leaderboard-table td {
            border: 1px solid #ddd;
            padding: 10px;
            text-align: left;
        }
        #leaderboard-table th {
            background-color: #007bff;
            color: white;
            font-weight: bold;
        }
        #leaderboard-table tr:nth-child(even) {
            background-color: #f2f2f2;
        }
        #leaderboard-table tr:hover {
            background-color: #ddd;
        }
        .duration-minutes {
            font-weight: bold;
            color: #28a745; /* Grün für Zeiten */
        }
        .no-data {
            text-align: center;
            padding: 20px;
            font-style: italic;
            color: #555;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Bestenliste</h1>

        <?php if ($leaderboard_data === null): ?>
            <p class="no-data">Es gab einen Fehler beim Laden der Bestenliste. Bitte versuchen Sie es später erneut.</p>
        <?php elseif (empty($leaderboard_data)): ?>
            <p class="no-data">Noch keine abgeschlossenen Spiele in der Bestenliste.</p>
        <?php else: ?>
            <table id="leaderboard-table">
                <thead>
                    <tr>
                        <th>Rang</th>
                        <th>Gewinner</th>
                        <th>Dauer</th>
                        <th>Endzeitpunkt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $rank = 1; ?>
                    <?php foreach ($leaderboard_data as $game): ?>
                        <tr>
                            <td><?php echo $rank++; ?>.</td>
                            <td><?php echo htmlspecialchars($game['winner_name']); ?></td>
                            <td class="duration-minutes">
                                <?php
                                $seconds = (int)$game['duration_seconds'];
                                $minutes = floor($seconds / 60);
                                $remaining_seconds = $seconds % 60;
                                echo sprintf("%d Min %02d Sek", $minutes, $remaining_seconds);
                                ?>
                            </td>
                            <td><?php echo htmlspecialchars((new DateTime($game['end_time']))->format('d.m.Y H:i')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <p style="margin-top: 30px;">
            <a href="index.php">Zurück zum Hauptmenü</a>
        </p>
    </div>
</body>
</html>
