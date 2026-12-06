/**
 * Admin Administrasi Data Management Handlers for Eduvay Laporan Harian
 */

function openDeleteModal(id) {
    const deleteIdInput = document.getElementById('delete_id');
    const deleteModal = document.getElementById('deleteModal');
    if (deleteIdInput) deleteIdInput.value = id;
    if (deleteModal) deleteModal.style.display = 'flex';
}

function closeDeleteModal() {
    const deleteModal = document.getElementById('deleteModal');
    if (deleteModal) deleteModal.style.display = 'none';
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

        const renderContext = {
            canvasContext: ctx,
            viewport: viewport
        };
        const renderTask = page.render(renderContext);

        renderTask.promise.then(function () {
            pageRendering = false;
            if (pageNumPending !== null) {
                renderPage(pageNumPending);
                pageNumPending = null;
            }
        });
    });

    const pageNumEl = document.getElementById('page_num');
    if (pageNumEl) pageNumEl.textContent = num;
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
        for (let i = 0; i < len; i++) {
            bytes[i] = binaryString.charCodeAt(i);
        }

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

// Category Logic for SK
function handleCategoryChange(select) {
    const input = document.getElementById('field_category');
    if (!input) return;
    if (select.value === 'Lainnya') {
        input.style.display = 'block';
        input.value = '';
        input.focus();
    } else {
        input.style.display = 'none';
        input.value = select.value;
    }
}

// Mutation Logic
function handleMutationType(select) {
    const val = select.value;
    const fromEl = document.getElementById('field_from_school');
    const toEl = document.getElementById('field_to_school');

    const studentIdEl = document.getElementById('field_student_id');
    const studentNameEl = document.getElementById('field_student_name');

    if (fromEl && toEl) {
        const fromInput = fromEl.closest('.form-group');
        const toInput = toEl.closest('.form-group');

        const idInput = studentIdEl ? studentIdEl.closest('.form-group') : null;
        const nameInput = studentNameEl ? studentNameEl.closest('.form-group') : null;

        if (val === 'masuk') {
            if (fromInput) fromInput.style.display = 'block';
            if (toInput) toInput.style.display = 'none';
            if (idInput) idInput.style.display = 'none';
            if (nameInput) nameInput.style.display = 'block';
            if (studentIdEl) studentIdEl.value = '';
        } else if (val === 'keluar') {
            if (fromInput) fromInput.style.display = 'none';
            if (toInput) toInput.style.display = 'block';
            if (idInput) idInput.style.display = 'block';
            if (nameInput) nameInput.style.display = 'none';
            if (studentNameEl) studentNameEl.value = '';
        } else {
            if (fromInput) fromInput.style.display = 'none';
            if (toInput) toInput.style.display = 'none';
            if (idInput) idInput.style.display = 'block';
            if (nameInput) nameInput.style.display = 'none';
        }
    }
}

function openModal(mode, data = null) {
    const modal = document.getElementById('dataModal');
    const modalTitle = document.getElementById('modalTitle');
    const formAction = document.getElementById('formAction');
    const dataId = document.getElementById('dataId');
    if (!modal) return;

    modal.style.display = 'block';
    if (mode === 'add') {
        if (modalTitle) modalTitle.innerText = 'Tambah Data';
        if (formAction) formAction.value = 'add';
        if (dataId) dataId.value = '';
        
        document.querySelectorAll('.form-control').forEach(el => {
            if (el.tagName === 'SELECT') {
                el.selectedIndex = 0;
            } else {
                el.value = '';
            }
        });

        const catInput = document.getElementById('field_category');
        const catSelect = document.getElementById('field_category_select');
        if (catInput && catSelect) {
            catInput.style.display = 'none';
            catSelect.value = '';
        }

        document.querySelectorAll('[id^="file_hint_"]').forEach(el => el.innerText = '');

        const dateField = document.querySelector('input[type="date"]');
        if (dateField) dateField.valueAsDate = new Date();
    } else {
        if (modalTitle) modalTitle.innerText = 'Edit Data';
        if (formAction) formAction.value = 'edit';
        if (dataId && data) dataId.value = data.id || '';

        const fields = window.adminManageFields || [];
        const type = window.adminManageType || '';

        fields.forEach(f => {
            const fieldEl = document.getElementById('field_' + f);
            if (fieldEl && data) {
                fieldEl.value = data[f] || '';

                if (f === 'category' && type === 'sk') {
                    const catVal = data[f];
                    const catSelect = document.getElementById('field_' + f + '_select');
                    const catInput = document.getElementById('field_' + f);
                    if (catSelect && catInput) {
                        if (['SK Berkala', 'SK-KP', 'SKPBM'].includes(catVal)) {
                            catSelect.value = catVal;
                            catInput.style.display = 'none';
                        } else {
                            catSelect.value = 'Lainnya';
                            catInput.style.display = 'block';
                            catInput.value = catVal;
                        }
                    }
                }

                if (f === 'title' && ['ktsp', 'admin_guru', 'pemetaan_sk_kd'].includes(type)) {
                    const titleVal = data[f];
                    const titleSelect = document.getElementById('field_' + f + '_select');
                    const titleInput = document.getElementById('field_' + f);
                    if (titleSelect && titleInput) {
                        let optionExists = false;
                        for (let i = 0; i < titleSelect.options.length; i++) {
                            if (titleSelect.options[i].value === titleVal) {
                                optionExists = true;
                                break;
                            }
                        }

                        if (optionExists) {
                            titleSelect.value = titleVal;
                            titleInput.style.display = 'none';
                        } else {
                            titleSelect.value = 'Lainnya';
                            titleInput.style.display = 'block';
                            titleInput.value = titleVal;
                        }
                    }
                }

                if (f.indexOf('file') !== -1 || f === 'proof_file') {
                    const hintEl = document.getElementById('file_hint_' + f);
                    if (hintEl && data[f]) hintEl.innerText = 'File: ' + data[f].split('/').pop();
                }
            }
        });
    }

    const typeSelect = document.getElementById('field_type');
    if (typeSelect && typeof handleMutationType === 'function') {
        handleMutationType(typeSelect);
    }
}

function closeModal() {
    const modal = document.getElementById('dataModal');
    if (modal) modal.style.display = 'none';
}

function updateClassTeacher(className) {
    const teacherSelect = document.getElementById('field_related_user_id');
    const classTeacherMap = window.classTeacherMap || {};
    if (teacherSelect && classTeacherMap[className]) {
        teacherSelect.value = classTeacherMap[className];
    } else if (teacherSelect) {
        teacherSelect.value = "";
    }
}

function handleSelectManual(select, inputId) {
    const input = document.getElementById(inputId);
    if (!input) return;
    if (select.value === 'Lainnya') {
        input.style.display = 'block';
        input.value = '';
        input.focus();
    } else {
        input.style.display = 'none';
        input.value = select.value;
    }
}

document.addEventListener('DOMContentLoaded', () => {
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

    // Close on outside click
    window.addEventListener('click', function (event) {
        const modal = document.getElementById('dataModal');
        const pdfModal = document.getElementById('pdfModal');
        const deleteModal = document.getElementById('deleteModal');

        if (modal && event.target === modal) closeModal();
        if (pdfModal && event.target === pdfModal) closePdfModal();
        if (deleteModal && event.target === deleteModal) closeDeleteModal();
    });
});
