/**
 * Migration Handlers for Eduvay Superadmin
 */
function toggleMigrateMode(mode) {
    const localCard = document.getElementById('modeCardLocal');
    const uploadCard = document.getElementById('modeCardUpload');
    const uploadSec = document.getElementById('uploadSection');
    const localPreview = document.getElementById('localPreviewSection');

    if (mode === 'upload') {
        if (localCard) localCard.classList.remove('active');
        if (uploadCard) uploadCard.classList.add('active');
        if (uploadSec) uploadSec.style.display = 'block';
        if (localPreview) localPreview.style.display = 'none';
    } else {
        if (uploadCard) uploadCard.classList.remove('active');
        if (localCard) localCard.classList.add('active');
        if (uploadSec) uploadSec.style.display = 'none';
        if (localPreview) localPreview.style.display = 'block';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('migrateForm');
    if (form) {
        form.addEventListener('submit', function() {
            const btn = document.getElementById('submitBtn');
            if (btn) {
                btn.innerHTML = '<span class="spinner"></span> Memproses migrasi data...';
                btn.disabled = true;
            }
        });
    }
});
