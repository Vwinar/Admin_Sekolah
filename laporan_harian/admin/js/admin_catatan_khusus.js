/**
 * Admin Catatan Khusus Handlers for Eduvay Laporan Harian
 */

function openUploadModal(id) {
    const uploadId = document.getElementById('uploadId');
    const modal = document.getElementById('uploadModal');
    if (uploadId) uploadId.value = id;
    if (modal) modal.style.display = 'block';
}

function openDeleteModal(id, date) {
    const deleteId = document.getElementById('deleteId');
    const displayDate = document.getElementById('deleteRecordDate');
    const modal = document.getElementById('deleteModal');
    if (deleteId) deleteId.value = id;
    if (displayDate) displayDate.innerText = date;
    if (modal) modal.style.display = 'flex';
}

function printRecord(id) {
    window.open('../print/get_anecdotal_print.php?id=' + id, '_blank');
}

function openEditTeacherNoteModal(note) {
    const tnId = document.getElementById('tn_id');
    const tnStudent = document.getElementById('tn_student_id');
    const tnDate = document.getElementById('tn_date');
    const tnType = document.getElementById('tn_type');
    const tnCat = document.getElementById('tn_category');
    const tnDesc = document.getElementById('tn_description');
    const modal = document.getElementById('editTeacherNoteModal');

    if (tnId) tnId.value = note.id;
    if (tnStudent) tnStudent.value = note.student_id;
    if (tnDate) tnDate.value = note.date;
    if (tnType) tnType.value = note.type;
    if (tnCat) tnCat.value = note.category || '';
    if (tnDesc) tnDesc.value = note.description || '';
    if (modal) modal.style.display = 'block';
}

function openDeleteTeacherNoteModal(id) {
    const deleteTnId = document.getElementById('delete_tn_id');
    const modal = document.getElementById('deleteTeacherNoteModal');
    if (deleteTnId) deleteTnId.value = id;
    if (modal) modal.style.display = 'block';
}

// PDF Viewer Logic
if (typeof pdfjsLib !== 'undefined') {
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
}

let pdfDoc = null;
let pageNum = 1;
let pageRendering = false;
const scale = 1.5;

function renderPage(num) {
    const canvas = document.getElementById('pdf-canvas');
    if (!canvas || !pdfDoc) return;
    const ctx = canvas.getContext('2d');

    pageRendering = true;
    pdfDoc.getPage(num).then(function (page) {
        const viewport = page.getViewport({ scale: scale });
        canvas.height = viewport.height;
        canvas.width = viewport.width;
        const renderContext = { canvasContext: ctx, viewport: viewport };
        page.render(renderContext).promise.then(() => { pageRendering = false; });
    });
}

async function viewDocument(filename) {
    const modal = document.getElementById('pdfModal');
    const loading = document.getElementById('loading');
    if (modal) modal.style.display = 'block';
    if (loading) loading.style.display = 'block';

    try {
        const response = await fetch('../utils/get_pdf_content.php?file=' + encodeURIComponent(filename));
        if (!response.ok) throw new Error('Network error');
        const json = await response.json();
        if (json.error) throw new Error(json.error);

        const binaryString = atob(json.content);
        const bytes = new Uint8Array(binaryString.length);
        for (let i = 0; i < binaryString.length; i++) bytes[i] = binaryString.charCodeAt(i);

        pdfDoc = await pdfjsLib.getDocument({ data: bytes }).promise;
        if (loading) loading.style.display = 'none';
        renderPage(1);
    } catch (e) {
        if (loading) loading.innerText = 'Error: ' + e.message;
    }
}

function closePdfModal() {
    const modal = document.getElementById('pdfModal');
    if (modal) modal.style.display = 'none';
}

// Form Handlers
function switchIdentityType(type) {
    document.querySelectorAll('.identity-tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.identity-section').forEach(s => s.classList.remove('active'));

    const btns = document.querySelectorAll('.identity-tab');
    btns.forEach(b => {
        const onclickAttr = b.getAttribute('onclick');
        if (onclickAttr && onclickAttr.includes(type)) b.classList.add('active');
    });

    const activeSection = document.getElementById('identity-' + type);
    if (activeSection) activeSection.classList.add('active');
}

