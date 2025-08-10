// ---------------------------------------------------------
// Sounds (Treffer = Schiff, Wasser = daneben)
// ---------------------------------------------------------
const shipHitSound   = new Audio('/x/sound/ship_hit.mp3');
const waterHitSound  = new Audio('/x/sound/water_hit.mp3');

// Konfigurationen
const BOARD_SIZE = 10;
const shipsToPlace = [
    { size: 2, count: 2, placed: 0 }, // Minensucher & Aufklärer
    { size: 3, count: 2, placed: 0 }, // Fregatte & Uboot
    { size: 4, count: 1, placed: 0 }, // Kreuzer
    { size: 5, count: 1, placed: 0 }  // Schlachtschiff
];

// DOM-Element Referenzen (werden in initGame gesetzt)

let board, btnReady, statusDiv, statusDetailDiv, orientationSelector;
let placementSection, gameBoardsWrapper, fleetList, gameOverMessageDiv;

// Spielstatus-Variablen
let gameId, playerId;
let placedShips = [];
let playerIsReady = false;
let gameEnded = false; // Neuer Status, um das Spielende zu verfolgen

// Für Sound-Trigger: Merke dir, wie viele Schüsse bisher bekannt waren
let prevMyShotsLen = 0;         // Meine Schüsse auf den Gegner
let prevOpponentShotsLen = 0;   // Schüsse des Gegners auf mich
let shotsLengthInitialized = false; // Wird gesetzt, wenn beide bereit sind (um initiales „Aufholen“ zu vermeiden)

// --- Initialisierung des Spiels ---
/**
 * Initialisiert das Spiel mit den übergebenen Spiel- und Spieler-IDs.
 * Wird einmalig beim Laden der Seite von play.php aufgerufen.
 * @param {string} id - Die Game ID.
 * @param {string} pId - Die Player ID.
 */
function initGame(id, pId) {
    gameId = id;
    playerId = pId;

    // DOM-Elemente initialisieren
    board = document.getElementById("board");
    btnReady = document.getElementById("btnReady");
    statusDiv = document.getElementById("status");
    statusDetailDiv = document.getElementById("status-detail");
    orientationSelector = document.getElementById("orientation");
    placementSection = document.getElementById('placement-section');
    gameBoardsWrapper = document.getElementById('game-boards-wrapper');
    fleetList = document.getElementById('fleet-list');
    gameOverMessageDiv = document.getElementById('game-over-message');

    // Event Listener
    btnReady.onclick = handleReadyButtonClick;

    // Anfangszustand setzen
    createBoard();
    statusDiv.innerText = "Platziere deine Schiffe...";
    statusDetailDiv.innerText = "Warte auf Schiffsplatzierung...";

    // Starte das Polling, um den aktuellen Spielstatus abzurufen
    // Dies ist wichtig, falls der Spieler die Seite neu lädt oder das Spiel bereits läuft
    pollGameStatus();
}

// --- Funktionen für die Schiffsplatzierung ---
/**
 * Erstellt das anfängliche Platzierungsbrett.
 */
function createBoard() {
    board.innerHTML = ''; // Vorherigen Inhalt leeren
    for (let y = 0; y < BOARD_SIZE; y++) {
        const row = document.createElement("div");
        row.className = "row";
        for (let x = 0; x < BOARD_SIZE; x++) {
            const cell = document.createElement("div");
            cell.className = "cell";
            cell.dataset.x = x;
            cell.dataset.y = y;
            cell.onclick = () => tryPlaceShip(x, y);
            row.appendChild(cell);
        }
        board.appendChild(row);
    }
}

/**
 * Versucht, ein Schiff an den gegebenen Koordinaten zu platzieren.
 * @param {number} x - X-Koordinate (Spalte).
 * @param {number} y - Y-Koordinate (Reihe).
 */
