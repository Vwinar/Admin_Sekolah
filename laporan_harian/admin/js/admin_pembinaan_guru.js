/**
 * Admin Pembinaan Guru Handlers for Eduvay Laporan Harian
 */

function openDeleteModal(id, teacherName) {
    const deleteIdInput = document.getElementById('delete_id');
    const displayTeacher = document.getElementById('delete_teacher_name');
    const deleteModal = document.getElementById('deleteModal');
    if (deleteIdInput) deleteIdInput.value = id;
    if (displayTeacher) displayTeacher.innerText = teacherName;
    if (deleteModal) deleteModal.style.display = 'flex';
}

function closeDeleteModal() {
    const deleteModal = document.getElementById('deleteModal');
    if (deleteModal) deleteModal.style.display = 'none';
}

function printCoaching(id) {
    window.open('../print/get_pembinaan_print.php?id=' + id, '_blank');
}

function updateTeacherInfo() {
    const select = document.getElementById('teacher_id');
    if (!select) return;
    const selectedOption = select.options[select.selectedIndex];
    if (select.value && selectedOption) {
        const nipInput = document.getElementById('teacher_nip');
        if (nipInput) nipInput.value = selectedOption.getAttribute('data-nip') || '';
        
        const subject = selectedOption.getAttribute('data-subject') || '';
        const kelas = selectedOption.getAttribute('data-class') || '';

        const subjSelect = document.getElementById('teacher_subject');
        if (subjSelect) {
            for (let i = 0; i < subjSelect.options.length; i++) {
                if (subjSelect.options[i].value === subject) { subjSelect.selectedIndex = i; break; }
            }
        }

        const clsSelect = document.getElementById('teacher_class');
        if (clsSelect) {
            for (let i = 0; i < clsSelect.options.length; i++) {
                if (clsSelect.options[i].value === kelas) { clsSelect.selectedIndex = i; break; }
            }
        }
    } else {
        const nipInput = document.getElementById('teacher_nip');
        if (nipInput) nipInput.value = '';
    }
}

function addProgramRow(activity = '', topic = '', indicator = '', schedule = '', pic = '') {
    const tbody = document.getElementById('programTableBody');
    if (!tbody) return;
    const row = tbody.insertRow();
    row.innerHTML = `
        <td><input type="text" class="prog-activity" value="${activity}" placeholder="Lokus"></td>
        <td><input type="text" class="prog-topic" value="${topic}" placeholder="Materi"></td>
        <td><input type="text" class="prog-indicator" value="${indicator}" placeholder="Indikator"></td>
        <td><input type="text" class="prog-schedule" value="${schedule}" placeholder="Jadwal"></td>
        <td><input type="text" class="prog-pic" value="${pic}" placeholder="PIC"></td>
        <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
    `;
}

function addProgressRow(date = '', activity = '', process = '', progress = '', obstacles = '') {
    const tbody = document.getElementById('progressTableBody');
    if (!tbody) return;
    const row = tbody.insertRow();
    row.innerHTML = `
        <td><input type="date" class="prog-date" value="${date}"></td>
        <td><input type="text" class="prog-activity-name" value="${activity}" placeholder="Kegiatan"></td>
        <td><textarea class="prog-process" rows="1">${process}</textarea></td>
        <td><textarea class="prog-progress" rows="1">${progress}</textarea></td>
        <td><textarea class="prog-obstacles" rows="1">${obstacles}</textarea></td>
        <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
    `;
}

function collectProgramData() {
    const rows = document.querySelectorAll('#programTableBody tr');
    const data = [];
    rows.forEach(row => {
        const act = row.querySelector('.prog-activity');
        const top = row.querySelector('.prog-topic');
        const ind = row.querySelector('.prog-indicator');
        const sch = row.querySelector('.prog-schedule');
        const pic = row.querySelector('.prog-pic');
        if (act && top && ind && sch && pic) {
            data.push({
                activity: act.value,
                topic: top.value,
                indicator: ind.value,
                schedule: sch.value,
                pic: pic.value
            });
        }
    });
    return JSON.stringify(data);
}

function collectProgressData() {
    const rows = document.querySelectorAll('#progressTableBody tr');
    const data = [];
    rows.forEach(row => {
        const dt = row.querySelector('.prog-date');
        const act = row.querySelector('.prog-activity-name');
        const prc = row.querySelector('.prog-process');
        const prg = row.querySelector('.prog-progress');
        const obs = row.querySelector('.prog-obstacles');
        if (dt && act && prc && prg && obs) {
            data.push({
                date: dt.value,
                activity: act.value,
                process: prc.value,
                progress: prg.value,
                obstacles: obs.value
            });
        }
    });
    return JSON.stringify(data);
}

document.addEventListener('DOMContentLoaded', () => {
    // Competency Checkboxes
    document.querySelectorAll('.competency-check').forEach(cb => {
        cb.addEventListener('change', function () {
            const checked = Array.from(document.querySelectorAll('.competency-check:checked')).map(c => c.value);
            const focusInput = document.getElementById('competency_focus');
            if (focusInput) focusInput.value = checked.join(', ');
        });
    });

    // Form submission collector
    const coachingForm = document.getElementById('coachingForm');
    if (coachingForm) {
        coachingForm.addEventListener('submit', function () {
            const progInput = document.getElementById('program_data');
            const prgInput = document.getElementById('progress_data');
            if (progInput) progInput.value = collectProgramData();
            if (prgInput) prgInput.value = collectProgressData();
        });
    }

    // Teacher select change listener
    const teacherSelect = document.getElementById('teacher_id');
    if (teacherSelect) {
        teacherSelect.addEventListener('change', updateTeacherInfo);
    }

    // Initialize Existing Data if in Edit/Add view
    if (typeof window.initialCoachingData !== 'undefined') {
        const isEdit = window.initialCoachingIsEdit;
        if (!isEdit) updateTeacherInfo();

        const programData = window.initialCoachingData.program_data || [];
        if (programData.length > 0) {
            programData.forEach(p => addProgramRow(p.activity, p.topic, p.indicator, p.schedule, p.pic));
        } else if (document.getElementById('programTableBody')) {
            addProgramRow();
        }

        const progressData = window.initialCoachingData.progress_data || [];
        if (progressData.length > 0) {
            progressData.forEach(p => addProgressRow(p.date, p.activity, p.process, p.progress, p.obstacles));
        } else if (document.getElementById('progressTableBody')) {
            addProgressRow();
        }
    }

    // Outside click for delete modal
    window.addEventListener('click', function (e) {
        const deleteModal = document.getElementById('deleteModal');
        if (deleteModal && e.target === deleteModal) closeDeleteModal();
    });
});