function updateTeacherInfo() {
    const select = document.getElementById('teacher_id');
    if (!select) return;
    const selected = select.options[select.selectedIndex];
    if (select.value && selected) {
        const nipInput = document.getElementById('teacher_nip');
        const ackInput = document.getElementById('acknowledged_by');
        if (nipInput) nipInput.value = selected.getAttribute('data-nip') || '';
        if (ackInput) ackInput.value = selected.text.trim();
    } else {
        const nipInput = document.getElementById('teacher_nip');
        if (nipInput) nipInput.value = '';
    }
}

function updateStudentClass() {
    const select = document.getElementById('student_name');
    if (!select) return;
    const selected = select.options[select.selectedIndex];
    if (select.value && selected) {
        const classInput = document.getElementById('student_class');
        const ackInput = document.getElementById('acknowledged_by');
        if (classInput) classInput.value = selected.getAttribute('data-class') || '';
        if (ackInput) ackInput.value = selected.value;
    }
}

function addActionRow(date = '', desc = '', parties = '', res = '') {
    const tbody = document.getElementById('actionsTableBody');
    if (!tbody) return;
    const row = tbody.insertRow();
    row.innerHTML = `
        <td><input type="date" class="action-date" value="${date}"></td>
        <td><textarea class="action-description" rows="1">${desc}</textarea></td>
        <td><input type="text" class="action-parties" value="${parties}"></td>
        <td><textarea class="action-result" rows="1">${res}</textarea></td>
        <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
    `;
}

function collectActionsData() {
    const data = [];
    document.querySelectorAll('#actionsTableBody tr').forEach(row => {
        const dInput = row.querySelector('.action-date');
        const descInput = row.querySelector('.action-description');
        const pInput = row.querySelector('.action-parties');
        const rInput = row.querySelector('.action-result');
        if (dInput && descInput && pInput && rInput) {
            data.push({
                date: dInput.value,
                description: descInput.value,
                parties: pInput.value,
                result: rInput.value
            });
        }
    });
    return JSON.stringify(data);
}

document.addEventListener('DOMContentLoaded', () => {
    // Dynamic table collector
    const recordForm = document.getElementById('recordForm');
    if (recordForm) {
        recordForm.addEventListener('submit', function () {
            const dataInput = document.getElementById('actions_data');
            if (dataInput) dataInput.value = collectActionsData();
        });
    }

    // Init Data from PHP global
    if (typeof window.initialCatatanData !== 'undefined' && window.initialCatatanData) {
        const d = window.initialCatatanData;
        const actions = d.actions_data ? JSON.parse(d.actions_data) : [];
        if (actions.length > 0) actions.forEach(a => addActionRow(a.date, a.description, a.parties, a.result));
        else addActionRow();

        if (d.teacher_id) switchIdentityType('guru');
        else if (d.student_name) switchIdentityType('siswa');
        else if (d.staff_name) switchIdentityType('lainnya');
        else switchIdentityType('siswa');

        if (d.teacher_id && !d.teacher_nip) updateTeacherInfo();
    } else {
        if (document.getElementById('actionsTableBody')) addActionRow();
    }

    // PDF view listener
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-view-pdf');
        if (btn) {
            const path = btn.getAttribute('data-pdf-path');
            if (path) viewDocument(path);
        }
    });

    // Enforce 1.5 MB size limit for file inputs
    document.querySelectorAll('input[type="file"]').forEach(input => {
        input.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                const file = this.files[0];
                const maxSizeBytes = 1.5 * 1024 * 1024;
                if (file.size > maxSizeBytes) {
                    alert('Ukuran file terlalu besar! Maksimal ukuran file adalah 1.5 MB. Silakan kompres atau pilih file yang lebih kecil.');
                    this.value = '';
                }
            }
        });
    });

    // Modal click outside handlers
    window.addEventListener('click', function (e) {
        const uploadModal = document.getElementById('uploadModal');
        const deleteModal = document.getElementById('deleteModal');
        const editTnModal = document.getElementById('editTeacherNoteModal');
        const deleteTnModal = document.getElementById('deleteTeacherNoteModal');
        const pdfModal = document.getElementById('pdfModal');

        if (uploadModal && e.target === uploadModal) uploadModal.style.display = 'none';
        if (deleteModal && e.target === deleteModal) deleteModal.style.display = 'none';
        if (editTnModal && e.target === editTnModal) editTnModal.style.display = 'none';
        if (deleteTnModal && e.target === deleteTnModal) deleteTnModal.style.display = 'none';
        if (pdfModal && e.target === pdfModal) closePdfModal();
    });
});
