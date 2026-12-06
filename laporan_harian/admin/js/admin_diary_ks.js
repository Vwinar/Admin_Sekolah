/**
 * Admin Diary Kepala Sekolah Handlers for Eduvay Laporan Harian
 */

function switchTab(tabId, evt) {
    document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
    
    const target = document.getElementById(tabId);
    if (target) target.classList.add('active');
    
    if (evt && evt.target) {
        evt.target.classList.add('active');
    }
}

function addTodoRow(task = '', priority = 'medium', checked = false) {
    const container = document.getElementById('todoContainer');
    if (!container) return;
    const div = document.createElement('div');
    div.className = 'dynamic-row';
    div.innerHTML = `
        <input type="checkbox" name="todo_check[]" value="1" ${checked ? 'checked' : ''} style="margin-top:0.6rem;">
        <input type="text" name="todo_task[]" class="form-control" placeholder="Tugas..." value="${task}">
        <select name="todo_priority[]" class="form-control">
            <option value="high" ${priority === 'high' ? 'selected' : ''}>Penting</option>
            <option value="medium" ${priority === 'medium' ? 'selected' : ''}>Sedang</option>
            <option value="low" ${priority === 'low' ? 'selected' : ''}>Biasa</option>
            <option value="longterm" ${priority === 'longterm' ? 'selected' : ''}>Jangka Panjang</option>
        </select>
        <button type="button" class="btn btn-sm btn-danger" onclick="this.parentElement.remove()"><i class="bi bi-x-lg"></i></button>
    `;
    container.appendChild(div);
}

