<?php
session_start();
header('Content-Type: application/json'); // Stellt sicher, dass JSON gesendet wird

// --- Debugging-Einstellungen starten ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_errors.log');

error_log("--- AJAX Request Start --- [" . date('Y-m-d H:i:s') . "]");
error_log("Raw POST Data: " . file_get_contents('php://input'));
error_log("Processed _POST Array: " . print_r($_POST, true));
// --- Debugging-Einstellungen beenden ---


$mysqli = new mysqli("localhost", "battleship", "USA_Medusa/12345678!", "battleship");
if ($mysqli->connect_error) {
    $error_msg = 'DB Verbindung fehlgeschlagen: ' . $mysqli->connect_error;
    error_log($error_msg);
    echo json_encode(['error' => $error_msg]);
    exit;
}

$action = $_POST['action'] ?? '';
$game_id = $_POST['game_id'] ?? '';
$player = $_POST['player'] ?? '';

error_log("Variablen geparst: action='{$action}', game_id='{$game_id}', player='{$player}'");


if (empty($game_id) || empty($player)) {
    $error_msg = 'Fehlende Spiel- oder Spieler-ID. Game: ' . $game_id . ', Player: ' . $player;
    error_log($error_msg);
    echo json_encode(['error' => $error_msg]);
    exit;
}

// 1. Schiffe platzieren
if ($action === 'placeShips') {
    error_log("Aktion: placeShips");
    $ships_json = $_POST['ships'] ?? '[]';
    $ships_coords = json_decode($ships_json, true);

    if (!is_array($ships_coords) || empty($ships_coords)) {
        $error_msg = 'Keine Schiffskoordinaten erhalten.';
        error_log($error_msg);
        echo json_encode(['error' => $error_msg]);
        exit;
    }

    // Beginne eine Transaktion
    $mysqli->begin_transaction();

    try {
        // Zuerst bestehende Schiffe des Spielers für dieses Spiel löschen (falls neu platziert wird)
        $stmt_delete = $mysqli->prepare("DELETE FROM ships WHERE game_id = ? AND player_id = ?");
        $stmt_delete->bind_param("ss", $game_id, $player);
        $stmt_delete->execute();
        $stmt_delete->close();

        // Neue Schiffe einfügen
        $stmt_insert = $mysqli->prepare("INSERT INTO ships (game_id, player_id, x, y) VALUES (?, ?, ?, ?)");
        foreach ($ships_coords as $coord_str) {
            list($x, $y) = explode(',', $coord_str);
            $x = (int)$x;
            $y = (int)$y;
            $stmt_insert->bind_param("ssii", $game_id, $player, $x, $y);
            $stmt_insert->execute();
        }
        $stmt_insert->close();

        // Spieler als "bereit" markieren
        $stmt_ready = $mysqli->prepare("UPDATE players SET ready = 1 WHERE game_id = ? AND player_id = ?");
        $stmt_ready->bind_param("ss", $game_id, $player);
        $stmt_ready->execute();
        $stmt_ready->close();

        $mysqli->commit();
        error_log("placeShips erfolgreich für game_id: {$game_id}, Spieler: {$player}");
        echo json_encode(['success' => true, 'message' => 'Schiffe platziert und bereit!']);

    } catch (Exception $e) {
        $mysqli->rollback();
        $error_msg = 'Fehler beim Platzieren der Schiffe: ' . $e->getMessage();
        error_log($error_msg);
        echo json_encode(['success' => false, 'error' => $error_msg]);
    }
    exit;
}