function tryPlaceShip(x, y) {
    const nextShip = nextShipToPlace();
    if (!nextShip) return; // Alle Schiffe platziert

    const direction = orientationSelector.value;
    const size = nextShip.size;
    const newShipCoords = getShipCoords(x, y, size, direction);

    if (!newShipCoords || !isValidPlacement(newShipCoords)) {
        alert("Ungültige Platzierung! Überlappung, außerhalb des Brettes oder zu nah an anderem Schiff.");
        return;
    }

    placedShips.push(newShipCoords);
    nextShip.placed++;

    renderBoard(); // Brett aktualisieren, um die neuen Schiffe anzuzeigen

    if (!canPlaceMoreShips()) {
        btnReady.disabled = false; // "Fertig"-Button aktivieren
        statusDiv.innerText = "Alle Schiffe platziert. Bereit zum Starten!";
    } else {
        const remaining = nextShip.count - nextShip.placed;
        statusDiv.innerText = `Platziere: ${nextShip.size}er Einheit (${remaining} übrig)`;
    }
}

/**
 * Findet das nächste Schiff, das platziert werden muss.
 * @returns {object|null} Das nächste zu platzierende Schiff oder null, wenn alle platziert sind.
 */
function nextShipToPlace() {
    for (const ship of shipsToPlace) {
        if (ship.placed < ship.count) {
            return ship;
        }
    }
    return null;
}

/**
 * Überprüft, ob noch Schiffe platziert werden müssen.
 * @returns {boolean} True, wenn noch Schiffe zu platzieren sind, sonst false.
 */
function canPlaceMoreShips() {
    return nextShipToPlace() !== null;
}

/**
 * Berechnet die Koordinaten eines Schiffes basierend auf Startpunkt, Größe und Ausrichtung.
 * @param {number} x - Start-X-Koordinate.
 * @param {number} y - Start-Y-Koordinate.
 * @param {number} size - Größe des Schiffes.
 * @param {string} direction - 'horizontal' oder 'vertical'.
 * @returns {Array<object>|null} Array von Koordinaten-Objekten oder null, wenn außerhalb des Brettes.
 */
function getShipCoords(x, y, size, direction) {
    const coords = [];
    for (let i = 0; i < size; i++) {
        const nx = direction === 'horizontal' ? x + i : x;
        const ny = direction === 'vertical' ? y + i : y;
        // Prüfen, ob Schiff außerhalb des Bretts platziert würde
        if (nx >= BOARD_SIZE || ny >= BOARD_SIZE) return null;
        coords.push({ x: nx, y: ny });
    }
    return coords;
}

/**
 * Überprüft, ob eine Schiffsplatzierung gültig ist (keine Überlappung, kein Kontakt zu anderen Schiffen).
 * @param {Array<object>} newShip - Array der Koordinaten des neuen Schiffes.
 * @returns {boolean} True, wenn Platzierung gültig ist, sonst false.
 */
function isValidPlacement(newShip) {
    const allPlacedCoords = placedShips.flat(); // Alle bereits platzierten Schiffsteile

    for (const {x, y} of newShip) {
        // Prüfen auf direkte Überlappung
        if (allPlacedCoords.some(p => p.x === x && p.y === y)) {
            return false;
        }

        // Prüfen auf Kontakt zu anderen Schiffen (auch diagonal)
        for (let dy = -1; dy <= 1; dy++) {
            for (let dx = -1; dx <= 1; dx++) {
                if (dx === 0 && dy === 0) continue; // Eigene Zelle überspringen

                const nx = x + dx;
                const ny = y + dy;

                // Prüfen, ob eine benachbarte Zelle bereits ein Teil eines anderen Schiffes ist
                if (allPlacedCoords.some(p => p.x === nx && p.y === ny)) {
                    // Stellen Sie sicher, dass die benachbarte Zelle NICHT Teil des aktuell zu platzierenden Schiffes ist
                    if (!newShip.some(p => p.x === nx && p.y === ny)) {
                        return false; // Kontakt zu einem anderen Schiff gefunden
                    }
                }
            }
        }
    }
    return true; // Platzierung ist gültig
}

/**
 * Rendert das Platzierungsbrett neu, zeigt platzierte Schiffe an.
 */
function renderBoard() {
    // Entfernt "ship"-Klasse von allen Zellen
    document.querySelectorAll("#board .cell").forEach(cell => cell.classList.remove("ship"));
    // Fügt "ship"-Klasse zu den Zellen hinzu, die zu einem platzierten Schiff gehören
    placedShips.flat().forEach(({x, y}) => {
        const cell = document.querySelector(`#board .cell[data-x='${x}'][data-y='${y}']`);
        if (cell) cell.classList.add("ship");
    });
}

