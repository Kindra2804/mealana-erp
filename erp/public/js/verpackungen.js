// Lager → Verpackungen: Modal zum Anlegen/Bearbeiten (lager/verpackungen.php)
function vpModalOeffnen(v) {
    document.getElementById('vp-modal-titel').textContent = v ? 'Verpackung bearbeiten' : 'Neue Verpackung';
    document.getElementById('vp-id').value       = v ? v.id : '';
    document.getElementById('vp-name').value     = v ? v.name : '';
    document.getElementById('vp-nr').value       = v ? v.artikelnummer : '';
    document.getElementById('vp-material').value = v ? v.ara_material : '';
    document.getElementById('vp-gewicht').value  = v ? v.gewicht_g : '';
    document.getElementById('vp-melde').value    = v ? v.meldebestand : '';
    document.getElementById('vp-aktiv').checked  = v ? v.aktiv === 1 : true;
    document.getElementById('vp-modal').style.display = 'block';
    setTimeout(() => document.getElementById('vp-name').focus(), 50);
}

function vpModalSchliessen() {
    document.getElementById('vp-modal').style.display = 'none';
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') vpModalSchliessen();
});