function addActivityRow(time = '', desc = '', loc = '', parties = '', notes = '') {
    const tbody = document.getElementById('activityLogBody');
    if (!tbody) return;
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td><input type="text" name="log_time[]" class="form-control" placeholder="07.00-08.00" value="${time}"></td>
        <td><input type="text" name="log_desc[]" class="form-control" placeholder="Deskripsi..." value="${desc}"></td>
        <td><input type="text" name="log_location[]" class="form-control" placeholder="Tempat" value="${loc}"></td>
        <td><input type="text" name="log_parties[]" class="form-control" placeholder="Pihak Terlibat" value="${parties}"></td>
        <td><input type="text" name="log_notes[]" class="form-control" placeholder="Ket." value="${notes}"></td>
        <td class="text-center"><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()"><i class="bi bi-x-lg"></i></button></td>
    `;
    tbody.appendChild(tr);
}

function addFollowUpRow(text = '') {
    const container = document.getElementById('followUpContainer');
    if (!container) return;
    const div = document.createElement('div');
    div.className = 'dynamic-row';
    div.innerHTML = `
        <span style="padding-top:0.5rem;">•</span>
        <input type="text" name="follow_up_item[]" class="form-control" placeholder="Tindak lanjut..." value="${text}" style="width:100%;">
        <button type="button" class="btn btn-sm btn-danger" onclick="this.parentElement.remove()"><i class="bi bi-x-lg"></i></button>
    `;
    container.appendChild(div);
}

function openUploadModal(id) {
    const uploadId = document.getElementById('uploadId');
    const modal = document.getElementById('uploadModal');
    if (uploadId) uploadId.value = id;
    if (modal) modal.style.display = 'block';
}

function openDeleteModal(id) {
    const deleteId = document.getElementById('deleteId');
    const modal = document.getElementById('deleteModal');
    if (deleteId) deleteId.value = id;
    if (modal) modal.style.display = 'flex';
}

function printDiary(data) {
    const printWindow = window.open('', '_blank');
    if (!printWindow) return alert('Pop-up blocked');
    printWindow.document.write('<html><body><center><h2>Preview Print</h2><p>Fitur cetak sedang dalam pengembangan lebih lanjut.</p><pre>' + JSON.stringify(data, null, 2) + '</pre></center></body></html>');
}

// PDF.js rendering integration
if (typeof pdfjsLib !== 'undefined') {
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
}

let pdfDoc = null;
let pageNum = 1;
let pageRendering = false;
let pageNumPending = null;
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
        const renderTask = page.render(renderContext);
        renderTask.promise.then(function () {
            pageRendering = false;
            if (pageNumPending !== null) { renderPage(pageNumPending); pageNumPending = null; }
        });
    });

    const pageNumEl = document.getElementById('page_num');
    if (pageNumEl) pageNumEl.textContent = num;
}

function queueRenderPage(num) {
    if (pageRendering) pageNumPending = num;
    else renderPage(num);
}

function onPrevPage() {
    if (pageNum <= 1) return;
    pageNum--;
    queueRenderPage(pageNum);
}

function onNextPage() {
    if (!pdfDoc || pageNum >= pdfDoc.numPages) return;
    pageNum++;
    queueRenderPage(pageNum);
}

async function viewPdf(filename) {
    const modal = document.getElementById('pdfModal');
    const loading = document.getElementById('loading');
    const controls = document.getElementById('pdf-controls');
    const canvas = document.getElementById('pdf-canvas');

    if (modal) modal.style.display = 'block';
    if (loading) {
        loading.style.display = 'block';
        loading.innerText = 'Menyiapkan dokumen...';
    }
    if (controls) controls.style.display = 'none';

    if (canvas) {
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
    }

    try {
        const response = await fetch('../utils/get_pdf_content.php?file=' + encodeURIComponent(filename));
        if (!response.ok) throw new Error('Gagal menghubungi server');

        const json = await response.json();
        if (json.error) throw new Error(json.error);

        const binaryString = atob(json.content);
        const len = binaryString.length;
        const bytes = new Uint8Array(len);
        for (let i = 0; i < len; i++) bytes[i] = binaryString.charCodeAt(i);

        const loadingTask = pdfjsLib.getDocument({ data: bytes });
        pdfDoc = await loadingTask.promise;

        const countEl = document.getElementById('page_count');
        if (countEl) countEl.textContent = pdfDoc.numPages;
        if (controls) controls.style.display = 'block';
        if (loading) loading.style.display = 'none';

        const prevBtn = document.getElementById('prevBtn');
        const nextBtn = document.getElementById('nextBtn');
        if (prevBtn) prevBtn.onclick = onPrevPage;
        if (nextBtn) nextBtn.onclick = onNextPage;

        pageNum = 1;
        renderPage(pageNum);

    } catch (err) {
        console.error("PDF Load Error:", err);
        if (loading) loading.innerText = 'Gagal memuat PDF: ' + err.message;
    }
}

function closePdfModal() {
    const modal = document.getElementById('pdfModal');
    const canvas = document.getElementById('pdf-canvas');
    if (modal) modal.style.display = 'none';
    if (canvas) {
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
    }
    pdfDoc = null;
    pageNum = 1;
}

document.addEventListener('DOMContentLoaded', () => {
    // Initialize Data on Load if in Edit/Add Mode
    if (typeof window.initialDiaryContent !== 'undefined' && window.initialDiaryContent) {
        const content = window.initialDiaryContent;

        if (content.todo_list && content.todo_list.length > 0) {
            content.todo_list.forEach(item => addTodoRow(item.task, item.priority, item.status === 'done'));
        } else if (document.getElementById('todoContainer')) {
            addTodoRow();
            addTodoRow();
        }

        if (content.activity_log && content.activity_log.length > 0) {
            content.activity_log.forEach(item => addActivityRow(item.time, item.desc, item.location, item.parties, item.notes));
        } else if (document.getElementById('activityLogBody')) {
            addActivityRow();
            addActivityRow();
        }

        if (content.follow_up && content.follow_up.length > 0) {
            content.follow_up.forEach(item => addFollowUpRow(item));
        } else if (document.getElementById('followUpContainer')) {
            addFollowUpRow();
        }
    }

    // File size limit check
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

    // Window click outside for modals
    window.addEventListener('click', function (event) {
        const uploadModal = document.getElementById('uploadModal');
        const deleteModal = document.getElementById('deleteModal');
        const pdfModal = document.getElementById('pdfModal');

        if (uploadModal && event.target === uploadModal) uploadModal.style.display = 'none';
        if (deleteModal && event.target === deleteModal) deleteModal.style.display = 'none';
        if (pdfModal && event.target === pdfModal) closePdfModal();
    });
});