/**
 * Behandelt den Klick auf den "Fertig mit Platzieren"-Button.
 * Sendet die Schiffskoordinaten an den Server.
 */
function handleReadyButtonClick() {
    if (canPlaceMoreShips()) {
        alert("Bitte platziere zuerst alle Schiffe!");
        return;
    }

    const flatShips = placedShips.flat().map(({x, y}) => `${x},${y}`);
    fetch("ajax.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: `action=placeShips&game_id=${gameId}&player=${playerId}&ships=${encodeURIComponent(JSON.stringify(flatShips))}`
    }).then(res => res.json())
    .then(data => {
        if (data.success) {
            playerIsReady = true;
            btnReady.disabled = true;
            statusDiv.innerText = "Deine Schiffe sind platziert. Warte auf anderen Spieler...";
            statusDetailDiv.innerText = "";
            pollGameStatus(); // Startet das Polling, um auf den Gegner zu warten
        } else {
            alert("Fehler beim Platzieren: " + data.error);
            console.error("Fehler beim Platzieren der Schiffe:", data.error);
        }
    })
    .catch(error => {
        console.error("Netzwerkfehler bei der Anfrage zum Platzieren der Schiffe:", error);
        alert("Netzwerkfehler beim Platzieren der Schiffe. Siehe Konsole für Details.");
    });
}

// --- Funktionen für den Spielstatus und Board-Anzeige ---
/**
 * Fragt regelmäßig den Spielstatus vom Server ab und aktualisiert die UI.
 * @param {boolean} forceImmediateUpdate - Wenn true, wird das Board sofort aktualisiert,
 * ohne auf das nächste Polling-Intervall zu warten.
 * Nützlich nach einem Schuss.
 */
