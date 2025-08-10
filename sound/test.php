<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Sound Test</title>
</head>
<body>
    <h1>Sound Testseite</h1>
    <p>Die Retro-Wave-Melodie wird im Loop abgespielt.</p>

    <script>
        var audio = new Audio('/x/sound/retro-wave-melodie-128-bpm-8970.mp3');
        audio.loop = true;   // Endlosschleife
        audio.play().catch(function(error) {
            console.log("Autoplay blockiert. Starte den Sound mit einem Klick.");
        });
    </script>

    <button onclick="audio.play()">Sound starten</button>
    <button onclick="audio.pause()">Sound stoppen</button>
</body>
</html>
