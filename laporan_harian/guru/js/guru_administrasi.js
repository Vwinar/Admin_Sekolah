/**
 * Guru Administrasi JavaScript Handlers for Eduvay Laporan Harian
 * Features: Edit Modals, Global Delete Modal, PDF.js Viewer, Responsive Sidebar & PDF File Size Validation.
 */

// --- 1. MODAL EDIT FUNCTIONS ---
function editActivity(data) {
    const editForm = document.getElementById('editActForm');
    if (editForm) editForm.style.display = 'block';
    const actId = document.getElementById('act_id');
    if (actId) actId.value = data.id;
    const actSid = document.getElementById('edit_act_sid');
    if (actSid) actSid.value = data.student_id;
    const actName = document.getElementById('edit_act_name');
    if (actName) actName.value = data.activity_name;
    const actRole = document.getElementById('edit_act_role');
    if (actRole) actRole.value = data.role;
    const actAch = document.getElementById('edit_act_ach');
    if (actAch) actAch.value = data.achievement;
    window.scrollTo(0, document.body.scrollHeight);
}

function editRule(data) {
    const editForm = document.getElementById('editRuleForm');
    if (editForm) editForm.style.display = 'block';
    const ruleId = document.getElementById('rule_id');
    if (ruleId) ruleId.value = data.id;
    const ruleContent = document.getElementById('edit_rule_content');
    if (ruleContent) ruleContent.value = data.content;
    window.scrollTo(0, document.body.scrollHeight);
}

function editInventory(data) {
    const editForm = document.getElementById('editInvForm');
    if (editForm) editForm.style.display = 'block';
    const invId = document.getElementById('inv_id');
    if (invId) invId.value = data.id;
    const invName = document.getElementById('edit_inv_name');
    if (invName) invName.value = data.item_name;
    const invQty = document.getElementById('edit_inv_qty');
    if (invQty) invQty.value = data.quantity;
    const invCond = document.getElementById('edit_inv_cond');
    if (invCond) invCond.value = data.condition;
    const invNotes = document.getElementById('edit_inv_notes');
    if (invNotes) invNotes.value = data.notes;
    window.scrollTo(0, document.body.scrollHeight);
}

function editAdminGuru(data) {
    const editForm = document.getElementById('editAdminGuruForm');
    if (editForm) editForm.style.display = 'block';
    const admId = document.getElementById('edit_adm_id');
    if (admId) admId.value = data.id;
    const admType = document.getElementById('edit_adm_type');
    if (admType) admType.value = data.title;
    const admDesc = document.getElementById('edit_adm_desc');
    if (admDesc) admDesc.value = data.description;
}

// --- 2. GLOBAL DELETE MODAL LOGIC ---
let deleteTargetForm = null;
let deleteTargetInput = null;
let deleteTargetValue = null;

function confirmDelete(formId, inputId, value, message) {
    deleteTargetForm = document.getElementById(formId);
    deleteTargetInput = document.getElementById(inputId);
    deleteTargetValue = value;

    const msgEl = document.getElementById('deleteModalMessage');
    if (msgEl) {
        msgEl.innerText = message || "Apakah Anda yakin ingin menghapus data ini? Tindakan ini tidak dapat dibatalkan.";
    }
    const deleteModal = document.getElementById('deleteModal');
    if (deleteModal) deleteModal.style.display = 'flex';
}

function closeDeleteModal() {
    const deleteModal = document.getElementById('deleteModal');
    if (deleteModal) deleteModal.style.display = 'none';
}

// --- 3. PDF.JS VIEWER LOGIC ---
if (typeof pdfjsLib !== 'undefined') {
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
}

let pdfDoc = null;
let pageNum = 1;
let pageRendering = false;
let pageNumPending = null;
const scale = 1.5;
const canvas = document.createElement('canvas');
const ctx = canvas.getContext('2d');

function renderPage(num) {
    pageRendering = true;
    if (!pdfDoc) return;
    pdfDoc.getPage(num).then(function (page) {
        const viewport = page.getViewport({ scale: scale });
        canvas.height = viewport.height;
        canvas.width = viewport.width;

        const renderTask = page.render({
            canvasContext: ctx,
            viewport: viewport
        });

        renderTask.promise.then(function () {
            pageRendering = false;
            const numDisplay = document.getElementById('page_num_display');
            if (numDisplay) numDisplay.textContent = num;
            const infoDisplay = document.getElementById('page_info');
            if (infoDisplay) infoDisplay.textContent = `Halaman ${num} dari ${pdfDoc.numPages}`;

            if (pageNumPending !== null) {
                renderPage(pageNumPending);
                pageNumPending = null;
            }
        });
    });
}