function pollGameStatus(forceImmediateUpdate = false) {
    // Wenn das Spiel beendet ist, nicht weiter pollen
    if (gameEnded && !forceImmediateUpdate) { // Nur stoppen, wenn nicht erzwungen
        return;
    }

    fetch("ajax.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: `action=status&game_id=${gameId}&player=${playerId}`
    })
    .then(res => {
        const contentType = res.headers.get("content-type");
        if (contentType && contentType.indexOf("application/json") !== -1) {
            return res.json();
        } else {
            return res.text().then(text => { throw new Error("Keine gültige JSON-Antwort von ajax.php (Status): " + text); });
        }
    })
    .then(data => {
        // Sofortige Verarbeitung des Gewinnerstatus
        if (data.winnerId) {
            gameEnded = true; // Spiel als beendet markieren
            // Boards rendern ein letztes Mal, um den finalen Zustand zu zeigen
            renderMyBoard(data.opponentShots || []); // Sicherstellen, dass Array übergeben wird
            renderOpponentBoard(data.myShots || []); // Sicherstellen, dass Array übergeben wird
            renderOpponentFleetStatus(data.opponentShipsStatus || []); // Sicherstellen, dass Array übergeben wird
            displayGameOver(data.winnerId, data.winnerName);
            return; // Kein weiteres Polling, da das Spiel vorbei ist
        } else {
            gameOverMessageDiv.style.display = 'none'; // Nachricht verstecken, falls sie sichtbar war
            gameOverMessageDiv.classList.remove('winner', 'loser'); // Klassen entfernen
        }

        statusDiv.innerText = data.message;

        if (!data.bothReady) {
            // Anzeige des Platzierungsstatus, wenn noch nicht beide Spieler bereit sind
            let player1Status = (data.player1Ready) ? "Bereit" : "Platziert Schiffe...";
            let player2Status = (data.player2Ready) ? "Bereit" : "Platziert Schiffe...";

            let myStatusText = "";
            let opponentStatusText = "";

            if (data.player1Id === playerId) {
                myStatusText = `${data.player1Name}: ${player1Status}`;
                opponentStatusText = `${data.player2Name}: ${player2Status}`;
            } else {
                myStatusText = `${data.player2Name}: ${player2Status}`;
                opponentStatusText = `${data.player1Name}: ${player1Status}`;
            }
            statusDetailDiv.innerText = `${myStatusText}\n${opponentStatusText}`;
            setTimeout(pollGameStatus, 1000); // Weiter pollen, bis beide bereit sind
        } else {
            // Wenn beide Spieler bereit sind, das Spielbrett anzeigen
            statusDetailDiv.innerText = "";
            placementSection.style.display = 'none';
            gameBoardsWrapper.style.display = 'block';

            const gameBoardsContainer = document.getElementById('game-boards-container');
            const turnInfoDiv = document.getElementById('turn-info');

            // Bretter dynamisch einfügen
            gameBoardsContainer.innerHTML = `
                <div id="my-board-view" class="game-board">
                    <h4>Dein Brett (${data.currentPlayerName})</h4>
                    <div id="myBoardDisplay" class="board-grid"></div>
                </div>
                <div id="opponent-board-view" class="game-board">
                    <h4>Gegnerisches Brett (${data.opponentPlayerName})</h4>
                    <div id="opponentBoardDisplay" class="board-grid"></div>
                </div>
            `;

            // Bretter rendern und Flottenstatus aktualisieren
            renderMyBoard(data.opponentShots || []);
            renderOpponentBoard(data.myShots || []);
            renderOpponentFleetStatus(data.opponentShipsStatus || []);

            // **Erst hier initialisieren wir die Längen, damit beim ersten Anzeigen keine alten Sounds abgespielt werden**
            if (!shotsLengthInitialized) {
                prevMyShotsLen = Array.isArray(data.myShots) ? data.myShots.length : 0;
                prevOpponentShotsLen = Array.isArray(data.opponentShots) ? data.opponentShots.length : 0;
                shotsLengthInitialized = true;
            } else {
                // --- HIER werden die Sounds abgespielt, wenn NEUE Schüsse dazugekommen sind ---

                // Neue eigene Schüsse (gegen Gegner)
                if (Array.isArray(data.myShots) && data.myShots.length > prevMyShotsLen) {
                    const newMyShots = data.myShots.slice(prevMyShotsLen);
                    newMyShots.forEach(s => {
                        if (s.hit) {
                            shipHitSound.play();   // Schiff getroffen
                        } else {
                         //   waterHitSound.play();  // Wasser
                        }
                    });
                    prevMyShotsLen = data.myShots.length;
                }

                // Neue gegnerische Schüsse (auf mich) – optional auch hier Sound (gleiches Muster)
                if (Array.isArray(data.opponentShots) && data.opponentShots.length > prevOpponentShotsLen) {
                    const newOppShots = data.opponentShots.slice(prevOpponentShotsLen);
                    newOppShots.forEach(s => {
                        // Wenn du auch hier Sound willst, entscheide, ob Treffer auf DICH shipHitSound oder eigener dritter Sound ist
                        // Beispiel (optional auskommentiert lassen):
                        // if (s.hit) shipHitSound.play(); else waterHitSound.play();
                    });
                    prevOpponentShotsLen = data.opponentShots.length;
                }
            }

            // Zug-Status verwalten
            if (data.currentTurn === playerId) {
                turnInfoDiv.innerText = ">>>>>> Dein Zug! <<<<<<";
                enableOpponentBoardInteraction(); // Gegnerbrett interaktiv machen
            } else {
                turnInfoDiv.innerText = "Gegner am Zug...";
                disableOpponentBoardInteraction(); // Gegnerbrett nicht interaktiv
                if (!gameEnded) { // Nur pollen, wenn das Spiel nicht beendet ist
                    setTimeout(pollGameStatus, 1000); // Weiter pollen, bis mein Zug ist
                }
            }
        }
    })
    .catch(error => {
        console.error("Fehler beim Abrufen des Spielstatus:", error);
        statusDiv.innerText = "Fehler beim Laden des Status. Versuche es erneut...";
        statusDetailDiv.innerText = "Überprüfe die Konsole für Details.";
        // Nur weiter pollen, wenn das Spiel nicht beendet ist
        if (!gameEnded) {
            setTimeout(pollGameStatus, 5000); // Bei Fehler, etwas länger warten und erneut versuchen
        }
    });
}

