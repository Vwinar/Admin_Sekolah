<?php
session_start();

$school_name = "Eduvay — Platform Sekolah Terpadu";
$school_logo_path = "";

// === SAAS: Muat daftar sekolah dari superadmin.db ===
$registered_schools = [];
$superadmin_db = __DIR__ . '/saas_data/superadmin.db';
if (file_exists($superadmin_db)) {
    try {
        $sdb = new PDO('sqlite:' . $superadmin_db);
        $sdb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $stmt = $sdb->query("SELECT school_code, school_name, school_level, school_address FROM schools WHERE status = 'active' ORDER BY school_name");
        $registered_schools = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) { /* silent */ }
}
// === END SAAS ===

// Fallback: jika tidak ada sekolah terdaftar, ambil dari DB lama
if (empty($registered_schools)) {
    $db_file = __DIR__ . '/laporan_harian/database/laporan.db';
    if (file_exists($db_file)) {
        try {
            $db = new PDO('sqlite:' . $db_file);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $stmt = $db->query('SELECT school_name, school_logo FROM settings WHERE id = 1');
            $settings = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($settings) {
                if (!empty($settings['school_name'])) {
                    $school_name = $settings['school_name'];
                }
                $raw_logo = $settings['school_logo'] ?? '';
                if ($raw_logo) {
                    if (strpos($raw_logo, '../') === 0) {
                        $raw_logo = substr($raw_logo, 3);
                    }
                    if (file_exists(__DIR__ . '/laporan_harian/' . $raw_logo)) {
                        $school_logo_path = 'laporan_harian/' . $raw_logo;
                    } elseif (file_exists(__DIR__ . '/' . $raw_logo)) {
                        $school_logo_path = $raw_logo;
                    }
                }
            }
        } catch (Exception $e) {
            // Fallback silently
        }
    }
}

