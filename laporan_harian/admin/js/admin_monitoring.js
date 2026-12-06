/**
 * Admin Monitoring Handlers for Eduvay Laporan Harian
 */

let reportGroupIdsToDelete = null;

function confirmDeleteGroup(ids, teacherName, date) {
    reportGroupIdsToDelete = ids;
    
    const escapeHtml = str => String(str ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    const detailsHtml = `
        <div style="display: flex; justify-content: space-between; border-bottom: 1px solid #f1f5f9; padding: 0.35rem 0; margin-bottom: 0.15rem;">
            <span style="color: #94a3b8; font-weight: 500; font-size: 0.75rem;">Nama Guru:</span>
            <span style="font-weight: 700; color: #1e293b; font-size: 0.75rem;">${escapeHtml(teacherName)}</span>
        </div>
        <div style="display: flex; justify-content: space-between; padding: 0.35rem 0;">
            <span style="color: #94a3b8; font-weight: 500; font-size: 0.75rem;">Tanggal Laporan:</span>
            <span style="font-weight: 600; color: #334155; font-size: 0.75rem;">${escapeHtml(date)}</span>
        </div>
    `;
    const detailsEl = document.getElementById('deleteModalDetails');
    if (detailsEl) detailsEl.innerHTML = detailsHtml;

    const modal = document.getElementById('deleteModal');
    const container = document.getElementById('deleteModalContainer');
    
    if (modal && container) {
        modal.style.display = 'flex';
        setTimeout(() => {
            container.style.transform = 'scale(1)';
            container.style.opacity = '1';
        }, 50);
    }
}

function hideDeleteModal() {
    const modal = document.getElementById('deleteModal');
    const container = document.getElementById('deleteModalContainer');
    
    if (modal && container) {
        container.style.transform = 'scale(0.95)';
        container.style.opacity = '0';
        setTimeout(() => {
            modal.style.display = 'none';
        }, 200);
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const confirmBtn = document.getElementById('confirmDeleteBtn');
    if (confirmBtn) {
        confirmBtn.addEventListener('click', function () {
            if (reportGroupIdsToDelete) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = 'monitoring.php';
                const fields = {
                    csrf_token: window.CSRF_TOKEN || '',
                    action: 'delete_group',
                    ids: reportGroupIdsToDelete
                };
                Object.keys(fields).forEach(k => {
                    const inp = document.createElement('input');
                    inp.type = 'hidden';
                    inp.name = k;
                    inp.value = fields[k];
                    form.appendChild(inp);
                });
                document.body.appendChild(form);
                form.submit();
            }
        });
    }
});