/**
 * Rendert das eigene Spielbrett, inklusive platzierter Schiffe und gegnerischer Schüsse.
 * @param {Array<object>} opponentShots - Array der Schüsse des Gegners auf mein Brett.
 */
function renderMyBoard(opponentShots) {
    const myBoardDisplay = document.getElementById('myBoardDisplay');
    if (!myBoardDisplay) {
        console.error("Element #myBoardDisplay nicht gefunden!");
        return;
    }

    myBoardDisplay.innerHTML = ''; // Vorherigen Inhalt leeren

    for (let y = 0; y < BOARD_SIZE; y++) {
        const row = document.createElement("div");
        row.className = "row";
        for (let x = 0; x < BOARD_SIZE; x++) {
            const cell = document.createElement("div");
            cell.className = "cell";
            cell.dataset.x = x;
            cell.dataset.y = y;

            // Markiere Zellen mit eigenen Schiffen
            if (placedShips.flat().some(p => p.x === x && p.y === y)) {
                cell.classList.add("ship");
            }

            // Markiere Zellen basierend auf den Schüssen des Gegners
            const shot = opponentShots.find(s => s.x === x && s.y === y);
            if (shot) {
                if (shot.hit) {
                    cell.classList.add("hit");
                } else {
                    cell.classList.add("miss");
                }
            }
            row.appendChild(cell);
        }
        myBoardDisplay.appendChild(row);
    }
}

/**
 * Rendert das gegnerische Spielbrett, nur mit eigenen Schüssen (Treffer/Fehlschüsse).
 * @param {Array<object>} myShots - Array meiner Schüsse auf das Gegnerbrett.
 */
function renderOpponentBoard(myShots) {
    const opponentBoardDisplay = document.getElementById('opponentBoardDisplay');
    if (!opponentBoardDisplay) {
        console.error("Element #opponentBoardDisplay nicht gefunden!");
        return;
    }

    opponentBoardDisplay.innerHTML = ''; // Vorherigen Inhalt leeren

    for (let y = 0; y < BOARD_SIZE; y++) {
        const row = document.createElement("div");
        row.className = "row";
        for (let x = 0; x < BOARD_SIZE; x++) {
            const cell = document.createElement("div");
            cell.className = "cell";
            cell.dataset.x = x;
            cell.dataset.y = y;

            // Markiere Zellen basierend auf meinen Schüssen
            const shot = myShots.find(s => s.x === x && s.y === y);
            if (shot) {
                if (shot.hit) {
                    cell.classList.add("hit");
                } else {
                    cell.classList.add("miss");
                }
            }
            // Klick-Handler für Schüsse werden von enableOpponentBoardInteraction gesetzt
            row.appendChild(cell);
        }
        opponentBoardDisplay.appendChild(row);
    }
}

/**
 * Aktualisiert die Anzeige des Flottenstatus des Gegners.
 * @param {Array<object>} fleetStatus - Array von Objekten mit Schiffsnamen und -status.
 */
function renderOpponentFleetStatus(fleetStatus) {
    fleetList.innerHTML = ''; // Liste leeren
    if (!fleetStatus || fleetStatus.length === 0) {
        fleetList.innerHTML = '<li>Nachrichtendienst beendet...</li>';
        return;
    }

    fleetStatus.forEach(ship => {
        const listItem = document.createElement('li');
        let statusClass = '';

        if (ship.status.includes('Versenkt')) {
            statusClass = 'status-versenkt';
        } else if (ship.status.includes('Treffer')) {
            statusClass = 'status-treffer';
        } else {
            statusClass = 'status-nicht-gefunden';
        }

        listItem.className = statusClass;
        listItem.innerText = `${ship.name}: ${ship.status}`;
        fleetList.appendChild(listItem);
    });
}


/**
 * Behandelt einen Schuss auf das gegnerische Brett.
 * @param {number} x - X-Koordinate des Ziels.
 * @param {number} y - Y-Koordinate des Ziels.
 */