$active_school_count = count($registered_schools);
$display_school_label = $active_school_count === 1
    ? $registered_schools[0]['school_name']
    : ($active_school_count > 1 ? ($active_school_count . ' Sekolah Aktif') : $school_name);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/config/pwa_head.php'; ?>
    <title><?= htmlspecialchars($school_name) ?> — Eduvay</title>
    <meta name="description" content="Eduvay menyatukan presensi GPS guru, jurnal mengajar harian, program literasi siswa, dan supervisi kepala sekolah dalam satu portal terpadu.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* =========================================================
           EDUVAY — STONE & BLUEPRINT (Anti-Slop Split Stage System)
           ========================================================= */
        :root {
            --bg: #dfdedb;
            --surface: #d3d2ce;
            --surface-soft: #eae9e6;
            --surface-white: #f5f4f1;
            --ink: #26251e;
            --muted: #5f5d55;
            --accent: #2456d6;
            --accent-hover: #1c44ad;
            --accent-soft: #d7e2f8;
            --accent-border: #9db7f0;
            --accent-ink: #ffffff;
            --ok: #1f6f50;
            --ok-soft: #d5e8df;
            --radius: 6px;
            --margin: clamp(20px, 4vw, 48px);
            --step-small: clamp(0.8125rem, 0.79rem + 0.1vw, 0.875rem);
            --step-body: clamp(1rem, 0.96rem + 0.2vw, 1.125rem);
            --step-lead: clamp(1.25rem, 1.1rem + 0.6vw, 1.5rem);
            --step-head: clamp(1.85rem, 1.4rem + 2vw, 2.75rem);
            --step-display: clamp(2.35rem, 1.6rem + 3.4vw, 4.1rem);
        }

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--bg);
            color: var(--ink);
            font-size: var(--step-body);
            line-height: 1.55;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        button {
            font-family: inherit;
            cursor: pointer;
        }

        :focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        /* ── Navigation (Plain Bar, No Glass/Chrome) ── */
        .site-header {
            position: sticky;
            top: 0;
            z-index: 60;
            background: var(--bg);
            padding: 16px var(--margin);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
        }

        .site-header.scrolled {
            background: var(--surface-soft);
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-weight: 800;
            font-size: 1.25rem;
            letter-spacing: -0.03em;
            color: var(--ink);
        }

        .brand-mark {
            width: 34px;
            height: 34px;
            border-radius: var(--radius);
            background: var(--ink);
            color: var(--bg);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            overflow: hidden;
            flex-shrink: 0;
        }

        .brand-mark img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 28px;
            list-style: none;
        }

        .nav-links a {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--muted);
            transition: color 0.16s ease;
        }

        .nav-links a:hover {
            color: var(--ink);
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .menu-btn {
            display: none;
            width: 40px;
            height: 40px;
            border-radius: var(--radius);
            border: 1.5px solid var(--surface);
            background: var(--surface-soft);
            color: var(--ink);
            font-size: 1rem;
            align-items: center;
            justify-content: center;
        }

        /* ── Buttons (Flat, One Radius: md 6px) ── */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            height: 46px;
            padding: 0 20px;
            border-radius: var(--radius);
            font-size: 0.95rem;
            font-weight: 700;
            letter-spacing: -0.01em;
            border: 1.5px solid transparent;
            transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease, transform 0.14s ease;
            white-space: nowrap;
        }

        .btn:active {
            transform: translateY(1px);
        }

        .btn-accent {
            background: var(--accent);
            border-color: var(--accent);
            color: var(--accent-ink);
        }

        .btn-accent:hover {
            background: var(--accent-hover);
            border-color: var(--accent-hover);
        }

        .btn-soft {
            background: var(--accent-soft);
            border-color: var(--accent-border);
            color: var(--accent);
        }

        .btn-soft:hover {
            background: #c7d8f6;
            border-color: var(--accent);
        }

        .btn-ghost {
            background: var(--surface-soft);
            border-color: #b9b7b0;
            color: var(--ink);
        }

        .btn-ghost:hover {
            background: var(--surface);
            border-color: var(--ink);
        }

        .btn-sm {
            height: 38px;
            padding: 0 14px;
            font-size: 0.875rem;
        }

        /* ── Hero: Split Stage (50/50 Desktop) ── */
        .hero {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            min-height: calc(100svh - 70px);
        }

        .hero-copy {
            padding: clamp(48px, 7vh, 88px) var(--margin) 56px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            max-width: 660px;
        }

        .hero-title {
            font-size: var(--step-display);
            font-weight: 800;
            line-height: 1.04;
            letter-spacing: -0.035em;
            color: var(--ink);
            margin-bottom: 24px;
            max-width: 14ch;
        }

        .hero-lead {
            font-size: var(--step-lead);
            font-weight: 400;
            line-height: 1.5;
            color: var(--ink);
            max-width: 38ch;
            margin-bottom: 32px;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
            margin-bottom: 36px;
        }

        .hero-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 24px;
            font-size: var(--step-small);
            color: var(--muted);
            font-weight: 600;
        }

        .hero-meta span {
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .hero-meta i {
            color: var(--accent);
        }

        /* ── Hero Right Stage (Flat Stone Field + Live Product UI) ── */
        .hero-stage {
            background: var(--surface);
            padding: clamp(28px, 4vw, 52px);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* ── Product Interface Fragment (data-ui) ── */
        .ui-frame {
            width: 100%;
            max-width: 520px;
            background: var(--surface-white);
            border: 1px solid #c2c0b8;
            border-radius: var(--radius);
            overflow: hidden;
            color: var(--ink);
        }

        .ui-bar {
            background: var(--surface-soft);
            padding: 12px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            border-bottom: 1px solid #d5d3cc;
        }

        .ui-bar-title {
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--ink);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .ui-status-tag {
            font-size: 0.75rem;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: var(--radius);
            background: var(--ok-soft);
            color: var(--ok);
            font-variant-numeric: tabular-nums;
        }

        .ui-body {
            padding: 18px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .ui-metrics {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
        }

        .ui-metric {
            background: var(--surface-soft);
            border-radius: var(--radius);
            padding: 12px;
        }

        .ui-metric-val {
            font-size: 1.35rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--ink);
            font-variant-numeric: tabular-nums;
            line-height: 1.2;
        }

        .ui-metric-val.accent {
            color: var(--accent);
        }

        .ui-metric-lbl {
            font-size: 0.78rem;
            color: var(--muted);
            margin-top: 3px;
            font-weight: 500;
        }

        .ui-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85rem;
        }

        .ui-table th {
            text-align: left;
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--muted);
            padding: 8px 10px;
            border-bottom: 1px solid #d5d3cc;
        }

        .ui-table td {
            padding: 10px;
            border-bottom: 1px solid #e6e4de;
            font-variant-numeric: tabular-nums;
        }

        .ui-table tr:last-child td {
            border-bottom: none;
        }

        .ui-pill {
            display: inline-block;
            padding: 2px 8px;
            border-radius: var(--radius);
            font-size: 0.75rem;
            font-weight: 700;
        }

        .ui-pill-ok {
            background: var(--ok-soft);
            color: var(--ok);
        }

        .ui-pill-blue {
            background: var(--accent-soft);
            color: var(--accent);
        }

        /* ── Section 1: Modul (Fixed Output, Live Controls) ── */
        .split-section {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            margin-top: clamp(80px, 10vh, 140px);
        }

        .sticky-stage {
            position: sticky;
            top: 70px;
            height: calc(100svh - 70px);
            background: var(--surface);
            padding: clamp(24px, 4vw, 48px);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }

        .stage-panel {
            width: 100%;
            max-width: 460px;
            transition: opacity 0.22s ease, transform 0.22s ease;
        }

        .stage-panel.fading {
            opacity: 0;
            transform: translateY(6px);
        }

        .reading-col {
            padding: clamp(48px, 6vw, 84px) var(--margin);
            max-width: 620px;
        }

        .section-heading {
            font-size: var(--step-head);
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -0.03em;
            color: var(--ink);
            margin-bottom: 16px;
        }

        .section-intro {
            color: var(--muted);
            margin-bottom: 48px;
            max-width: 44ch;
        }

        .capability-list {
            display: flex;
            flex-direction: column;
            gap: 44px;
        }

        .capability-item {
            padding: 20px;
            border-radius: var(--radius);
            background: transparent;
            transition: background-color 0.2s ease;
        }

        .capability-item.active {
            background: var(--surface-soft);
        }

        .capability-item h3 {
            font-size: 1.4rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1.2;
            margin-bottom: 10px;
            color: var(--ink);
        }

        .capability-item p {
            color: var(--ink);
            margin-bottom: 16px;
            max-width: 44ch;
        }

        .capability-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        /* ── Section 2: Alur Kerja (Drag Through the Stages) ── */
        .stages-section {
            margin-top: clamp(96px, 12vh, 160px);
            background: var(--surface-soft);
        }

        .stages-split {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            min-height: 68svh;
        }

        .stages-left {
            padding: clamp(48px, 6vw, 80px) var(--margin);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 28px;
        }

        .stage-clause {
            font-size: clamp(2rem, 1.5rem + 2.4vw, 3.35rem);
            font-weight: 800;
            line-height: 1.06;
            letter-spacing: -0.03em;
            color: var(--ink);
            max-width: 15ch;
            transition: opacity 0.2s ease;
        }

        .stage-desc {
            font-size: var(--step-lead);
            color: var(--muted);
            max-width: 38ch;
            line-height: 1.5;
        }

        .stages-right {
            background: var(--surface);
            padding: clamp(32px, 5vw, 56px);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .stages-slider-bar {
            padding: 24px var(--margin) 36px;
            background: var(--surface-soft);
        }

        .stage-range {
            -webkit-appearance: none;
            appearance: none;
            width: 100%;
            height: 8px;
            border-radius: var(--radius);
            background: var(--surface);
            outline: none;
            cursor: pointer;
            margin-bottom: 18px;
        }

        .stage-range::-webkit-slider-thumb {
            -webkit-appearance: none;
            appearance: none;
            width: 28px;
            height: 28px;
            border-radius: var(--radius);
            background: var(--accent);
            border: 3px solid var(--surface-white);
            cursor: pointer;
        }

        .stage-range::-moz-range-thumb {
            width: 28px;
            height: 28px;
            border-radius: var(--radius);
            background: var(--accent);
            border: 3px solid var(--surface-white);
            cursor: pointer;
        }

        .stage-labels {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
        }

        .stage-label-btn {
            background: none;
            border: none;
            text-align: left;
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--muted);
            padding: 6px 0;
            transition: color 0.16s ease;
        }

        .stage-label-btn.active {
            color: var(--ink);
            font-weight: 800;
        }

        /* ── Section 3: Peran (Full-Width Contrast Break) ── */
        .roles-section {
            margin-top: clamp(96px, 12vh, 160px);
            padding: clamp(56px, 8vh, 96px) var(--margin);
            background: var(--surface);
        }

        .roles-header {
            max-width: 560px;
            margin-bottom: 48px;
        }

        .roles-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: clamp(24px, 3vw, 40px);
        }

        .role-col {
            background: var(--bg);
            border-radius: var(--radius);
            padding: 28px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 24px;
        }

        .role-col h3 {
            font-size: 1.35rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin-bottom: 10px;
        }

        .role-col p {
            color: var(--muted);
            font-size: 0.95rem;
            margin-bottom: 18px;
        }

        .role-points {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 10px;
            font-size: 0.92rem;
            color: var(--ink);
        }

        .role-points li {
            display: flex;
            align-items: baseline;
            gap: 10px;
        }

        .role-points i {
            color: var(--accent);
            font-size: 0.8rem;
            flex-shrink: 0;
        }

        .role-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        /* ── Section 4: CTA (A Plain Sentence, One Action) ── */
        .cta-section {
            padding: clamp(100px, 18vh, 170px) var(--margin) clamp(88px, 14vh, 140px);
            max-width: 720px;
        }

        .cta-sentence {
            font-size: clamp(1.35rem, 1.15rem + 0.8vw, 1.75rem);
            font-weight: 600;
            line-height: 1.45;
            letter-spacing: -0.015em;
            color: var(--ink);
            max-width: 34ch;
            margin-bottom: 24px;
        }

        .cta-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 14px;
        }

        /* ── Footer (Architectural Ink Close) ── */
        .site-footer {
            background: var(--ink);
            color: var(--bg);
            padding: clamp(56px, 8vh, 88px) var(--margin) 36px;
        }

        .footer-top {
            display: grid;
            grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
            gap: 48px;
            margin-bottom: 56px;
        }

        .footer-wordmark {
            font-size: clamp(2.5rem, 4.5vw, 4.2rem);
            font-weight: 800;
            letter-spacing: -0.04em;
            line-height: 1;
            margin-bottom: 18px;
            color: var(--surface-white);
        }

        .footer-note {
            color: #b7b5ad;
            max-width: 42ch;
            font-size: 0.95rem;
            line-height: 1.6;
        }

        .footer-nav {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .footer-nav a {
            font-size: clamp(1.35rem, 2.2vw, 1.9rem);
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--surface-white);
            transition: transform 0.16s ease, color 0.16s ease;
            display: inline-block;
        }

        .footer-nav a:hover {
            transform: translateX(8px);
            color: var(--accent-border);
        }

        .footer-bottom {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            padding-top: 24px;
            border-top: 1px solid rgba(223, 222, 219, 0.14);
            font-size: 0.85rem;
            color: #b7b5ad;
        }

        .footer-bottom a {
            color: var(--surface-white);
            text-decoration: underline;
            text-underline-offset: 3px;
        }

        .footer-superadmin {
            color: #7c7a72 !important;
            text-decoration: none !important;
            font-size: 0.8rem;
        }

        /* ── Subtle Reveal Motion ── */
        .reveal {
            opacity: 1;
            transform: none;
            transition: opacity 0.45s ease, transform 0.45s ease;
        }

        .js-ready .reveal {
            opacity: 0;
            transform: translateY(18px);
        }

        .js-ready .reveal.in-view {
            opacity: 1;
            transform: translateY(0);
        }

        @media (prefers-reduced-motion: reduce) {
            .js-ready .reveal {
                opacity: 1;
                transform: none;
                transition: none;
            }
            html {
                scroll-behavior: auto;
            }
        }

        /* ── Mobile Navigation Drawer ── */
        .mobile-drawer {
            display: none;
            position: fixed;
            inset: 68px 0 0 0;
            background: var(--bg);
            padding: 28px var(--margin);
            z-index: 55;
            flex-direction: column;
            gap: 20px;
        }

        .mobile-drawer.open {
            display: flex;
        }

        .mobile-drawer a {
            font-size: 1.5rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--ink);
        }

        .mobile-mod-tabs {
            display: none;
        }

        /* ── Responsive Breakpoints ── */
        @media (max-width: 960px) {
            .hero,
            .split-section,
            .stages-split,
            .roles-grid,
            .footer-top {
                grid-template-columns: 1fr;
            }

            .hero {
                min-height: auto;
            }

            .hero-copy {
                padding: 28px var(--margin) 24px;
            }

            .hero-title {
                max-width: none;
                font-size: clamp(2rem, 8vw, 2.65rem);
                margin-bottom: 16px;
            }

            .hero-lead {
                font-size: 1rem;
                margin-bottom: 22px;
            }

            .hero-actions {
                margin-bottom: 22px;
            }

            .hero-meta {
                gap: 8px;
                font-size: 0.78rem;
            }

            .hero-meta span {
                background: var(--surface-soft);
                padding: 5px 10px;
                border-radius: var(--radius);
            }

            .hero-stage {
                padding: 20px var(--margin) 28px;
            }

            .split-section {
                margin-top: 48px;
            }

            .sticky-stage {
                position: relative;
                top: 0;
                height: auto;
                padding: 22px var(--margin) 26px;
                gap: 14px;
            }

            .mobile-mod-tabs {
                display: grid;
                grid-template-columns: repeat(2, 1fr);
                gap: 8px;
                width: 100%;
                max-width: 460px;
            }

            .mobile-mod-tab {
                height: 40px;
                padding: 0 10px;
                border-radius: var(--radius);
                border: 1.5px solid #bfbdb6;
                background: var(--surface-soft);
                color: var(--ink);
                font-size: 0.82rem;
                font-weight: 700;
                transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease;
            }

            .mobile-mod-tab.active {
                background: var(--accent-soft);
                border-color: var(--accent);
                color: var(--accent);
            }

            .reading-col {
                padding: 32px var(--margin) 20px;
            }

            .section-intro {
                margin-bottom: 24px;
            }

            .capability-list {
                gap: 14px;
            }

            .capability-item {
                background: var(--surface-soft);
                padding: 18px;
            }

            .capability-item.active {
                background: var(--surface-white);
            }

            .capability-item h3 {
                font-size: 1.15rem;
            }

            .capability-item p {
                font-size: 0.92rem;
                margin-bottom: 14px;
            }

            .stages-section {
                margin-top: 52px;
            }

            .stages-split {
                min-height: auto;
            }

            .stages-left {
                padding: 32px var(--margin) 20px;
                gap: 16px;
            }

            .stage-clause {
                font-size: clamp(1.65rem, 6.8vw, 2.25rem);
                max-width: none;
            }

            .stage-desc {
                font-size: 0.98rem;
            }

            .stages-right {
                padding: 20px var(--margin);
            }

            .stages-slider-bar {
                padding: 18px var(--margin) 28px;
            }

            .stage-range::-webkit-slider-thumb {
                width: 34px;
                height: 34px;
            }

            .stage-range::-moz-range-thumb {
                width: 34px;
                height: 34px;
            }

            .stage-labels {
                grid-template-columns: repeat(2, 1fr);
                gap: 8px;
            }

            .stage-label-btn {
                background: var(--bg);
                border: 1.5px solid #c7c5be;
                border-radius: var(--radius);
                padding: 10px 12px;
                font-size: 0.85rem;
                text-align: center;
                min-height: 44px;
            }

            .stage-label-btn.active {
                background: var(--accent-soft);
                border-color: var(--accent);
                color: var(--accent);
            }

            .roles-section {
                margin-top: 52px;
                padding: 40px var(--margin);
            }

            .roles-header {
                margin-bottom: 24px;
            }

            .roles-grid {
                gap: 16px;
            }

            .role-col {
                padding: 20px;
                gap: 18px;
            }

            .role-col h3 {
                font-size: 1.18rem;
            }

            .role-actions .btn {
                flex: 1;
            }

            .cta-section {
                padding: 56px var(--margin) 52px;
            }

            .cta-sentence {
                font-size: 1.25rem;
                margin-bottom: 20px;
            }

            .site-footer {
                padding: 44px var(--margin) 28px;
            }

            .footer-top {
                gap: 28px;
                margin-bottom: 32px;
            }

            .footer-nav {
                display: grid;
                grid-template-columns: repeat(2, 1fr);
                gap: 12px 16px;
            }

            .footer-nav a {
                font-size: 1rem;
            }
        }

        @media (max-width: 720px) {
            .site-header {
                padding: 12px var(--margin);
            }

            .nav-links {
                display: none;
            }

            .menu-btn {
                display: inline-flex;
            }

            .hero-actions,
            .cta-row {
                flex-wrap: wrap;
                gap: 8px;
            }

            .hero-actions .btn,
            .cta-row .btn {
                flex: 1 1 140px;
                height: 44px;
                padding: 0 12px;
                font-size: 0.88rem;
            }

            .capability-controls {
                flex-wrap: wrap;
            }

            .capability-controls .btn {
                flex: 1 1 140px;
                padding: 0 10px;
                font-size: 0.84rem;
            }

            .ui-body {
                padding: 14px;
                gap: 12px;
            }

            .ui-metrics {
                grid-template-columns: repeat(3, 1fr);
                gap: 6px;
            }

            .ui-metric {
                padding: 9px 7px;
            }

            .ui-metric-val {
                font-size: 1rem;
            }

            .ui-metric-lbl {
                font-size: 0.72rem;
            }

            .ui-table {
                font-size: 0.82rem;
            }

            .ui-table th,
            .ui-table td {
                padding: 8px 6px;
            }

            .hero-stage .ui-table th:nth-child(2),
            .hero-stage .ui-table td:nth-child(2) {
                display: none;
            }
        }
    </style>
