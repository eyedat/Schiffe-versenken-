// Beispiel: kann durch Platzierungslogik erweitert werden
document.querySelectorAll('td').forEach(cell => {
    cell.addEventListener('click', () => {
        cell.classList.toggle('ship');
    });
});