// 2. Status abfragen
if ($action === 'status') {
    error_log("Aktion: status");
    $stmt = $mysqli->prepare("SELECT player1, player2, current_turn, winner_id, status, start_time FROM games WHERE id = ?"); // NEU: start_time
    $stmt->bind_param("s", $game_id);
    $stmt->execute();
    $stmt->bind_result($db_player1_id, $db_player2_id, $current_turn, $winner_id, $game_status, $start_time); // NEU: start_time
    $stmt->fetch();
    $stmt->close();

    if (!empty($winner_id)) {
        $stmt_winner_name = $mysqli->prepare("SELECT player_name FROM players WHERE player_id = ?");
        $stmt_winner_name->bind_param("s", $winner_id);
        $stmt_winner_name->execute();
        $stmt_winner_name->bind_result($winner_name);
        $stmt_winner_name->fetch();
        $stmt_winner_name->close();
        echo json_encode(['winnerId' => $winner_id, 'winnerName' => $winner_name, 'message' => 'Spiel beendet!']);
        exit;
    }

    if (empty($db_player1_id) || empty($db_player2_id)) {
        error_log("Status: Warte auf zweiten Spieler.");
        echo json_encode([
            'bothReady' => false,
            'message' => 'Warte auf zweiten Spieler...',
            'currentPlayerName' => $_SESSION['player_name'] ?? 'Du',
            'opponentPlayerName' => 'Gegner'
        ]);
        exit;
    }

    $stmt = $mysqli->prepare("SELECT player_id, player_name, ready FROM players WHERE game_id = ?");
    $stmt->bind_param("s", $game_id);
    $stmt->execute();
    $res = $stmt->get_result();

    $ready = [];
    $playerNames = [];
    while ($row = $res->fetch_assoc()) {
        $ready[$row['player_id']] = (bool)$row['ready'];
        $playerNames[$row['player_id']] = $row['player_name'];
    }
    $stmt->close();

    $player1Ready = (isset($ready[$db_player1_id]) && $ready[$db_player1_id] === true);
    $player2Ready = (isset($ready[$db_player2_id]) && $ready[$db_player2_id] === true);
    $bothReady = $player1Ready && $player2Ready;

    // Wenn beide Spieler bereit sind und das Spiel noch nicht gestartet ist, setze den ersten Zug und die Startzeit.
    if ($bothReady && ($game_status === 'waiting' || empty($current_turn))) {
        $mysqli->begin_transaction();
        try {
            // Setze den ersten Zug
            $stmtUpdateTurn = $mysqli->prepare("UPDATE games SET current_turn = ?, status = 'playing' WHERE id = ?");
            $stmtUpdateTurn->bind_param("ss", $db_player1_id, $game_id);
            $stmtUpdateTurn->execute();
            $stmtUpdateTurn->close();
            $current_turn = $db_player1_id; // Aktualisiere die lokale Variable für die aktuelle Antwort

            // Wenn start_time noch NULL ist, setze sie jetzt
            if (empty($start_time)) {
                $stmt_set_start_time = $mysqli->prepare("UPDATE games SET start_time = NOW() WHERE id = ?");
                $stmt_set_start_time->bind_param("s", $game_id);
                $stmt_set_start_time->execute();
                $stmt_set_start_time->close();
            }
            $mysqli->commit();
            error_log("Status: Beide Spieler bereit, Spiel gestartet. Erster Zug gesetzt auf {$current_turn}");
        } catch (Exception $e) {
            $mysqli->rollback();
            error_log("Fehler beim Starten des Spiels oder Setzen des ersten Zuges: " . $e->getMessage());
        }
    }


    $currentPlayerName = $playerNames[$player] ?? 'Du';
    $opponentId = ($player === $db_player1_id) ? $db_player2_id : $db_player1_id;
    $opponentName = $playerNames[$opponentId] ?? 'Gegner';

    $myShots = [];
    $opponentShots = [];

    $stmt_shots = $mysqli->prepare("SELECT player_id, x, y, hit FROM shots WHERE game_id = ?");
    $stmt_shots->bind_param("s", $game_id);
    $stmt_shots->execute();
    $shots_result = $stmt_shots->get_result();

    while ($shot_row = $shots_result->fetch_assoc()) {
        if ($shot_row['player_id'] === $player) {
            $myShots[] = ['x' => (int)$shot_row['x'], 'y' => (int)$shot_row['y'], 'hit' => (bool)$shot_row['hit']];
        } else {
            $opponentShots[] = ['x' => (int)$shot_row['x'], 'y' => (int)$shot_row['y'], 'hit' => (bool)$shot_row['hit']];
        }
    }
    $stmt_shots->close();

    // Logik: Gegnerische Schiffe und Trefferstatus ermitteln
    $opponentShipsStatus = [];
    
    // Dies sind die "echten" Schiffsnamen, die im Status erscheinen sollen
    // Die Reihenfolge in den Unter-Arrays bestimmt die Zuweisung (z.B. Fregatte vor Uboot)
    $ship_names_by_size_template = [
        5 => ['Schlachtschiff'],
        4 => ['Kreuzer'],
        3 => ['Fregatte', 'Uboot'], // Zwei 3er-Schiffe
        2 => ['Minensucher', 'Aufklärer'], // Zwei 2er-Schiffe
    ];
    
    // Hole alle Schiffskoordinaten des Gegners
    $stmt_opponent_ships = $mysqli->prepare("SELECT x, y FROM ships WHERE game_id = ? AND player_id = ?");
    $stmt_opponent_ships->bind_param("ss", $game_id, $opponentId);
    $stmt_opponent_ships->execute();
    $opponent_ship_coords_raw = $stmt_opponent_ships->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_opponent_ships->close();

    // Konvertiere Koordinaten in einen leicht zugänglichen Satz und eine Liste für die Verarbeitung
    $opponent_ship_coords_set = [];
    $opponent_ship_coords_list = [];
    foreach ($opponent_ship_coords_raw as $coord) {
        $key = $coord['x'] . ',' . $coord['y'];
        $opponent_ship_coords_set[$key] = true;
        $opponent_ship_coords_list[] = ['x' => (int)$coord['x'], 'y' => (int)$coord['y']];
    }

    // Hole alle Treffer, die ICH auf den Gegner erzielt habe
    $my_hits_on_opponent = [];
    foreach ($myShots as $shot) {
        if ($shot['hit']) {
            $my_hits_on_opponent[$shot['x'] . ',' . $shot['y']] = true;
        }
    }

    $processed_coords = []; // Speichert Koordinaten, die bereits einem Schiff zugeordnet wurden
    $found_ships_for_naming = []; // Temporäre Liste der gefundenen Schiffe (Größe, Treffer)

    // Funktion zum Finden eines zusammenhängenden Schiffes einer bestimmten Größe
    // Diese Funktion bleibt unverändert und stabil
    function findAndProcessShip($start_coord, $size, &$processed_coords, $opponent_ship_coords_set) {
        $queue = [$start_coord];
        $found_segments = [$start_coord];
        $visited = [$start_coord['x'] . ',' . $start_coord['y'] => true];

        $head = 0;
        while ($head < count($queue) && count($found_segments) < $size) {
            $current = $queue[$head++];

            // Überprüfe angrenzende Zellen (horizontal und vertikal)
            $directions = [[0, 1], [0, -1], [1, 0], [-1, 0]];
            foreach ($directions as [$dx, $dy]) {
                $nx = $current['x'] + $dx;
                $ny = $current['y'] + $dy;
                $n_key = $nx . ',' . $ny;

                if (isset($opponent_ship_coords_set[$n_key]) && !isset($visited[$n_key])) {
                    $new_segment = ['x' => $nx, 'y' => $ny];
                    $found_segments[] = $new_segment;
                    $visited[$n_key] = true;
                    $queue[] = $new_segment;
                    if (count($found_segments) == $size) break 2; // Gefunden und richtige Größe
                }
            }
        }

        if (count($found_segments) === $size) {
            foreach ($found_segments as $seg) {
                $processed_coords[$seg['x'] . ',' . $seg['y']] = true;
            }
            return $found_segments;
        }
        return false;
    }

    // --- NEUE, ROBUSTERE LOGIK FÜR DIE SCHIFFSERKENNUNG UND NAMENSZUWEISUNG ---
    // 1. Zuerst alle Schiffe finden und ihre Treffer zählen
    foreach ($opponent_ship_coords_list as $coord) {
        $coord_key = $coord['x'] . ',' . $coord['y'];

        if (!isset($processed_coords[$coord_key])) {
            // Priorisiere größere Schiffe zuerst, um Fehlinterpretationen kleinerer Segmente zu vermeiden
            // (Dies ist der wichtigste Teil der Robustheit)
            $possible_sizes_to_check = array_keys($ship_names_by_size_template);
            rsort($possible_sizes_to_check); // Sortiere von groß nach klein (5, 4, 3, 2)

            foreach ($possible_sizes_to_check as $size_to_check) {
                $temp_processed_coords = $processed_coords; // Temporär, um findAndProcessShip nicht direkt zu beeinflussen
                $segments = findAndProcessShip($coord, $size_to_check, $temp_processed_coords, $opponent_ship_coords_set);

                if ($segments) {
                    $processed_coords = $temp_processed_coords; // Änderungen übernehmen, wenn Schiff gefunden

                    $hitsOnThisShip = 0;
                    foreach ($segments as $segment) {
                        $seg_key = $segment['x'] . ',' . $segment['y'];
                        if (isset($my_hits_on_opponent[$seg_key])) {
                            $hitsOnThisShip++;
                        }
                    }
                    
                    $found_ships_for_naming[] = [
                        'size' => $size_to_check,
                        'hits' => $hitsOnThisShip
                    ];
                    break; // Nächstes Koordinatensegment in opponent_ship_coords_list prüfen
                }
            }
        }
    }

    // 2. Jetzt die spezifischen Namen basierend auf den gefundenen Größen und der Vorlage zuweisen
    $ship_name_counters = []; // Zählt, wie viele Schiffe jedes Typs (Größe) bereits benannt wurden

    // Sortiere die gefundenen Schiffe nach Größe (absteigend), damit die Namenszuweisung konsistent ist
    usort($found_ships_for_naming, function($a, $b) {
        return $b['size'] - $a['size'];
    });

    foreach ($found_ships_for_naming as $ship_info) {
        $size = $ship_info['size'];
        $hits = $ship_info['hits'];
        $ship_name = "Unbekanntes Schiff";

        // Initialisiere den Zähler für diese Größe, falls noch nicht geschehen
        if (!isset($ship_name_counters[$size])) {
            $ship_name_counters[$size] = 0;
        }

        // Weisen den Namen aus der Vorlage zu, basierend auf der Größe und dem aktuellen Zähler
        if (isset($ship_names_by_size_template[$size]) && isset($ship_names_by_size_template[$size][$ship_name_counters[$size]])) {
            $ship_name = $ship_names_by_size_template[$size][$ship_name_counters[$size]];
            $ship_name_counters[$size]++; // Zähler für die nächste Zuweisung erhöhen
        }

        $status_text = "nicht getroffen";
        if ($hits > 0) {
            $status_text = " {$hits} Treffer";
            if ($hits === $size) {
                $status_text = " {$hits} Treffer versenkt!!!";
            }
        }
        $opponentShipsStatus[] = ['name' => $ship_name, 'status' => $status_text];
    }
    
    // 3. Endgültige Liste alphabetisch nach Name sortieren für die Anzeige
    usort($opponentShipsStatus, function($a, $b) {
        return strcmp($a['name'], $b['name']);
    });
    // --- ENDE DER NEUEN, ROBUSTEREN LOGIK ---

    error_log("Gegnerische Schiffsstatus: " . print_r($opponentShipsStatus, true));

    echo json_encode([
        'bothReady' => $bothReady,
        'currentTurn' => $current_turn,
        'message' => $bothReady ? 'Beide Spieler bereit! Spiel beginnt.' : 'Warte auf beide Spieler...',
        'currentPlayerName' => $currentPlayerName,
        'opponentPlayerName' => $opponentName,
        'player1Id' => $db_player1_id,
        'player2Id' => $db_player2_id,
        'player1Name' => $playerNames[$db_player1_id] ?? 'Spieler 1',
        'player2Name' => $playerNames[$db_player2_id] ?? 'Spieler 2',
        'player1Ready' => $player1Ready,
        'player2Ready' => $player2Ready,
        'myShots' => $myShots,
        'opponentShots' => $opponentShots,
        'opponentShipsStatus' => $opponentShipsStatus
    ]);
    exit;
}

