<!-- FORM TAB 1: RENCANA HARI INI -->
<form method="POST" enctype="multipart/form-data" id="tab1"
    class="tab-content <?= $activeTab == 'tab1' ? 'active' : '' ?>">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
    <input type="hidden" name="save_section" value="tab1">

    <h3 class="mb-2">Form Input Rencana</h3>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
        <div class="form-group">
            <label class="form-label">Tanggal</label>
            <input type="date" name="plan_date" class="form-control"
                value="<?= htmlspecialchars($reportData['plan_date'] ?? date('Y-m-d')) ?>" required>
        </div>
        <div class="form-group">
            <label class="form-label">Jam Ke / Waktu</label>
            <select name="plan_time" class="form-control" required>
                <option value="">- Pilih Jam -</option>
                <?php for ($i = 1; $i <= 8; $i++): ?>
                    <option value="Jam ke-<?= $i ?>" <?= ($reportData['plan_time'] ?? '') === "Jam ke-$i" ? 'selected' : '' ?>>
                        Jam ke-<?= $i ?>
                    </option>
                <?php endfor; ?>
            </select>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
        <div class="form-group">
            <label class="form-label">Mata Pelajaran</label>
            <select name="plan_subject" class="form-control" required>
                <option value="">- Pilih Mapel -</option>
                <?php foreach ($subjects as $s): ?>
                    <option value="<?= htmlspecialchars($s['name']) ?>" <?= ($reportData['plan_subject'] ?? '') === $s['name'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Kelas</label>
            <select name="plan_class" class="form-control" required>
                <option value="">- Pilih Kelas -</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= htmlspecialchars($c['name']) ?>" <?= ($reportData['plan_class'] ?? '') === $c['name'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-group">
        <label class="form-label">Topik Pembelajaran</label>
        <input type="text" name="plan_topic" class="form-control"
            value="<?= htmlspecialchars($reportData['plan_topic'] ?? '') ?>"
            placeholder="Contoh: Sistem Pernapasan Manusia" required>
    </div>

    <div class="form-group">
        <label class="form-label">Tujuan Pembelajaran</label>
        <textarea name="plan_learning_objective" class="form-control" rows="3" required
            placeholder="Contoh: Siswa mampu memahami dan menjelaskan proses pernapasan..."><?= htmlspecialchars($reportData['plan_learning_objective'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
        <label class="form-label">Metode/Model Pembelajaran</label>
        <select name="plan_method" class="form-control" required>
            <option value="">- Pilih Metode -</option>
            <?php
            $methods = ['PJBL', 'Diskusi', 'Ceramah', 'Eksperimen', 'Demonstrasi', 'Role Playing', 'Discovery Learning', 'Problem Based Learning'];
            foreach ($methods as $method):
                ?>
                <option value="<?= $method ?>" <?= ($reportData['plan_method_type'] ?? '') === $method ? 'selected' : '' ?>>
                    <?= $method ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <!-- Custom Style untuk Checkbox Grid -->
    <style>
        .custom-checkbox-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            /* Default 2 kolom (Mobile) */
            gap: 0.75rem;
            margin-top: 0.5rem;
        }

        @media (min-width: 768px) {
            .custom-checkbox-grid {
                grid-template-columns: repeat(4, 1fr);
                /* 4 Kolom di Desktop */
            }
        }

        .checkbox-item-label {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.875rem;
            background: #fff;
            border: 1px solid #e4e7e9;
            padding: 0.5rem 0.75rem;
            border-radius: 0.375rem;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .checkbox-item-label:hover {
            background: #f4f6f8;
            border-color: #cdced1;
        }

        .checkbox-item-label input[type="checkbox"] {
            accent-color: var(--primary);
            width: 1rem;
            height: 1rem;
        }
    </style>

    <div class="form-group">
        <label class="form-label">Media/Alat yang Digunakan</label>
        <div class="custom-checkbox-grid">
            <?php
            $media_options = ['Proyektor', 'Laptop', 'Alat Praktikum', 'Whiteboard', 'Video/Film', 'Modul/Buku', 'Internet'];
            $selected_media = explode(',', $reportData['plan_media_used'] ?? '');
            foreach ($media_options as $media):
                ?>
                <label class="checkbox-item-label">
                    <input type="checkbox" name="plan_media[]" value="<?= $media ?>" <?= in_array($media, $selected_media) ? 'checked' : '' ?>>
                    <span><?= $media ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="form-group">
        <label class="form-label">Penilaian yang Digunakan</label>
        <div class="custom-checkbox-grid">
            <?php
            $assessment_options = ['Kuis', 'Observasi', 'Tugas', 'Presentasi', 'Praktik', 'Portofolio'];
            $selected_assessment = explode(',', $reportData['plan_assessment_used'] ?? '');
            foreach ($assessment_options as $assessment):
                ?>
                <label class="checkbox-item-label">
                    <input type="checkbox" name="plan_assessment[]" value="<?= $assessment ?>" <?= in_array($assessment, $selected_assessment) ? 'checked' : '' ?>>
                    <span><?= $assessment ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- MOVED FROM TAB 2: Upload Modul Ajar -->
    <div class="form-group"
        style="background: #f4f6f8; padding: 1rem; border-radius: 0.5rem; border: 1px dashed #cdced1;">
        <label class="form-label">Upload Modul Ajar (PDF) - <small>Opsional · Maks. 1,5 MB</small></label>

        <input type="hidden" name="delete_module_file" id="delete_module_file" value="0">

        <?php if (!empty($reportData['module_file'])): ?>
            <div id="existing_file_preview"
                style="display: flex; align-items: center; gap: 10px; margin-bottom: 0.5rem; background: white; padding: 6px 10px; border-radius: 6px; border: 1px solid #e4e7e9; width: fit-content;">
                <span style="font-size: 0.8125rem; color: #1b6c80;"><i class="fas fa-file-pdf" aria-hidden="true"></i> File saat ini: <a href="javascript:void(0)"
                        onclick="previewExistingPdf(<?= htmlspecialchars(json_encode('../uploads/' . basename($reportData['module_file'])), ENT_QUOTES) ?>)"
                        style="font-weight: 500; text-decoration: underline; color: #1b6c80;">Lihat PDF</a></span>
                <button type="button" class="btn btn-sm btn-danger" onclick="markFileForDeletion()"
                    style="padding: 2px 8px; font-size: 0.75rem; border-radius: 4px; background: #ffedea; color: #831c1e; border: 1px solid #fecaca; cursor: pointer;"
                    title="Hapus File">
                    <i class="fas fa-xmark" aria-hidden="true"></i> Hapus
                </button>
            </div>
            <div id="delete_file_msg" style="display: none; color: #831c1e; font-size: 0.8125rem; margin-bottom: 0.5rem;">
                <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> File akan dihapus saat disimpan.
                <button type="button" onclick="undoDeleteFile()"
                    style="background:none; border:none; text-decoration:underline; color:#1b6c80; cursor:pointer; font-size:0.8125rem; margin-left:5px;">Batal</button>
            </div>
        <?php endif; ?>

        <input type="file" name="module_file" id="module_input" class="form-control" accept=".pdf"
            onchange="previewPdfUpload(this)">
        <div id="pdf_preview_container"
            style="display:none; margin-top:10px; border: 1px solid #e2e8f0; border-radius: 0.5rem; overflow: hidden;">
            <div
                style="background: #f1f5f9; padding: 0.5rem 1rem; font-size: 0.75rem; font-weight: 600; color: #64748b; border-bottom: 1px solid #e2e8f0;">
                Preview PDF Baru
                <button type="button" onclick="clearFileUpload()"
                    style="float: right; color: #c4242a; background: none; border: none; cursor: pointer; font-weight: bold;" aria-label="Hapus file"><i class="fas fa-xmark" aria-hidden="true"></i>
                    Batal Upload</button>
            </div>
            <div id="pdf_renderer_container"
                style="width:100%; height:400px; overflow-y:auto; display:flex; justify-content:center; background:#525659; align-items:center; padding: 1rem;">
                <div id="pdf_loading_text" style="color:white; display:none;">Memproses file...</div>
                <canvas id="pdf_preview_canvas"
                    style="box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); max-width: 100%;"></canvas>
            </div>
        </div>
    </div>

    <script>
        function markFileForDeletion() {
            document.getElementById('delete_module_file').value = '1';
            const preview = document.getElementById('existing_file_preview');
            if (preview) preview.style.display = 'none';
            const msg = document.getElementById('delete_file_msg');
            if (msg) msg.style.display = 'block';
        }
        function undoDeleteFile() {
            document.getElementById('delete_module_file').value = '0';
            const preview = document.getElementById('existing_file_preview');
            if (preview) preview.style.display = 'flex';
            const msg = document.getElementById('delete_file_msg');
            if (msg) msg.style.display = 'none';
        }
        function clearFileUpload() {
            const input = document.getElementById('module_input');
            input.value = '';
            document.getElementById('pdf_preview_container').style.display = 'none';
        }
    </script>

    <div class="form-group">
        <label class="form-label">Catatan Khusus (Opsional)</label>
        <textarea name="plan_notes" class="form-control" rows="2"
            placeholder="Misal: Ada siswa inklusi yang perlu pendampingan khusus..."><?= htmlspecialchars($reportData['plan_notes'] ?? '') ?></textarea>
    </div>

    <div style="display: flex; justify-content: flex-end; gap: 0.75rem; flex-wrap: wrap;">
        <button type="submit" name="stay_on_tab" value="1" class="btn chip-btn chip-btn-blue" style="width: auto;">
            <i class="fas fa-floppy-disk" aria-hidden="true"></i>
            <span class="btn-text">Simpan Rencana</span>
        </button>
        <button type="submit" name="stay_on_tab" value="0" class="btn chip-btn chip-btn-neutral" style="width: auto;">
            <span class="btn-text">Simpan &amp; Lanjut ke KBM Hari Ini</span>
            <i class="fas fa-arrow-right" aria-hidden="true"></i>
        </button>
    </div>
</form>