function handleShot(x, y) {
    if (gameEnded) { // Verhindere Schüsse, wenn das Spiel beendet ist
        alert("Das Spiel ist bereits beendet!");
        return;
    }

    disableOpponentBoardInteraction(); // Deaktiviere das Brett sofort, um Doppelklicks zu vermeiden
    statusDiv.innerText = "Feuer! Warte auf Ergebnis...";
    statusDetailDiv.innerText = "";

    fetch("ajax.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: `action=shoot&game_id=${gameId}&player=${playerId}&target_x=${x}&target_y=${y}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            // Hier KEIN direkter Sound – wir warten auf pollGameStatus(true),
            // der anhand der neuen Schusslisten entscheidet und abspielt.
            pollGameStatus(true); // Erzwingt eine sofortige Aktualisierung
        } else {
            alert("Fehler beim Schuss: " + data.error);
            console.error("Schussfehler:", data.error);
            pollGameStatus(true); // Auch bei Fehler den Status aktualisieren
        }
    })
    .catch(error => {
        console.error("Netzwerkfehler beim Schuss:", error);
        alert("Netzwerkfehler beim Schuss. Siehe Konsole für Details.");
        pollGameStatus(true); // Bei Netzwerkfehler auch Status aktualisieren
    });
}

/**
 * Aktiviert die Klick-Interaktion auf dem gegnerischen Brett für Schüsse.
 */
function enableOpponentBoardInteraction() {
    if (gameEnded) { // Deaktiviere Interaktion, wenn das Spiel beendet ist
        disableOpponentBoardInteraction();
        return;
    }
    const opponentBoardDisplay = document.getElementById('opponentBoardDisplay');
    if (!opponentBoardDisplay) return;

    // Nur Zellen aktivieren, die noch nicht getroffen oder verfehlt wurden
    opponentBoardDisplay.querySelectorAll('.cell:not(.hit):not(.miss)').forEach(cell => {
        cell.classList.add('active-target'); // Visuelle Anzeige für klickbare Zellen
        cell.onclick = null; // Sicherstellen, dass alte Handler entfernt werden
        cell.onclick = () => handleShot(cell.dataset.x, cell.dataset.y);
    });
    console.log("Gegnerisches Brett ist jetzt interaktiv.");
}

/**
 * Deaktiviert die Klick-Interaktion auf dem gegnerischen Brett.
 */
function disableOpponentBoardInteraction() {
    const opponentBoardDisplay = document.getElementById('opponentBoardDisplay');
    if (!opponentBoardDisplay) return;

    opponentBoardDisplay.querySelectorAll('.cell').forEach(cell => {
        cell.classList.remove('active-target');
        cell.onclick = null; // Alle Klick-Handler entfernen
    });
    console.log("Gegnerisches Brett ist nicht interaktiv.");
}

function displayGameOver(winnerId, winnerName) {
    gameEnded = true; // Sicherstellen, dass der Status auf "beendet" ist
    gameOverMessageDiv.style.display = 'block'; // Nachricht sichtbar machen
    disableOpponentBoardInteraction(); // Interaktion beenden

    let message = "";
    if (winnerId === playerId) {
        message = `
            🎊🚢 <strong>GLÜCKWUNSCH Flottenkommandant ${winnerName}</strong>, DU HAST GEWONNEN! 🚢🎉<br><br>
            Du hast die gesamte Flotte vom Gegner versenkt!<br><br>
            <a href="index.php">Zurück zum Hauptmenü</a>
        `;
        gameOverMessageDiv.classList.remove('loser');
        gameOverMessageDiv.classList.add('winner');
    } else {
        message = `
            ❌⛵ <strong>LEIDER VERLOREN!</strong> ⛵❌<br><br>
            ${winnerName} hat deine gesamte Flotte versenkt und das Spiel gewonnen.<br><br>
            <a href="index.php">Zurück zum Hauptmenü</a>
        `;
        gameOverMessageDiv.classList.remove('winner');
        gameOverMessageDiv.classList.add('loser');
    }

    gameOverMessageDiv.innerHTML = message;
    statusDiv.innerText = "Spiel beendet!";
    statusDetailDiv.innerText = "";
    document.getElementById('turn-info').innerText = "";
}