// NEUE AKTION: shoot
if ($action === 'shoot') {
    error_log("Aktion: shoot");
    $target_x = (int)($_POST['target_x'] ?? -1);
    $target_y = (int)($_POST['target_y'] ?? -1);

    if ($target_x < 0 || $target_y < 0) {
        $error_msg = 'Ungültige Zielkoordinaten. X: ' . $target_x . ', Y: ' . $target_y;
        error_log($error_msg);
        echo json_encode(['success' => false, 'error' => $error_msg]);
        exit;
    }

    $stmt_turn = $mysqli->prepare("SELECT current_turn, player1, player2, winner_id, start_time FROM games WHERE id = ?"); // NEU: start_time
    $stmt_turn->bind_param("s", $game_id);
    $stmt_turn->execute();
    $stmt_turn->bind_result($current_turn, $player1_id, $player2_id, $winner_id, $start_time); // NEU: start_time
    $stmt_turn->fetch();
    $stmt_turn->close();

    if (!empty($winner_id)) {
        echo json_encode(['success' => false, 'error' => 'Das Spiel ist bereits beendet.']);
        exit;
    }

    if ($current_turn !== $player) {
        $error_msg = 'Nicht dein Zug! Aktueller Zug: ' . $current_turn . ', Dein Spieler: ' . $player;
        error_log($error_msg);
        echo json_encode(['success' => false, 'error' => $error_msg]);
        exit;
    }

    $opponent_id = ($player === $player1_id) ? $player2_id : $player1_id;

    $stmt_shot_check = $mysqli->prepare("SELECT id FROM shots WHERE game_id = ? AND player_id = ? AND x = ? AND y = ?");
    $stmt_shot_check->bind_param("ssii", $game_id, $player, $target_x, $target_y);
    $stmt_shot_check->execute();
    $stmt_shot_check->store_result();
    if ($stmt_shot_check->num_rows > 0) {
        $error_msg = 'Dieses Feld wurde bereits beschossen. X: ' . $target_x . ', Y: ' . $target_y;
        error_log($error_msg);
        echo json_encode(['success' => false, 'error' => $error_msg]);
        exit;
    }
    $stmt_shot_check->close();

    $mysqli->begin_transaction();

    try {
        $hit = false;
        $stmt_check_hit = $mysqli->prepare("SELECT id FROM ships WHERE game_id = ? AND player_id = ? AND x = ? AND y = ?");
        $stmt_check_hit->bind_param("ssii", $game_id, $opponent_id, $target_x, $target_y);
        $stmt_check_hit->execute();
        $stmt_check_hit->store_result();
        $hit = ($stmt_check_hit->num_rows > 0);
        $stmt_check_hit->close();

        $stmt_insert_shot = $mysqli->prepare("INSERT INTO shots (game_id, player_id, x, y, hit) VALUES (?, ?, ?, ?, ?)");
        $is_hit_int = $hit ? 1 : 0;
        $stmt_insert_shot->bind_param("ssiii", $game_id, $player, $target_x, $target_y, $is_hit_int);
        $stmt_insert_shot->execute();
        $stmt_insert_shot->close();

        $winner_id_to_set = null;
        if ($hit) {
            $stmt_hit_count = $mysqli->prepare("SELECT COUNT(*) FROM shots WHERE game_id = ? AND player_id = ? AND hit = 1");
            $stmt_hit_count->bind_param("ss", $game_id, $player);
            $stmt_hit_count->execute();
            $stmt_hit_count->bind_result($hits_achieved);
            $stmt_hit_count->fetch();
            $stmt_hit_count->close();

            // Gewinnbedingung: 2x2 + 2x3 + 1x4 + 1x5 = 4 + 6 + 4 + 5 = 19 Treffer insgesamt
            if ($hits_achieved >= 19) { // Aktualisiert auf 19 Treffer
                $winner_id_to_set = $player;
                $stmt_set_winner = $mysqli->prepare("UPDATE games SET winner_id = ?, status = 'finished', end_time = NOW() WHERE id = ?"); // NEU: end_time setzen
                $stmt_set_winner->bind_param("ss", $winner_id_to_set, $game_id);
                $stmt_set_winner->execute();
                $stmt_set_winner->close();
                error_log("Spieler {$player} hat 19 Treffer erreicht und gewonnen!");
            }
        }

        if (!$hit && is_null($winner_id_to_set)) {
            $next_turn_player_id = ($player === $player1_id) ? $player2_id : $player1_id;
            $stmt_update_turn = $mysqli->prepare("UPDATE games SET current_turn = ? WHERE id = ?");
            $stmt_update_turn->bind_param("ss", $next_turn_player_id, $game_id);
            $stmt_update_turn->execute();
            $stmt_update_turn->close();
            error_log("Schuss FEHLGESCHLAGEN bei ({$target_x},{$target_y}). Zug von {$player} zu {$next_turn_player_id} gewechselt.");
        } else if ($hit && is_null($winner_id_to_set)) {
            error_log("Schuss TREFFER bei ({$target_x},{$target_y}). Zug bleibt bei {$player}.");
        } else if (!is_null($winner_id_to_set)) {
            error_log("Spiel beendet. Gewinner: {$winner_id_to_set}");
        }

        $mysqli->commit();
        echo json_encode(['success' => true, 'hit' => $hit, 'winnerId' => $winner_id_to_set]);

    } catch (Exception $e) {
        $mysqli->rollback();
        $error_msg = 'Fehler beim Ausführen des Schusses: ' . $e->getMessage();
        error_log($error_msg);
        echo json_encode(['success' => false, 'error' => $error_msg]);
    }
    exit;
}

$error_msg = 'Unbekannte Aktion oder fehlende Daten am Ende des Skripts. Action: ' . $action . ', GameID: ' . $game_id . ', Player: ' . $player;
error_log($error_msg);
echo json_encode(['error' => $error_msg]);
$mysqli->close();
error_log("--- AJAX Request Ende --- [" . date('Y-m-d H:i:s') . "]");
?>