function queueRenderPage(num) {
    if (pageRendering) {
        pageNumPending = num;
    } else {
        renderPage(num);
    }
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
    const container = document.getElementById('pdf-container');
    const loading = document.getElementById('loading');

    if (modal) modal.style.display = 'block';
    if (loading) {
        loading.style.display = 'block';
        loading.innerText = 'Memuat Dokumen...';
    }
    if (container) {
        container.innerHTML = '';
        container.appendChild(canvas);

        // Controls
        const controls = document.createElement('div');
        controls.id = 'pdf-controls';
        controls.style.position = 'absolute';
        controls.style.bottom = '20px';
        controls.style.left = '50%';
        controls.style.transform = 'translateX(-50%)';
        controls.style.background = 'rgba(0,0,0,0.6)';
        controls.style.padding = '8px 16px';
        controls.style.borderRadius = '20px';
        controls.style.display = 'none';
        controls.style.zIndex = '10';

        controls.innerHTML = `
            <div style="display:flex; align-items:center; gap:15px;">
                <button id="prevBtn" type="button" style="padding: 4px 12px; background: rgba(255,255,255,0.2); color: white; border: none; border-radius: 4px; cursor: pointer; transition: background 0.2s;">&larr;</button>
                <span style="color:white; font-size:0.9rem; font-weight:500;"><span id="page_num_display">1</span> / <span id="page_count">--</span></span>
                <button id="nextBtn" type="button" style="padding: 4px 12px; background: rgba(255,255,255,0.2); color: white; border: none; border-radius: 4px; cursor: pointer; transition: background 0.2s;">&rarr;</button>
            </div>
        `;
        container.appendChild(controls);
    }

    try {
        if (loading) loading.innerText = 'Mengunduh data...';
        const response = await fetch('../utils/get_pdf_content.php?file=' + encodeURIComponent(filename));
        if (!response.ok) throw new Error('Gagal menghubungi server');

        const json = await response.json();
        if (json.error) throw new Error(json.error);

        if (loading) loading.innerText = 'Memproses data...';
        const binaryString = atob(json.content);
        const len = binaryString.length;
        const bytes = new Uint8Array(len);
        for (let i = 0; i < len; i++) {
            bytes[i] = binaryString.charCodeAt(i);
        }

        const loadingTask = pdfjsLib.getDocument({ data: bytes });
        pdfDoc = await loadingTask.promise;

        const pageCount = document.getElementById('page_count');
        if (pageCount) pageCount.textContent = pdfDoc.numPages;
        const controls = document.getElementById('pdf-controls');
        if (controls) controls.style.display = 'block';
        if (loading) loading.style.display = 'none';

        const prevBtn = document.getElementById('prevBtn');
        if (prevBtn) prevBtn.onclick = onPrevPage;
        const nextBtn = document.getElementById('nextBtn');
        if (nextBtn) nextBtn.onclick = onNextPage;

        pageNum = 1;
        renderPage(pageNum);

    } catch (err) {
        console.error("PDF Load Error:", err);
        if (loading) {
            loading.style.display = 'block';
            loading.style.color = '#ef4444';
            loading.innerText = 'Gagal memuat PDF: ' + err.message;
        }
    }
}

function closePdfModal() {
    const modal = document.getElementById('pdfModal');
    if (modal) modal.style.display = 'none';
    if (ctx) ctx.clearRect(0, 0, canvas.width, canvas.height);
    pdfDoc = null;
    pageNum = 1;
}

// --- 4. INITIALIZATION & EVENT LISTENERS ---
document.addEventListener('DOMContentLoaded', () => {
    // Delete Confirmation Button
    const confirmDeleteBtn = document.getElementById('confirmDeleteBtn');
    if (confirmDeleteBtn) {
        confirmDeleteBtn.addEventListener('click', function () {
            if (deleteTargetForm && deleteTargetInput) {
                deleteTargetInput.value = deleteTargetValue;
                deleteTargetForm.submit();
            }
        });
    }

    // Close Delete Modal on click outside
    const deleteModal = document.getElementById('deleteModal');
    if (deleteModal) {
        deleteModal.addEventListener('click', function (e) {
            if (e.target === this) closeDeleteModal();
        });
    }

    // Close PDF Modal on outside click
    window.addEventListener('click', function (event) {
        const pdfModal = document.getElementById('pdfModal');
        if (pdfModal && event.target === pdfModal) {
            closePdfModal();
        }
    });

    // Sidebar Responsive Toggle Logic
    const sidebar = document.getElementById('sidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const dashboardLayout = document.querySelector('.dashboard-layout');

    const isMobile = window.innerWidth <= 768;
    const storedState = localStorage.getItem('sidebarCollapsed');

    if (dashboardLayout) {
        if (storedState === 'true' || (isMobile && storedState === null)) {
            dashboardLayout.classList.add('sidebar-collapsed');
        }
    }

    if (sidebarToggle && dashboardLayout) {
        sidebarToggle.addEventListener('click', function (e) {
            e.stopPropagation();
            dashboardLayout.classList.toggle('sidebar-collapsed');
            localStorage.setItem('sidebarCollapsed', dashboardLayout.classList.contains('sidebar-collapsed'));
        });
    }

    document.addEventListener('click', function (e) {
        if (window.innerWidth <= 768 && dashboardLayout && !dashboardLayout.classList.contains('sidebar-collapsed')) {
            if (sidebar && sidebarToggle && !sidebar.contains(e.target) && !sidebarToggle.contains(e.target)) {
                dashboardLayout.classList.add('sidebar-collapsed');
                localStorage.setItem('sidebarCollapsed', 'true');
            }
        }
    });

    // Enforce 1.5 MB PDF size validation client-side
    document.addEventListener('change', function (e) {
        if (e.target && e.target.matches('input[type="file"][accept=".pdf"]')) {
            const input = e.target;
            if (input.files && input.files[0]) {
                const file = input.files[0];
                const maxSizeBytes = 1.5 * 1024 * 1024;
                if (file.size > maxSizeBytes) {
                    alert('Ukuran file PDF terlalu besar! Maksimal ukuran file adalah 1.5 MB. Silakan kompres terlebih dahulu.');
                    input.value = '';
                }
            }
        }
    });
});