</head>
<body>

    <!-- Navigation -->
    <header class="site-header" id="siteHeader">
        <a href="#" class="brand">
            <span class="brand-mark">
                <?php if ($school_logo_path && file_exists($school_logo_path)): ?>
                    <img src="<?= htmlspecialchars($school_logo_path) ?>" alt="Logo <?= htmlspecialchars($school_name) ?>">
                <?php else: ?>
                    <i class="fas fa-graduation-cap"></i>
                <?php endif; ?>
            </span>
            <span>Eduvay</span>
        </a>

        <ul class="nav-links">
            <li><a href="#modul">Modul</a></li>
            <li><a href="#alur">Alur Kerja</a></li>
            <li><a href="#peran">Peran</a></li>
        </ul>

        <div class="nav-right">
            <a href="login.php" class="btn btn-soft btn-sm">
                Masuk <i class="fas fa-arrow-right"></i>
            </a>
            <button type="button" class="menu-btn" id="menuBtn" aria-label="Buka menu navigasi">
                <i class="fas fa-bars"></i>
            </button>
        </div>
    </header>

    <!-- Mobile Navigation Drawer -->
    <nav class="mobile-drawer" id="mobileDrawer" aria-label="Navigasi seluler">
        <a href="#modul" class="drawer-link">Modul Sekolah</a>
        <a href="#alur" class="drawer-link">Alur Kerja Harian</a>
        <a href="#peran" class="drawer-link">Akses Peran</a>
        <a href="login.php" class="btn btn-accent" style="margin-top: 12px;">
            Masuk ke Portal <i class="fas fa-arrow-right"></i>
        </a>
    </nav>

    <!-- Hero: Split Stage -->
    <main>
        <section class="hero" id="beranda">
            <div class="hero-copy">
                <h1 class="hero-title reveal">Satu portal untuk seluruh sekolah.</h1>
                <p class="hero-lead reveal">
                    Eduvay menyatukan presensi GPS guru, jurnal mengajar harian, program literasi siswa, dan supervisi kepala sekolah dalam satu sistem yang langsung mengenali sekolah Anda saat masuk.
                </p>
                <div class="hero-actions reveal">
                    <a href="login.php" class="btn btn-accent">
                        Masuk ke Portal <i class="fas fa-arrow-right"></i>
                    </a>
                    <a href="#modul" class="btn btn-ghost">
                        Lihat Modul
                    </a>
                </div>
                <div class="hero-meta reveal">
                    <span><i class="fas fa-school"></i> <?= htmlspecialchars($display_school_label) ?></span>
                    <span><i class="fas fa-location-dot"></i> Presensi Radius GPS</span>
                    <span><i class="fas fa-shield-halved"></i> Login Unik Otomatis</span>
                </div>
            </div>

            <!-- Live Product View (data-ui) -->
            <div class="hero-stage">
                <div class="ui-frame reveal" data-ui aria-label="Pratinjau operasional harian Eduvay">
                    <div class="ui-bar">
                        <div class="ui-bar-title">
                            <i class="fas fa-clipboard-check" style="color: var(--accent);"></i>
                            <span>Ringkasan Harian Sekolah</span>
                        </div>
                        <span class="ui-status-tag">GPS Aktif</span>
                    </div>
                    <div class="ui-body">
                        <div class="ui-metrics">
                            <div class="ui-metric">
                                <div class="ui-metric-val accent">07:05</div>
                                <div class="ui-metric-lbl">Jam Masuk</div>
                            </div>
                            <div class="ui-metric">
                                <div class="ui-metric-val">100 m</div>
                                <div class="ui-metric-lbl">Radius GPS</div>
                            </div>
                            <div class="ui-metric">
                                <div class="ui-metric-val">4 Modul</div>
                                <div class="ui-metric-lbl">Terintegrasi</div>
                            </div>
                        </div>

                        <table class="ui-table">
                            <thead>
                                <tr>
                                    <th>Aktivitas Harian</th>
                                    <th>Modul</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Presensi Masuk Guru</td>
                                    <td>Geotagging</td>
                                    <td><span class="ui-pill ui-pill-ok">Dalam Radius</span></td>
                                </tr>
                                <tr>
                                    <td>Jurnal Mengajar Kelas</td>
                                    <td>Laporan Harian</td>
                                    <td><span class="ui-pill ui-pill-blue">Terkirim</span></td>
                                </tr>
                                <tr>
                                    <td>Log Bacaan &amp; Rangkuman</td>
                                    <td>Linum Siswa</td>
                                    <td><span class="ui-pill ui-pill-ok">Tercatat</span></td>
                                </tr>
                                <tr>
                                    <td>Rekap &amp; Supervisi KS</td>
                                    <td>Administrasi</td>
                                    <td><span class="ui-pill ui-pill-blue">Siap Cetak</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

        <!-- Section 1: Modul (Fixed Output, Live Controls) -->
        <section class="split-section" id="modul">
            <div class="sticky-stage">
                <div class="mobile-mod-tabs" role="tablist" aria-label="Pilih pratinjau modul">
                    <button type="button" class="mobile-mod-tab active mod-trigger" data-mod="absensi">Absensi GPS</button>
                    <button type="button" class="mobile-mod-tab mod-trigger" data-mod="laporan">Laporan &amp; Jurnal</button>
                    <button type="button" class="mobile-mod-tab mod-trigger" data-mod="linum">Literasi Linum</button>
                    <button type="button" class="mobile-mod-tab mod-trigger" data-mod="admin">Administrasi</button>
                </div>
                <div class="ui-frame stage-panel" id="modulePreview" data-ui>
                    <div class="ui-bar">
                        <div class="ui-bar-title" id="modPreviewTitle">
                            <i class="fas fa-location-dot" style="color: var(--accent);"></i>
                            <span>Absensi Geotagging GPS</span>
                        </div>
                        <span class="ui-status-tag" id="modPreviewBadge">Validasi Radius</span>
                    </div>
                    <div class="ui-body" id="modPreviewBody">
                        <div class="ui-metrics">
                            <div class="ui-metric">
                                <div class="ui-metric-val accent">18 m</div>
                                <div class="ui-metric-lbl">Jarak dari Titik</div>
                            </div>
                            <div class="ui-metric">
                                <div class="ui-metric-val">Wajah</div>
                                <div class="ui-metric-lbl">Verifikasi Foto</div>
                            </div>
                            <div class="ui-metric">
                                <div class="ui-metric-val">Otomatis</div>
                                <div class="ui-metric-lbl">Rekap Bulanan</div>
                            </div>
                        </div>
                        <p style="font-size: 0.88rem; color: var(--muted); line-height: 1.55;">
                            Setiap presensi masuk, pulang, maupun pengajuan izin/sakit menyimpan koordinat lokasi dan foto verifikasi langsung ke database sekolah masing-masing.
                        </p>
                    </div>
                </div>
            </div>

            <div class="reading-col">
                <h2 class="section-heading reveal">Modul yang bekerja setiap hari.</h2>
                <p class="section-intro reveal">
                    Pilih salah satu modul di bawah untuk melihat ringkasan antarmukanya secara langsung atau buka halamannya.
                </p>

                <div class="capability-list">
                    <article class="capability-item active reveal" data-mod="absensi">
                        <h3>Absensi Geotagging GPS</h3>
                        <p>
                            Presensi guru dan staf berbasis radius lokasi sekolah dengan verifikasi foto, pencatatan durasi kerja, serta pengajuan izin dan sakit terstruktur.
                        </p>
                        <div class="capability-controls">
                            <button type="button" class="btn btn-soft btn-sm mod-trigger" data-mod="absensi">Lihat Pratinjau</button>
                            <a href="laporan_harian/guru/absensi.php" class="btn btn-ghost btn-sm">Buka Modul</a>
                        </div>
                    </article>

                    <article class="capability-item reveal" data-mod="laporan">
                        <h3>Laporan Harian &amp; Jurnal Mengajar</h3>
                        <p>
                            Dokumentasi materi ajar, capaian pembelajaran, kendala kelas, dan unggah modul evaluasi setiap hari tanpa tumpukan berkas cetak.
                        </p>
                        <div class="capability-controls">
                            <button type="button" class="btn btn-soft btn-sm mod-trigger" data-mod="laporan">Lihat Pratinjau</button>
                            <a href="Journal/" class="btn btn-ghost btn-sm">Buka Jurnal</a>
                        </div>
                    </article>

                    <article class="capability-item reveal" data-mod="linum">
                        <h3>Literasi &amp; Numerasi Siswa</h3>
                        <p>
                            Portal Linum bagi siswa untuk mencatat progres buku bacaan, menulis rangkuman belajar, dan memantau perkembangan literasi tiap kelas.
                        </p>
                        <div class="capability-controls">
                            <button type="button" class="btn btn-soft btn-sm mod-trigger" data-mod="linum">Lihat Pratinjau</button>
                            <a href="linum/" class="btn btn-ghost btn-sm">Buka Linum</a>
                        </div>
                    </article>

                    <article class="capability-item reveal" data-mod="admin">
                        <h3>Administrasi &amp; Supervisi Sekolah</h3>
                        <p>
                            Kelola data siswa, inventaris kelas, buku kas umum (BKU), surat-menyurat, notulen rapat, hingga supervisi akademik kepala sekolah.
                        </p>
                        <div class="capability-controls">
                            <button type="button" class="btn btn-soft btn-sm mod-trigger" data-mod="admin">Lihat Pratinjau</button>
                            <a href="laporan_harian/" class="btn btn-ghost btn-sm">Buka Administrasi</a>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- Section 2: Alur Kerja (Drag Through the Stages) -->
        <section class="stages-section" id="alur">
            <div class="stages-split">
                <div class="stages-left">
                    <div>
                        <h2 class="section-heading" style="margin-bottom: 24px;">Alur kerja sekolah.</h2>
                        <p class="stage-clause" id="stageClause">Masuk sekali, langsung ke sekolah Anda.</p>
                    </div>
                    <p class="stage-desc" id="stageDesc">
                        Setiap akun memiliki username unik lintas sekolah. Cukup ketik username dan password di satu halaman login — logo dan portal sekolah Anda langsung dikenali.
                    </p>
                </div>

                <div class="stages-right">
                    <div class="ui-frame" data-ui id="stageCard">
                        <div class="ui-bar">
                            <div class="ui-bar-title" id="stageCardTitle">
                                <i class="fas fa-right-to-bracket" style="color: var(--accent);"></i>
                                <span>Login Terpadu Eduvay</span>
                            </div>
                            <span class="ui-status-tag" id="stageCardTag">Otomatis</span>
                        </div>
                        <div class="ui-body" id="stageCardBody">
                            <table class="ui-table">
                                <tbody>
                                    <tr>
                                        <td><strong>Deteksi Tenant</strong></td>
                                        <td>Otomatis dari username unik</td>
                                    </tr>
                                    <tr>
                                        <td><strong>Branding Sekolah</strong></td>
                                        <td>Logo &amp; nama tampil langsung</td>
                                    </tr>
                                    <tr>
                                        <td><strong>Sesi Harian</strong></td>
                                        <td>Cookie aman 30 hari (rotasi otomatis)</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="stages-slider-bar">
                <input type="range" min="0" max="3" step="1" value="0" id="stageRange" class="stage-range" aria-label="Pilih tahap alur kerja sekolah">
                <div class="stage-labels">
                    <button type="button" class="stage-label-btn active" data-stage="0">Masuk otomatis</button>
                    <button type="button" class="stage-label-btn" data-stage="1">Presensi &amp; jurnal</button>
                    <button type="button" class="stage-label-btn" data-stage="2">Literasi siswa</button>
                    <button type="button" class="stage-label-btn" data-stage="3">Rekap &amp; supervisi</button>
                </div>
            </div>
        </section>

        <!-- Section 3: Peran (Full-Width Contrast Break) -->
        <section class="roles-section" id="peran">
            <div class="roles-header reveal">
                <h2 class="section-heading">Satu portal untuk tiga peran utama.</h2>
                <p style="color: var(--muted);">
                    Setelah login, setiap pengguna otomatis diarahkan ke ruang kerja sesuai peran dan sekolah masing-masing.
                </p>
            </div>

            <div class="roles-grid">
                <article class="role-col reveal">
                    <div>
                        <h3>Kepala Sekolah &amp; Admin</h3>
                        <p>Pantau kehadiran staf, rekap laporan harian, keuangan BOS/BKU, surat-menyurat, dan supervisi akademik.</p>
                        <ul class="role-points">
                            <li><i class="fas fa-check"></i><span>Verifikasi laporan harian dan pengajuan izin guru</span></li>
                            <li><i class="fas fa-check"></i><span>Manajemen akun guru, siswa, mapel, dan kelas</span></li>
                            <li><i class="fas fa-check"></i><span>Notulen rapat, buku tamu, dan dokumentasi SK</span></li>
                        </ul>
                    </div>
                    <div class="role-actions">
                        <a href="login.php" class="btn btn-soft btn-sm">Masuk Admin</a>
                    </div>
                </article>

                <article class="role-col reveal">
                    <div>
                        <h3>Guru &amp; Wali Kelas</h3>
                        <p>Lakukan presensi GPS harian, isi jurnal mengajar, dan kelola administrasi kelas dari HP atau laptop.</p>
                        <ul class="role-points">
                            <li><i class="fas fa-check"></i><span>Absensi masuk &amp; pulang berbasis radius GPS</span></li>
                            <li><i class="fas fa-check"></i><span>Jurnal pembelajaran dan unggah modul evaluasi</span></li>
                            <li><i class="fas fa-check"></i><span>Catatan absensi, kesehatan, dan nilai siswa</span></li>
                        </ul>
                    </div>
                    <div class="role-actions">
                        <a href="laporan_harian/guru/absensi.php" class="btn btn-soft btn-sm">Absen GPS</a>
                        <a href="Journal/" class="btn btn-ghost btn-sm">Jurnal</a>
                    </div>
                </article>

                <article class="role-col reveal">
                    <div>
                        <h3>Siswa</h3>
                        <p>Bangun kebiasaan membaca melalui portal Linum dengan pencatatan bacaan dan latihan numerasi mandiri.</p>
                        <ul class="role-points">
                            <li><i class="fas fa-check"></i><span>Catat buku bacaan dan jumlah halaman harian</span></li>
                            <li><i class="fas fa-check"></i><span>Tulis rangkuman dan ulasan buku secara daring</span></li>
                            <li><i class="fas fa-check"></i><span>Pantau capaian literasi dan numerasi kelas</span></li>
                        </ul>
                    </div>
                    <div class="role-actions">
                        <a href="linum/" class="btn btn-soft btn-sm">Buka Portal Siswa</a>
                    </div>
                </article>
            </div>
        </section>

        <!-- Section 4: CTA (A Plain Sentence, One Action) -->
        <section class="cta-section">
            <p class="cta-sentence reveal">
                Siap mencatat presensi dan aktivitas sekolah Anda hari ini? Masuk dengan akun sekolah Anda sekarang.
            </p>
            <div class="cta-row reveal">
                <a href="login.php" class="btn btn-accent">
                    Masuk ke Portal <i class="fas fa-arrow-right"></i>
                </a>
                <a href="laporan_harian/guru/absensi.php" class="btn btn-ghost">
                    Langsung ke Absensi
                </a>
            </div>
        </section>
    </main>

    <!-- Footer -->
    <footer class="site-footer">
        <div class="footer-top">
            <div>
                <div class="footer-wordmark">Eduvay</div>
                <p class="footer-note">
                    Sistem informasi sekolah terpadu berbasis SQLite per sekolah yang cepat, terisolasi, dan siap dipakai setiap hari oleh kepala sekolah, guru, dan siswa.
                </p>
                <p class="footer-note" style="margin-top: 16px;">
                    <?php if ($active_school_count === 1 && !empty($registered_schools[0]['school_address'])): ?>
                        <?= htmlspecialchars($display_school_label) ?> · <?= htmlspecialchars($registered_schools[0]['school_address']) ?>
                    <?php else: ?>
                        <?= htmlspecialchars($display_school_label) ?> · Platform Sekolah Terpadu
                    <?php endif; ?>
                </p>
            </div>

            <nav class="footer-nav" aria-label="Tautan bawah">
                <a href="login.php">Masuk ke Portal</a>
                <a href="laporan_harian/">Laporan Harian</a>
                <a href="laporan_harian/guru/absensi.php">Absensi Geotagging</a>
                <a href="Journal/">Jurnal Mengajar</a>
                <a href="linum/">Literasi &amp; Numerasi</a>
            </nav>
        </div>

        <div class="footer-bottom">
            <span>&copy; 2026 Eduvay — Powered by <a href="https://vaywinar.web.id" target="_blank" rel="noopener">Vaywinar</a></span>
            <a href="superadmin/" class="footer-superadmin" title="Panel Superadmin">Superadmin</a>
        </div>
    </footer>

    <script>
        document.documentElement.classList.add('js-ready');

        // Sticky header surface step on scroll
        const siteHeader = document.getElementById('siteHeader');
        window.addEventListener('scroll', () => {
            if (siteHeader) siteHeader.classList.toggle('scrolled', window.scrollY > 24);
        }, { passive: true });

        // Mobile drawer toggle
        const menuBtn = document.getElementById('menuBtn');
        const mobileDrawer = document.getElementById('mobileDrawer');
        if (menuBtn && mobileDrawer) {
            menuBtn.addEventListener('click', () => {
                const open = mobileDrawer.classList.toggle('open');
                menuBtn.innerHTML = open ? '<i class="fas fa-xmark"></i>' : '<i class="fas fa-bars"></i>';
            });
            mobileDrawer.querySelectorAll('a').forEach(a => {
                a.addEventListener('click', () => {
                    mobileDrawer.classList.remove('open');
                    menuBtn.innerHTML = '<i class="fas fa-bars"></i>';
                });
            });
        }

        // Reveal on scroll
        const revealEls = document.querySelectorAll('.reveal');
        if ('IntersectionObserver' in window) {
            const io = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('in-view');
                        io.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.12 });
            revealEls.forEach(el => io.observe(el));
        } else {
            revealEls.forEach(el => el.classList.add('in-view'));
        }

        // Section 1: Interactive Module Stage
        const MODULE_DATA = {
            absensi: {
                icon: 'fa-location-dot',
                title: 'Absensi Geotagging GPS',
                badge: 'Validasi Radius',
                metrics: [
                    ['18 m', 'Jarak dari Titik', true],
                    ['Wajah', 'Verifikasi Foto', false],
                    ['Otomatis', 'Rekap Bulanan', false]
                ],
                note: 'Setiap presensi masuk, pulang, maupun pengajuan izin/sakit menyimpan koordinat lokasi dan foto verifikasi langsung ke database sekolah masing-masing.'
            },
            laporan: {
                icon: 'fa-book-open',
                title: 'Laporan Harian & Jurnal',
                badge: 'Terstruktur',
                metrics: [
                    ['7 JP', 'Slot Jam Ajar', true],
                    ['PDF/Foto', 'Lampiran Modul', false],
                    ['Real-time', 'Review KS', false]
                ],
                note: 'Guru mencatat materi ajar, capaian pembelajaran, kendala kelas, dan rencana pertemuan berikutnya yang langsung dapat ditinjau oleh Kepala Sekolah.'
            },
            linum: {
                icon: 'fa-book-reader',
                title: 'Literasi & Numerasi (Linum)',
                badge: 'Portal Siswa',
                metrics: [
                    ['Harian', 'Log Bacaan', true],
                    ['Mandiri', 'Rangkuman', false],
                    ['Per Kelas', 'Rekap Progres', false]
                ],
                note: 'Siswa melaporkan judul buku, jumlah halaman yang dibaca, serta ulasan singkat sehingga wali kelas dapat memantau perkembangan literasi tiap siswa.'
            },
            admin: {
                icon: 'fa-building-columns',
                title: 'Administrasi & Supervisi',
                badge: 'Kepala Sekolah',
                metrics: [
                    ['BKU/BOS', 'Keuangan', true],
                    ['Supervisi', 'Evaluasi Guru', false],
                    ['SQLite', 'Terisolasi', false]
                ],
                note: 'Seluruh arsip surat, inventaris, notulen rapat, pembinaan guru, dan supervisi akademik tersimpan rapi dalam database khusus sekolah Anda.'
            }
        };

        const previewEl = document.getElementById('modulePreview');
        const modTitle  = document.getElementById('modPreviewTitle');
        const modBadge  = document.getElementById('modPreviewBadge');
        const modBody   = document.getElementById('modPreviewBody');

        function renderModulePreview(key, scrollToPreview) {
            const d = MODULE_DATA[key];
            if (!d || !previewEl) return;
            document.querySelectorAll('.capability-item').forEach(el => {
                el.classList.toggle('active', el.dataset.mod === key);
            });
            document.querySelectorAll('.mobile-mod-tab').forEach(tab => {
                tab.classList.toggle('active', tab.dataset.mod === key);
            });
            previewEl.classList.add('fading');
            setTimeout(() => {
                modTitle.innerHTML = `<i class="fas ${d.icon}" style="color: var(--accent);"></i><span>${d.title}</span>`;
                modBadge.textContent = d.badge;
                const metricsHtml = d.metrics.map(([val, lbl, isAcc]) =>
                    `<div class="ui-metric"><div class="ui-metric-val${isAcc ? ' accent' : ''}">${val}</div><div class="ui-metric-lbl">${lbl}</div></div>`
                ).join('');
                modBody.innerHTML = `<div class="ui-metrics">${metricsHtml}</div><p style="font-size:0.88rem;color:var(--muted);line-height:1.55;">${d.note}</p>`;
                previewEl.classList.remove('fading');
            }, 150);
            if (scrollToPreview && window.innerWidth <= 960) {
                previewEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }

        document.querySelectorAll('.mod-trigger').forEach(btn => {
            btn.addEventListener('click', () => {
                const isFromList = !btn.classList.contains('mobile-mod-tab');
                renderModulePreview(btn.dataset.mod, isFromList);
            });
        });

        // Section 2: Drag Through the Stages
        const STAGES = [
            {
                clause: 'Masuk sekali, langsung ke sekolah Anda.',
                desc: 'Setiap akun memiliki username unik lintas sekolah. Cukup ketik username dan password di satu halaman login — logo dan portal sekolah Anda langsung dikenali.',
                icon: 'fa-right-to-bracket',
                cardTitle: 'Login Terpadu Eduvay',
                tag: 'Otomatis',
                rows: [
                    ['Deteksi Tenant', 'Otomatis dari username unik'],
                    ['Branding Sekolah', 'Logo & nama tampil langsung'],
                    ['Sesi Harian', 'Cookie aman 30 hari (rotasi otomatis)']
                ]
            },
            {
                clause: 'Presensi GPS dan jurnal dalam satu alur.',
                desc: 'Guru mencatat kehadiran masuk dan pulang dalam radius lokasi sekolah, lalu mengisi jurnal mengajar harian beserta lampiran evaluasi.',
                icon: 'fa-location-dot',
                cardTitle: 'Aktivitas Harian Guru',
                tag: 'GPS & Jurnal',
                rows: [
                    ['Validasi Lokasi', 'Radius meter dari koordinat sekolah'],
                    ['Izin & Sakit', 'Pengajuan cepat dengan bukti foto'],
                    ['Jurnal Harian', 'Terhubung ke rekap kepala sekolah']
                ]
            },
            {
                clause: 'Siswa membangun kebiasaan baca setiap hari.',
                desc: 'Melalui portal Linum, siswa mencatat buku yang dibaca, menuliskan rangkuman, dan wali kelas memantau progres literasi kelas.',
                icon: 'fa-book-open',
                cardTitle: 'Portal Literasi Siswa',
                tag: 'Linum',
                rows: [
                    ['Log Membaca', 'Judul buku, halaman, dan tanggal'],
                    ['Rangkuman', 'Catatan pemahaman bacaan siswa'],
                    ['Numerasi', 'Rekap latihan & capaian kelas']
                ]
            },
            {
                clause: 'Kepala sekolah memantau seluruh rekap rapi.',
                desc: 'Semua data kehadiran, laporan guru, supervisi akademik, dan administrasi sekolah siap ditinjau dan dicetak kapan saja.',
                icon: 'fa-chart-simple',
                cardTitle: 'Dasbor Kepala Sekolah',
                tag: 'Siap Cetak',
                rows: [
                    ['Rekap Presensi', 'Hadir, terlambat, izin, dan sakit'],
                    ['Supervisi Guru', 'Pra-observasi hingga tindak lanjut'],
                    ['Arsip Sekolah', 'BKU, surat, inventaris, dan notulen']
                ]
            }
        ];

        const stageRange = document.getElementById('stageRange');
        const stageClause = document.getElementById('stageClause');
        const stageDesc = document.getElementById('stageDesc');
        const stageCardTitle = document.getElementById('stageCardTitle');
        const stageCardTag = document.getElementById('stageCardTag');
        const stageCardBody = document.getElementById('stageCardBody');
        const stageBtns = document.querySelectorAll('.stage-label-btn');

        function setStage(idx) {
            const s = STAGES[idx];
            if (!s) return;
            if (stageRange) stageRange.value = String(idx);
            stageBtns.forEach(b => b.classList.toggle('active', Number(b.dataset.stage) === idx));
            stageClause.textContent = s.clause;
            stageDesc.textContent = s.desc;
            stageCardTitle.innerHTML = `<i class="fas ${s.icon}" style="color: var(--accent);"></i><span>${s.cardTitle}</span>`;
            stageCardTag.textContent = s.tag;
            stageCardBody.innerHTML = '<table class="ui-table"><tbody>' +
                s.rows.map(([k, v]) => `<tr><td><strong>${k}</strong></td><td>${v}</td></tr>`).join('') +
                '</tbody></table>';
        }

        if (stageRange) {
            stageRange.addEventListener('input', () => setStage(Number(stageRange.value)));
        }
        stageBtns.forEach(btn => {
            btn.addEventListener('click', () => setStage(Number(btn.dataset.stage)));
        });
    </script>
</body>
</html>
