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
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?php echo htmlspecialchars($school_name); ?> - Eduvay Portal
    </title>
    <!-- SEO Meta Tags -->
    <meta name="description"
        content="Eduvay - Sistem Informasi Sekolah Terpadu. Mengintegrasikan Laporan Harian Guru, Absensi Geotagging GPS, Literasi & Numerasi, Jurnal Mengajar, dan Administrasi Sekolah.">
    <meta name="keywords"
        content="eduvay, portal sekolah, laporan harian, absensi geotagging, jurnal mengajar, literasi, numerasi, warukulon">
    <!-- Google Fonts -->
    <link
        href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- AOS Animation -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">

    <style>
        :root {
            /* Dark Theme (Default) */
            --bg-base: #0a0d16;
            --bg-surface: #101426;
            --bg-surface-glow: rgba(99, 102, 241, 0.15);

            --primary: #6366f1;
            /* Indigo */
            --primary-gradient: linear-gradient(135deg, #6366f1 0%, #a855f7 100%);
            --primary-glow: rgba(99, 102, 241, 0.4);
            --secondary: #a855f7;
            /* Purple */
            --accent: #06b6d4;
            /* Cyan */
            --accent-gradient: linear-gradient(135deg, #06b6d4 0%, #3b82f6 100%);

            --text-primary: #f8fafc;
            --text-secondary: #94a3b8;
            --text-muted: #64748b;

            --glass-bg: rgba(16, 20, 38, 0.6);
            --glass-border: rgba(255, 255, 255, 0.08);
            --glass-hover: rgba(255, 255, 255, 0.03);
            --glass-active: rgba(255, 255, 255, 0.05);

            --card-border: 1px solid rgba(255, 255, 255, 0.08);
            --card-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);

            --shadow-glow: 0 0 40px rgba(99, 102, 241, 0.15);
            --transition-fast: 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            --transition-normal: 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            --transition-slow: 0.6s cubic-bezier(0.4, 0, 0.2, 1);
        }

        body.light-theme {
            /* Light Theme */
            --bg-base: #f8fafc;
            --bg-surface: #ffffff;
            --bg-surface-glow: rgba(99, 102, 241, 0.08);

            --primary: #4f46e5;
            --primary-gradient: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            --primary-glow: rgba(79, 70, 229, 0.2);
            --secondary: #7c3aed;
            --accent: #0891b2;
            --accent-gradient: linear-gradient(135deg, #0891b2 0%, #2563eb 100%);

            --text-primary: #0f172a;
            --text-secondary: #475569;
            --text-muted: #94a3b8;

            --glass-bg: rgba(255, 255, 255, 0.7);
            --glass-border: rgba(0, 0, 0, 0.08);
            --glass-hover: rgba(79, 70, 229, 0.03);
            --glass-active: rgba(79, 70, 229, 0.06);

            --card-border: 1px solid rgba(0, 0, 0, 0.06);
            --card-shadow: 0 20px 40px rgba(15, 23, 42, 0.05);

            --shadow-glow: 0 0 30px rgba(79, 70, 229, 0.08);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            scroll-behavior: smooth;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg-base);
            color: var(--text-primary);
            overflow-x: hidden;
            min-height: 100vh;
            position: relative;
            transition: background-color var(--transition-normal), color var(--transition-normal);
        }

        /* Webkit Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--bg-base);
        }

        ::-webkit-scrollbar-thumb {
            background: rgba(99, 102, 241, 0.25);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--primary);
        }

        /* Mouse Glow Shadow and Background Orbs */
        #mouse-glow {
            position: fixed;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(99, 102, 241, 0.12) 0%, rgba(99, 102, 241, 0) 70%);
            border-radius: 50%;
            transform: translate(-50%, -50%);
            pointer-events: none;
            z-index: 1;
            mix-blend-mode: screen;
            transition: width 0.3s ease, height 0.3s ease;
        }

        body.light-theme #mouse-glow {
            background: radial-gradient(circle, rgba(79, 70, 229, 0.06) 0%, rgba(79, 70, 229, 0) 70%);
            mix-blend-mode: multiply;
        }

        .bg-shapes {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -2;
            overflow: hidden;
            pointer-events: none;
        }

        .shape {
            position: absolute;
            border-radius: 50%;
            filter: blur(100px);
            opacity: 0.3;
            animation: orbFloat 25s infinite alternate ease-in-out;
        }

        body.light-theme .shape {
            opacity: 0.15;
            filter: blur(120px);
        }

        .shape-1 {
            width: 600px;
            height: 600px;
            background: radial-gradient(circle, var(--primary) 0%, rgba(99, 102, 241, 0) 75%);
            top: -200px;
            left: -200px;
        }

        .shape-2 {
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, var(--secondary) 0%, rgba(168, 85, 247, 0) 75%);
            bottom: -150px;
            right: -150px;
            animation-delay: -5s;
        }

        .shape-3 {
            width: 400px;
            height: 400px;
            background: radial-gradient(circle, var(--accent) 0%, rgba(6, 182, 212, 0) 75%);
            top: 40%;
            left: 30%;
            animation-delay: -10s;
            opacity: 0.15;
        }

        @keyframes orbFloat {
            0% {
                transform: translate(0, 0) scale(1);
            }

            100% {
                transform: translate(80px, 80px) scale(1.15) rotate(30deg);
            }
        }

        /* Utilities */
        .container {
            width: 100%;
            max-width: 1300px;
            margin: 0 auto;
            padding: 0 2rem;
        }

        .gradient-text {
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .gradient-accent {
            background: var(--accent-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Glass Panel */
        .glass-panel {
            background: var(--glass-bg);
            border: var(--card-border);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border-radius: 24px;
            box-shadow: var(--card-shadow);
            transition: border-color var(--transition-normal), background-color var(--transition-normal);
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            padding: 0.9rem 2.2rem;
            border-radius: 0.5rem;
            font-family: 'Outfit', sans-serif;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: all var(--transition-fast);
            border: 1px solid transparent;
        }

        .btn-primary {
            background: var(--primary-gradient);
            color: #ffffff;
            box-shadow: 0 10px 25px rgba(99, 102, 241, 0.35);
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(99, 102, 241, 0.5);
        }

        .btn-secondary {
            background: var(--glass-bg);
            color: var(--text-primary);
            border: var(--card-border);
        }

        .btn-secondary:hover {
            background: var(--glass-hover);
            transform: translateY(-3px);
            border-color: rgba(99, 102, 241, 0.4);
        }

        /* Header / Navbar */
        .header {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            z-index: 100;
            padding: 1.25rem 0;
            transition: all var(--transition-normal);
        }

        .header.scrolled {
            padding: 0.8rem 0;
            background: rgba(10, 13, 22, 0.85);
            border-bottom: var(--card-border);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
        }

        body.light-theme .header.scrolled {
            background: rgba(255, 255, 255, 0.85);
        }

        .nav-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-family: 'Outfit', sans-serif;
            font-size: 1.6rem;
            font-weight: 800;
            text-decoration: none;
            color: var(--text-primary);
        }

        .logo-icon {
            width: 42px;
            height: 42px;
            background: var(--primary-gradient);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            font-size: 1.2rem;
            box-shadow: 0 8px 16px rgba(99, 102, 241, 0.3);
        }

        .logo-img {
            width: 42px;
            height: 42px;
            object-fit: cover;
            border-radius: 12px;
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1);
        }

        .nav-menu {
            display: flex;
            align-items: center;
            gap: 2rem;
            list-style: none;
        }

        .nav-link {
            text-decoration: none;
            color: var(--text-secondary);
            font-weight: 500;
            font-size: 0.95rem;
            transition: color var(--transition-fast);
            position: relative;
            padding: 0.5rem 0;
        }

        .nav-link::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--primary-gradient);
            transition: width var(--transition-fast);
        }

        .nav-link:hover {
            color: var(--text-primary);
        }

        .nav-link:hover::after {
            width: 100%;
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 1.25rem;
        }

        .theme-toggle {
            background: var(--glass-bg);
            border: var(--card-border);
            width: 42px;
            height: 42px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            color: var(--text-secondary);
            font-size: 1.1rem;
            transition: all var(--transition-fast);
        }

        .theme-toggle:hover {
            color: var(--text-primary);
            border-color: var(--primary);
            transform: scale(1.05);
        }

        .mobile-menu-toggle {
            display: none;
            background: none;
            border: none;
            color: var(--text-primary);
            font-size: 1.5rem;
            cursor: pointer;
        }

        /* Hero Section */
        .hero {
            min-height: 100vh;
            padding: 9.5rem 0 5rem;
            display: flex;
            align-items: center;
            position: relative;
            z-index: 2;
        }

        .hero-grid {
            display: grid;
            grid-template-columns: 1.1fr 0.9fr;
            gap: 4rem;
            align-items: center;
        }

        .hero-content {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .badge-pulse {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: rgba(99, 102, 241, 0.1);
            border: 1px solid rgba(99, 102, 241, 0.2);
            padding: 0.5rem 1.25rem;
            border-radius: 50px;
            color: var(--primary);
            font-size: 0.85rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 1.5rem;
        }

        body.light-theme .badge-pulse {
            background: rgba(79, 70, 229, 0.08);
            border-color: rgba(79, 70, 229, 0.15);
        }

        .badge-dot {
            width: 8px;
            height: 8px;
            background: var(--accent);
            border-radius: 50%;
            box-shadow: 0 0 10px var(--accent);
            animation: pulse 1.5s infinite alternate;
        }

        @keyframes pulse {
            0% {
                transform: scale(0.8);
                opacity: 0.5;
            }

            100% {
                transform: scale(1.2);
                opacity: 1;
            }
        }

        .hero-title {
            font-family: 'Outfit', sans-serif;
            font-size: 4rem;
            line-height: 1.1;
            font-weight: 900;
            margin-bottom: 1.5rem;
            letter-spacing: -1px;
        }

        .hero-title span {
            display: block;
        }

        .hero-desc {
            font-size: 1.15rem;
            color: var(--text-secondary);
            line-height: 1.7;
            margin-bottom: 2.5rem;
            max-width: 580px;
        }

        .hero-btns {
            display: flex;
            align-items: center;
            gap: 1.25rem;
            width: 100%;
        }

        /* Dashboard Mockup (Visual Masterpiece) */
        .dashboard-mockup {
            width: 100%;
            height: 480px;
            position: relative;
            padding: 1.25rem;
            display: grid;
            grid-template-columns: 70px 1fr;
            grid-template-rows: 60px 1fr;
            gap: 1rem;
            overflow: hidden;
        }

        .mock-sidebar {
            grid-row: span 2;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 1.5rem;
            padding: 1.5rem 0;
            background: rgba(255, 255, 255, 0.03);
            border-right: 1px solid rgba(255, 255, 255, 0.05);
            border-radius: 18px 0 0 18px;
        }

        body.light-theme .mock-sidebar {
            background: rgba(0, 0, 0, 0.02);
            border-right-color: rgba(0, 0, 0, 0.05);
        }

        .sidebar-dot {
            width: 32px;
            height: 32px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            font-size: 0.95rem;
            transition: all var(--transition-fast);
        }

        .sidebar-dot.active {
            background: var(--primary);
            color: #ffffff;
            box-shadow: 0 4px 10px var(--primary-glow);
        }

        .mock-topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 0.5rem;
        }

        .mock-search {
            height: 36px;
            width: 100%;
            max-width: 200px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.05);
            border-radius: 10px;
            display: flex;
            align-items: center;
            padding: 0 0.75rem;
            gap: 0.5rem;
            color: var(--text-muted);
            font-size: 0.8rem;
        }

        body.light-theme .mock-search {
            background: rgba(0, 0, 0, 0.03);
            border-color: rgba(0, 0, 0, 0.05);
        }

        .mock-user {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .mock-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--accent) 0%, var(--primary) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            font-size: 0.8rem;
            font-weight: 700;
        }

        .mock-content {
            display: grid;
            grid-template-columns: 1.1fr 0.9fr;
            gap: 1rem;
            overflow: hidden;
        }

        .mock-panel {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 255, 255, 0.05);
            border-radius: 16px;
            padding: 1.25rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        body.light-theme .mock-panel {
            background: rgba(0, 0, 0, 0.01);
            border-color: rgba(0, 0, 0, 0.04);
        }

        .mock-panel-title {
            font-family: 'Outfit', sans-serif;
            font-size: 0.9rem;
            font-weight: 700;
            color: var(--text-primary);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .mock-badge {
            background: rgba(6, 182, 212, 0.1);
            border: 1px solid rgba(6, 182, 212, 0.2);
            color: var(--accent);
            padding: 0.2rem 0.5rem;
            border-radius: 6px;
            font-size: 0.7rem;
            font-weight: 700;
        }

        .mock-chart-container {
            flex-grow: 1;
            position: relative;
            display: flex;
            align-items: flex-end;
            min-height: 120px;
        }

        .mock-chart-svg {
            width: 100%;
            height: 100%;
        }

        .chart-path {
            stroke-dasharray: 1000;
            stroke-dashoffset: 1000;
            animation: drawPath 3s forwards ease-in-out;
        }

        @keyframes drawPath {
            to {
                stroke-dashoffset: 0;
            }
        }

        .presence-list {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .presence-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.6rem;
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 255, 255, 0.03);
            border-radius: 12px;
            font-size: 0.75rem;
        }

        body.light-theme .presence-item {
            background: #ffffff;
            border-color: rgba(0, 0, 0, 0.03);
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.01);
        }

        .presence-info {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .presence-icon {
            width: 28px;
            height: 28px;
            border-radius: 8px;
            background: rgba(99, 102, 241, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
        }

        .presence-status {
            font-weight: 600;
            padding: 0.15rem 0.4rem;
            border-radius: 4px;
            font-size: 0.65rem;
        }

        .presence-status.online {
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
        }

        /* Widgets Floating */
        .widget-float {
            position: absolute;
            background: var(--bg-surface);
            border: var(--card-border);
            border-radius: 16px;
            padding: 0.85rem 1.25rem;
            box-shadow: var(--card-shadow);
            z-index: 5;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            animation: widgetFloat 4s infinite alternate ease-in-out;
        }

        .widget-float-1 {
            top: 25px;
            right: -20px;
        }

        .widget-float-2 {
            bottom: 40px;
            left: -30px;
            animation-delay: -2s;
        }

        @keyframes widgetFloat {
            0% {
                transform: translateY(0);
            }

            100% {
                transform: translateY(-10px);
            }
        }

        /* Statistics Counter */
        .stats-section {
            padding: 4rem 0;
            position: relative;
            z-index: 5;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 2rem;
            text-align: center;
        }

        .stat-card {
            padding: 2rem 1.5rem;
        }

        .stat-number {
            font-family: 'Outfit', sans-serif;
            font-size: 3rem;
            font-weight: 900;
            margin-bottom: 0.5rem;
            letter-spacing: -1px;
        }

        .stat-label {
            font-size: 0.95rem;
            color: var(--text-secondary);
            font-weight: 500;
        }

        /* Portal Peran (Interactive Hub) */
        .portal-section {
            padding: 6rem 0;
            position: relative;
            z-index: 2;
        }

        .section-header {
            text-align: center;
            max-width: 650px;
            margin: 0 auto 4rem;
        }

        .section-tag {
            color: var(--primary);
            font-family: 'Outfit', sans-serif;
            font-size: 0.85rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 2px;
            margin-bottom: 0.75rem;
            display: inline-block;
        }

        .section-title {
            font-family: 'Outfit', sans-serif;
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 1rem;
            letter-spacing: -0.5px;
        }

        .section-desc {
            color: var(--text-secondary);
            font-size: 1.05rem;
            line-height: 1.6;
        }

        .portal-switcher {
            display: flex;
            justify-content: center;
            gap: 1rem;
            margin-bottom: 3rem;
        }

        .portal-tab {
            padding: 0.8rem 2rem;
            border-radius: 0.5rem;
            border: var(--card-border);
            background: var(--glass-bg);
            color: var(--text-secondary);
            font-family: 'Outfit', sans-serif;
            font-weight: 600;
            cursor: pointer;
            transition: all var(--transition-fast);
        }

        .portal-tab.active,
        .portal-tab:hover {
            background: var(--primary-gradient);
            color: #ffffff;
            border-color: transparent;
            box-shadow: 0 8px 20px rgba(99, 102, 241, 0.25);
        }

        .portal-panels {
            position: relative;
            min-height: 380px;
        }

        .portal-panel {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 3.5rem;
            align-items: center;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity 0.5s ease, transform 0.5s ease, visibility 0.5s;
            transform: translateY(15px);
        }

        .portal-panel.active {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
            transform: translateY(0);
            position: relative;
        }

        .portal-panel-info {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .portal-icon-box {
            width: 64px;
            height: 64px;
            border-radius: 20px;
            background: rgba(99, 102, 241, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            font-size: 1.8rem;
            margin-bottom: 1.5rem;
            border: 1px solid rgba(99, 102, 241, 0.2);
        }

        .portal-panel-title {
            font-family: 'Outfit', sans-serif;
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 1rem;
        }

        .portal-panel-desc {
            color: var(--text-secondary);
            font-size: 1.05rem;
            line-height: 1.7;
            margin-bottom: 2rem;
        }

        .portal-feature-list {
            margin-bottom: 2.5rem;
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
        }

        .portal-feature-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.95rem;
            color: var(--text-secondary);
        }

        .portal-feature-item i {
            color: var(--accent);
        }

        .portal-panel-visual {
            position: relative;
            width: 100%;
            height: 340px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Visual assets designed dynamically */
        .portal-illustration {
            width: 80%;
            height: 80%;
            position: relative;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.02) 0%, rgba(255, 255, 255, 0.05) 100%);
            border: var(--card-border);
            border-radius: 24px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 2rem;
        }

        .ill-circle {
            position: absolute;
            width: 180px;
            height: 180px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-glow) 0%, rgba(168, 85, 247, 0) 70%);
            filter: blur(10px);
        }

        .ill-card {
            background: var(--bg-surface);
            border: var(--card-border);
            border-radius: 16px;
            padding: 1.25rem;
            width: 90%;
            max-width: 280px;
            position: relative;
            z-index: 2;
            box-shadow: var(--card-shadow);
            transform: translateY(0px);
            animation: floatingCard 6s infinite ease-in-out;
        }

        @keyframes floatingCard {

            0%,
            100% {
                transform: translateY(0);
            }

            50% {
                transform: translateY(-12px);
            }
        }

        .ill-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        .ill-line {
            height: 6px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 4px;
            margin-bottom: 0.6rem;
        }

        body.light-theme .ill-line {
            background: rgba(0, 0, 0, 0.06);
        }

        .ill-line-short {
            width: 60%;
        }

        .ill-line-mid {
            width: 80%;
        }

        /* Bento Grid Features */
        .features-section {
            padding: 6rem 0;
            position: relative;
            z-index: 2;
        }

        .bento-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            grid-auto-rows: 240px;
            gap: 1.5rem;
            margin-top: 3rem;
        }

        .bento-card {
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 2.25rem;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
            transition: all var(--transition-normal);
        }

        .bento-card:hover {
            transform: translateY(-8px);
            border-color: var(--primary);
            box-shadow: 0 25px 50px rgba(99, 102, 241, 0.2);
        }

        .bento-card-bg-glow {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle at 100% 100%, rgba(99, 102, 241, 0.1) 0%, rgba(99, 102, 241, 0) 60%);
            z-index: 1;
            transition: opacity var(--transition-normal);
            pointer-events: none;
        }

        .bento-card:hover .bento-card-bg-glow {
            background: radial-gradient(circle at 100% 100%, rgba(99, 102, 241, 0.2) 0%, rgba(99, 102, 241, 0) 60%);
        }

        .bento-card-content {
            position: relative;
            z-index: 2;
        }

        .bento-icon {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(255, 255, 255, 0.05);
            color: var(--text-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            margin-bottom: 1.5rem;
            transition: all var(--transition-fast);
        }

        body.light-theme .bento-icon {
            background: rgba(0, 0, 0, 0.03);
            border-color: rgba(0, 0, 0, 0.04);
        }

        .bento-card:hover .bento-icon {
            background: var(--primary-gradient);
            color: #ffffff;
            border-color: transparent;
            box-shadow: 0 8px 20px rgba(99, 102, 241, 0.25);
            transform: scale(1.1);
        }

        .bento-card h3 {
            font-family: 'Outfit', sans-serif;
            font-size: 1.35rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .bento-card p {
            color: var(--text-secondary);
            font-size: 0.9rem;
            line-height: 1.5;
        }

        .bento-link {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-family: 'Outfit', sans-serif;
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--primary);
            margin-top: 1rem;
            opacity: 0;
            transform: translateX(-10px);
            transition: all var(--transition-fast);
            position: relative;
            z-index: 2;
        }

        .bento-card:hover .bento-link {
            opacity: 1;
            transform: translateX(0);
        }

        /* Bento sizes */
        .bento-span-2 {
            grid-column: span 2;
        }

        .bento-span-1-5 {
            grid-row: span 2;
            height: auto;
            justify-content: space-between;
        }

        /* Footer */
        .footer {
            padding: 5rem 0 3rem;
            background: rgba(10, 13, 22, 0.95);
            border-top: var(--card-border);
            position: relative;
            z-index: 2;
            transition: background-color var(--transition-normal);
        }

        body.light-theme .footer {
            background: #f1f5f9;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: 1.2fr 0.8fr 1fr;
            gap: 4rem;
            margin-bottom: 4rem;
        }

        .footer-info {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .footer-desc {
            color: var(--text-secondary);
            font-size: 0.95rem;
            line-height: 1.6;
        }

        .footer-links-title {
            font-family: 'Outfit', sans-serif;
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            color: var(--text-primary);
        }

        .footer-links {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .footer-link {
            text-decoration: none;
            color: var(--text-secondary);
            font-size: 0.95rem;
            transition: color var(--transition-fast);
        }

        .footer-link:hover {
            color: var(--primary);
        }

        .footer-socials {
            display: flex;
            gap: 1rem;
        }

        .social-btn {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.05);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-secondary);
            text-decoration: none;
            transition: all var(--transition-fast);
        }

        body.light-theme .social-btn {
            background: rgba(0, 0, 0, 0.02);
            border-color: rgba(0, 0, 0, 0.05);
        }

        .social-btn:hover {
            background: var(--primary);
            color: #ffffff;
            border-color: transparent;
            transform: scale(1.1);
        }

        .footer-bottom {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 2rem;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        body.light-theme .footer-bottom {
            border-top-color: rgba(0, 0, 0, 0.06);
        }

        .footer-copyright a {
            color: var(--text-secondary);
            text-decoration: none;
            font-weight: 600;
        }

        .footer-copyright a:hover {
            color: var(--primary);
        }

        /* Responsive Breakpoints */
        @media (max-width: 1024px) {
            .hero-grid {
                grid-template-columns: 1fr;
                gap: 4rem;
                text-align: center;
            }

            .hero-content {
                align-items: center;
            }

            .hero-title {
                font-size: 3.5rem;
            }

            .hero-desc {
                margin-left: auto;
                margin-right: auto;
            }

            .hero-btns {
                justify-content: center;
            }

            .dashboard-mockup {
                max-width: 600px;
                margin: 0 auto;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 2rem;
            }

            .portal-panel {
                grid-template-columns: 1fr;
                gap: 2.5rem;
                height: auto;
            }

            .portal-panels {
                min-height: auto;
            }

            .portal-panel-info {
                align-items: center;
                text-align: center;
            }

            .portal-feature-list {
                align-items: center;
            }

            .bento-grid {
                grid-template-columns: repeat(2, 1fr);
                grid-auto-rows: 220px;
            }

            .bento-span-2 {
                grid-column: span 2;
            }

            .bento-span-1-5 {
                grid-row: span 1;
                grid-column: span 2;
            }
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 1.5rem;
            }

            .nav-menu {
                position: fixed;
                top: 80px;
                left: -100%;
                width: 100%;
                height: calc(100vh - 80px);
                background: var(--bg-surface);
                flex-direction: column;
                padding: 3rem 2rem;
                gap: 2.5rem;
                transition: left var(--transition-normal) ease;
                border-top: var(--card-border);
                box-shadow: 0 15px 30px rgba(0, 0, 0, 0.1);
                z-index: 99;
            }

            .nav-menu.open {
                left: 0;
            }

            .mobile-menu-toggle {
                display: block;
            }

            .hero-title {
                font-size: 2.8rem;
            }

            .hero-btns {
                flex-wrap: wrap;
                justify-content: center;
                gap: 1rem;
            }

            /* Stack Dashboard Mockup */
            .dashboard-mockup {
                grid-template-columns: 1fr;
                grid-template-rows: auto auto auto;
                height: auto;
                padding: 1rem;
                overflow: visible;
            }

            .mock-sidebar {
                grid-row: span 1;
                flex-direction: row;
                justify-content: space-around;
                padding: 0.75rem 1rem;
                width: 100%;
                height: auto;
                border-right: none;
                border-top: 1px solid rgba(255, 255, 255, 0.05);
                border-radius: 12px;
                order: 4;
            }

            .mock-topbar {
                order: 1;
                width: 100%;
                margin-bottom: 0.5rem;
            }

            .mock-content {
                grid-template-columns: 1fr;
                order: 2;
                gap: 1rem;
                overflow: visible;
                width: 100%;
            }

            .widget-float-1 {
                position: relative;
                top: auto;
                right: auto;
                width: 100%;
                order: 3;
                animation: none;
                margin-bottom: 0.5rem;
            }

            .widget-float-2 {
                display: none;
            }

            .stats-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .stat-card {
                padding: 1.5rem 1rem;
            }

            /* Responsive Bento Grid (No Text Clipping) */
            .bento-grid {
                grid-template-columns: 1fr;
                grid-auto-rows: auto;
            }

            .bento-card {
                height: auto;
                min-height: 220px;
            }

            .bento-span-2,
            .bento-span-1-5 {
                grid-column: span 1;
            }

            .footer-grid {
                grid-template-columns: 1fr;
                gap: 2.5rem;
            }

            .footer-bottom {
                flex-direction: column;
                gap: 1.5rem;
                text-align: center;
            }
        }

        @media (max-width: 480px) {
            .hero-title {
                font-size: 2.2rem;
            }

            .hero-desc {
                font-size: 1rem;
            }

            .hero-btns {
                flex-direction: column;
                width: 100%;
            }

            .btn {
                width: 100%;
                padding: 0.8rem 1.5rem;
                font-size: 0.95rem;
            }
        }
    </style>
</head>

<body>

    <!-- Mouse Glow Dynamic Shadow -->
    <div id="mouse-glow"></div>

    <!-- Background Orbs -->
    <div class="bg-shapes">
        <div class="shape shape-1"></div>
        <div class="shape shape-2"></div>
        <div class="shape shape-3"></div>
    </div>

    <!-- Header / Navigation -->
    <header class="header">
        <div class="container nav-container">
            <a href="#" class="logo" data-aos="fade-right">
                <?php if ($school_logo_path && file_exists($school_logo_path)): ?>
                    <img src="<?php echo htmlspecialchars($school_logo_path); ?>" alt="Logo" class="logo-img">
                <?php else: ?>
                    <div class="logo-icon">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                <?php endif; ?>
                <span>Eduvay</span>
            </a>

            <ul class="nav-menu" id="navMenu">
                <li><a href="#" class="nav-link">Beranda</a></li>
                <li><a href="#features" class="nav-link">Fitur Terpadu</a></li>
                <li><a href="#portal" class="nav-link">Akses Portal</a></li>
                <li><a href="login.php" class="nav-link">Masuk</a></li>
            </ul>

            <div class="nav-actions" data-aos="fade-left">
                <!-- Theme Toggle Button -->
                <button class="theme-toggle" id="themeToggle" title="Ganti Tema">
                    <i class="fas fa-moon"></i>
                </button>
                <a href="login.php" class="btn btn-secondary" style="padding: 0.6rem 1.4rem; font-size: 0.9rem;">
                    Masuk <i class="fas fa-right-to-bracket"></i>
                </a>
                <button class="mobile-menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
        </div>
    </header>

    <!-- Hero Section -->
    <section class="hero" id="hero">
        <div class="container hero-grid">
            <div class="hero-content">
                <div class="badge-pulse" data-aos="fade-down">
                    <span class="badge-dot"></span>
                    <span>⚡ Platform Akademik Terpadu</span>
                </div>
                <h1 class="hero-title" data-aos="fade-right" data-aos-delay="100">
                    <span>Kelola Sekolah</span>
                    <span class="gradient-text">Lebih Cerdas &</span>
                    <span>Digital Terintegrasi.</span>
                </h1>
                <p class="hero-desc" data-aos="fade-right" data-aos-delay="200">
                    Eduvay menyatukan seluruh administrasi sekolah, absensi berbasis lokasi GPS, program peningkatan
                    literasi, hingga pelaporan kinerja guru dalam satu platform modern.
                </p>
                <div class="hero-btns" data-aos="fade-up" data-aos-delay="300">
                    <a href="login.php" class="btn btn-primary" id="portalLoginBtn">
                        <i class="fas fa-right-to-bracket"></i> Masuk ke Portal
                    </a>
                    <?php if (false && !empty($registered_schools) && count($registered_schools) > 1): // Legacy selector — replaced by unified login ?>
                    <!-- SaaS Mode: Tampilkan school selector -->
                    <div id="school-selector-wrap" style="position:relative;display:inline-block;">
                        <button id="schoolSelectorBtn" class="btn btn-primary" onclick="toggleSchoolDropdown()" type="button">
                            <i class="fas fa-school"></i> Pilih Sekolah <i class="fas fa-chevron-down" style="font-size:12px;margin-left:4px;"></i>
                        </button>
                        <div id="schoolDropdown" style="display:none;position:absolute;top:calc(100% + 8px);left:0;min-width:320px;background:#0c0f1e;border:1px solid rgba(255,255,255,0.1);border-radius:14px;overflow:hidden;z-index:999;box-shadow:0 20px 60px rgba(0,0,0,0.6);">
                            <div style="padding:10px 14px;font-size:11px;font-weight:700;color:#64748b;letter-spacing:1px;text-transform:uppercase;border-bottom:1px solid rgba(255,255,255,0.06);">
                                🏫 Pilih Sekolah Anda
                            </div>
                            <?php foreach ($registered_schools as $sch): ?>
                            <a href="laporan_harian/index.php?school=<?= urlencode($sch['school_code']) ?>" style="display:flex;align-items:center;gap:12px;padding:12px 16px;text-decoration:none;transition:background 0.2s;border-bottom:1px solid rgba(255,255,255,0.04);" onmouseover="this.style.background='rgba(124,58,237,0.1)'" onmouseout="this.style.background='transparent'">
                                <div style="width:36px;height:36px;background:linear-gradient(135deg,#7c3aed,#a855f7);border-radius:10px;display:flex;align-items:center;justify-content:center;font-weight:700;color:white;font-size:14px;flex-shrink:0;">
                                    <?= strtoupper(substr($sch['school_name'], 0, 1)) ?>
                                </div>
                                <div>
                                    <div style="font-size:14px;font-weight:600;color:#f1f5f9;"><?= htmlspecialchars($sch['school_name']) ?></div>
                                    <div style="font-size:11px;color:#64748b;"><?= htmlspecialchars($sch['school_level'] ?? '') ?> &nbsp;·&nbsp; <?= htmlspecialchars(substr($sch['school_address'] ?? '', 0, 35)) ?><?= strlen($sch['school_address'] ?? '') > 35 ? '...' : '' ?></div>
                                </div>
                                <i class="fas fa-arrow-right" style="margin-left:auto;color:#7c3aed;font-size:12px;"></i>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php elseif (!empty($registered_schools) && count($registered_schools) === 1): ?>
                    <!-- Single sekolah terdaftar di SaaS -->
                    <a href="laporan_harian/index.php?school=<?= urlencode($registered_schools[0]['school_code']) ?>" class="btn btn-primary">
                        <i class="fas fa-school"></i> Masuk ke <?= htmlspecialchars($registered_schools[0]['school_name']) ?> <i class="fas fa-rocket"></i>
                    </a>
                    <?php else: ?>
                    <!-- Mode default / single-tenant lama -->
                    <a href="laporan_harian/" class="btn btn-primary">
                        Portal Masuk <i class="fas fa-rocket"></i>
                    </a>
                    <?php endif; ?>
                    <a href="#features" class="btn btn-secondary">
                        Pelajari Fitur
                    </a>
                </div>

            </div>

            <!-- Interactive App Dashboard Mockup -->
            <div class="glass-panel dashboard-mockup" data-aos="zoom-in" data-aos-duration="1000">
                <!-- Floating Widgets -->
                <div class="widget-float widget-float-1">
                    <div class="logo-icon"
                        style="width: 32px; height: 32px; background: rgba(16,185,129,0.1); color: #10b981; font-size: 0.85rem; box-shadow: none;">
                        <i class="fas fa-check-double"></i>
                    </div>
                    <div>
                        <div style="font-size: 0.65rem; color: var(--text-muted);">Kehadiran Guru</div>
                        <div style="font-size: 0.85rem; font-weight: 700; color: var(--text-primary);">98.4% (Hadir)
                        </div>
                    </div>
                </div>

                <div class="widget-float widget-float-2">
                    <div class="logo-icon"
                        style="width: 32px; height: 32px; background: rgba(6,182,212,0.1); color: #06b6d4; font-size: 0.85rem; box-shadow: none;">
                        <i class="fas fa-map-marker-alt"></i>
                    </div>
                    <div>
                        <div style="font-size: 0.65rem; color: var(--text-muted);">Presensi Geotagging</div>
                        <div style="font-size: 0.8rem; font-weight: 700; color: var(--text-primary);">S: -7.243, E:
                            112.754</div>
                    </div>
                </div>

                <div class="mock-sidebar">
                    <div class="sidebar-dot active"><i class="fas fa-home"></i></div>
                    <div class="sidebar-dot"><i class="fas fa-clipboard-user"></i></div>
                    <div class="sidebar-dot"><i class="fas fa-book"></i></div>
                    <div class="sidebar-dot"><i class="fas fa-chart-line"></i></div>
                </div>

                <div class="mock-topbar">
                    <div class="mock-search">
                        <i class="fas fa-search"></i>
                        <span>Cari modul sekolah...</span>
                    </div>
                    <div class="mock-user">
                        <i class="far fa-bell" style="color: var(--text-muted); cursor: pointer;"></i>
                        <div class="mock-avatar">AD</div>
                    </div>
                </div>

                <div class="mock-content">
                    <div class="mock-panel">
                        <div class="mock-panel-title">
                            <span>Statistik Laporan</span>
                            <span class="mock-badge">Hari Ini</span>
                        </div>
                        <div class="mock-chart-container">
                            <svg class="mock-chart-svg" viewBox="0 0 100 50">
                                <defs>
                                    <linearGradient id="chartGlow" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="var(--primary)" stop-opacity="0.3"></stop>
                                        <stop offset="100%" stop-color="var(--primary)" stop-opacity="0"></stop>
                                    </linearGradient>
                                </defs>
                                <path fill="url(#chartGlow)"
                                    d="M 0 50 L 0 40 L 20 25 L 40 38 L 60 12 L 80 18 L 100 5 L 100 50 Z"></path>
                                <path class="chart-path" fill="none" stroke="var(--primary)" stroke-width="2.5"
                                    d="M 0 40 L 20 25 L 40 38 L 60 12 L 80 18 L 100 5"></path>
                            </svg>
                        </div>
                    </div>

                    <div class="mock-panel" style="gap: 0.6rem;">
                        <div class="mock-panel-title">Aktivitas Mengajar</div>
                        <div class="presence-list">
                            <div class="presence-item">
                                <div class="presence-info">
                                    <div class="presence-icon"><i class="fas fa-user-tie"></i></div>
                                    <span>Budi S.</span>
                                </div>
                                <span class="presence-status online">Mengajar</span>
                            </div>
                            <div class="presence-item">
                                <div class="presence-info">
                                    <div class="presence-icon"><i class="fas fa-user-tie"></i></div>
                                    <span>Siti A.</span>
                                </div>
                                <span class="presence-status online">Mengajar</span>
                            </div>
                            <div class="presence-item">
                                <div class="presence-info">
                                    <div class="presence-icon"><i class="fas fa-user-tie"></i></div>
                                    <span>Ahmad K.</span>
                                </div>
                                <span class="presence-status online">Absen GPS</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Statistics Section -->
    <section class="stats-section">
        <div class="container glass-panel" style="padding: 1.5rem 0;">
            <div class="stats-grid">
                <div class="stat-card" data-aos="fade-up">
                    <div class="stat-number gradient-text" data-target="1200">0</div>
                    <div class="stat-label">Siswa Terdaftar</div>
                </div>
                <div class="stat-card" data-aos="fade-up" data-aos-delay="100">
                    <div class="stat-number gradient-accent" data-target="45">0</div>
                    <div class="stat-label">Guru & Tenaga Pendidik</div>
                </div>
                <div class="stat-card" data-aos="fade-up" data-aos-delay="200">
                    <div class="stat-number gradient-text" data-target="98">0</div>
                    <div class="stat-label">% Presensi Harian Rata-rata</div>
                </div>
                <div class="stat-card" data-aos="fade-up" data-aos-delay="300">
                    <div class="stat-number gradient-accent" data-target="2500">0</div>
                    <div class="stat-label">Laporan Dibuat Bulanan</div>
                </div>
            </div>
        </div>
    </section>

    <!-- Portal Peran Section -->
    <section class="portal-section" id="portal">
        <div class="container">
            <div class="section-header">
                <span class="section-tag">Akses Multi-Peran</span>
                <h2 class="section-title">Masuk ke Portal Pilihan Anda</h2>
                <p class="section-desc">Eduvay menyediakan dasbor khusus untuk setiap elemen sekolah guna mendukung
                    efisiensi koordinasi secara real-time.</p>
            </div>

            <div class="portal-switcher" data-aos="fade-up">
                <button class="portal-tab active" onclick="switchPortal('admin', event)">Admin / Kepala Sekolah</button>
                <button class="portal-tab" onclick="switchPortal('guru', event)">Guru & Pendidik</button>
                <button class="portal-tab" onclick="switchPortal('siswa', event)">Siswa & Orang Tua</button>
            </div>

            <div class="portal-panels" data-aos="fade-up" data-aos-delay="100">
                <!-- Admin Panel -->
                <div class="portal-panel active" id="portal-admin">
                    <div class="portal-panel-info">
                        <div class="portal-icon-box">
                            <i class="fas fa-user-shield"></i>
                        </div>
                        <h3 class="portal-panel-title">Monitoring & Manajemen Sekolah</h3>
                        <p class="portal-panel-desc">
                            Untuk Kepala Sekolah dan Administrator. Pantau seluruh metrik operasional sekolah, analisis
                            rekapitulasi data kehadiran guru, inventaris sekolah, berkas RKAS, serta pembinaan dan
                            evaluasi guru secara terpadu.
                        </p>
                        <div class="portal-feature-list">
                            <div class="portal-feature-item">
                                <i class="fas fa-circle-check"></i>
                                <span>Supervisi akademik & notulen rapat digital</span>
                            </div>
                            <div class="portal-feature-item">
                                <i class="fas fa-circle-check"></i>
                                <span>Verifikasi pengajuan izin & sakit staf</span>
                            </div>
                            <div class="portal-feature-item">
                                <i class="fas fa-circle-check"></i>
                                <span>Buku Kas Umum (BKU) dan laporan BOS</span>
                            </div>
                        </div>
                        <a href="laporan_harian/" class="btn btn-primary">
                            Masuk Portal Admin <i class="fas fa-sign-in-alt"></i>
                        </a>
                    </div>
                    <div class="portal-panel-visual">
                        <div class="portal-illustration">
                            <div class="ill-circle"
                                style="background: radial-gradient(circle, var(--accent) 0%, rgba(0,0,0,0) 70%); top: -30px; left: -30px;">
                            </div>
                            <div class="ill-card">
                                <div class="ill-header">
                                    <div class="presence-icon" style="color: var(--accent);"><i
                                            class="fas fa-chart-pie"></i></div>
                                    <span style="font-size: 0.8rem; font-weight: 700;">Analisis Anggaran BOS</span>
                                </div>
                                <div class="ill-line ill-line-mid"></div>
                                <div class="ill-line ill-line-short"></div>
                                <div
                                    style="display: flex; justify-content: space-between; align-items: center; margin-top: 1rem;">
                                    <span style="font-size: 0.7rem; color: var(--text-muted);">Terserap:</span>
                                    <span
                                        style="font-size: 0.8rem; font-weight: 800; color: var(--accent);">84.2%</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Guru Panel -->
                <div class="portal-panel" id="portal-guru">
                    <div class="portal-panel-info">
                        <div class="portal-icon-box"
                            style="color: var(--secondary); background: rgba(168,85,247,0.1); border-color: rgba(168,85,247,0.2);">
                            <i class="fas fa-user-tie"></i>
                        </div>
                        <h3 class="portal-panel-title">Dokumentasi Aktivitas & Absensi Staf</h3>
                        <p class="portal-panel-desc">
                            Untuk Guru dan Staf Pengajar. Permudah pengisian jurnal mengajar harian, kirim laporan
                            aktivitas terstruktur ke kepala sekolah, lakukan absen masuk-pulang berbasis geotagging
                            lokasi, dan kelola kelengkapan data murid.
                        </p>
                        <div class="portal-feature-list">
                            <div class="portal-feature-item">
                                <i class="fas fa-circle-check"></i>
                                <span>Absensi GPS dengan deteksi koordinat akurat</span>
                            </div>
                            <div class="portal-feature-item">
                                <i class="fas fa-circle-check"></i>
                                <span>Pencatatan Jurnal Mengajar dan rencana kelas</span>
                            </div>
                            <div class="portal-feature-item">
                                <i class="fas fa-circle-check"></i>
                                <span>Upload modul ajar dan evaluasi materi</span>
                            </div>
                        </div>
                        <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
                            <a href="laporan_harian/" class="btn btn-primary">
                                Jurnal & Laporan <i class="fas fa-clipboard-list"></i>
                            </a>
                            <a href="laporan_harian/guru/absensi.php" class="btn btn-secondary">
                                Absen Geotagging <i class="fas fa-map-marker-alt"></i>
                            </a>
                            <a href="Journal/" class="btn btn-secondary">
                                Jurnal Mengajar <i class="fas fa-book"></i>
                            </a>
                        </div>
                    </div>
                    <div class="portal-panel-visual">
                        <div class="portal-illustration">
                            <div class="ill-circle"
                                style="background: radial-gradient(circle, var(--secondary) 0%, rgba(0,0,0,0) 70%); bottom: -30px; right: -30px;">
                            </div>
                            <div class="ill-card" style="animation-delay: -3s;">
                                <div class="ill-header">
                                    <div class="presence-icon" style="color: var(--secondary);"><i
                                            class="fas fa-check-circle"></i></div>
                                    <span style="font-size: 0.8rem; font-weight: 700;">Presensi Hari Ini</span>
                                </div>
                                <div class="ill-line ill-line-mid"></div>
                                <div class="ill-line ill-line-short"></div>
                                <div
                                    style="display: flex; justify-content: space-between; align-items: center; margin-top: 1rem;">
                                    <span style="font-size: 0.7rem; color: var(--text-muted);">Status:</span>
                                    <span style="font-size: 0.8rem; font-weight: 800; color: #10b981;">Hadir
                                        (GPS)</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Siswa Panel -->
                <div class="portal-panel" id="portal-siswa">
                    <div class="portal-panel-info">
                        <div class="portal-icon-box"
                            style="color: var(--accent); background: rgba(6,182,212,0.1); border-color: rgba(6,182,212,0.2);">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                        <h3 class="portal-panel-title">Pengembangan Literasi & Numerasi</h3>
                        <p class="portal-panel-desc">
                            Untuk Siswa dan Orang Tua. Dukung gerakan peningkatan kemampuan literasi melalui program
                            Linum. Laporkan buku yang sedang dibaca, buat rangkuman belajar terpadu, dan pantau
                            sertifikat literasi digital.
                        </p>
                        <div class="portal-feature-list">
                            <div class="portal-feature-item">
                                <i class="fas fa-circle-check"></i>
                                <span>Pencatatan progres membaca buku mandiri</span>
                            </div>
                            <div class="portal-feature-item">
                                <i class="fas fa-circle-check"></i>
                                <span>Submit rangkuman dan ulasan buku secara online</span>
                            </div>
                            <div class="portal-feature-item">
                                <i class="fas fa-circle-check"></i>
                                <span>Analitik pencapaian literasi kelas & individu</span>
                            </div>
                        </div>
                        <a href="linum/" class="btn btn-primary">
                            Akses Portal Siswa <i class="fas fa-book-open"></i>
                        </a>
                    </div>
                    <div class="portal-panel-visual">
                        <div class="portal-illustration">
                            <div class="ill-circle"
                                style="background: radial-gradient(circle, var(--accent) 0%, rgba(0,0,0,0) 70%); top: 10px; right: 10px;">
                            </div>
                            <div class="ill-card" style="animation-delay: -1.5s;">
                                <div class="ill-header">
                                    <div class="presence-icon" style="color: var(--accent);"><i
                                            class="fas fa-book-reader"></i></div>
                                    <span style="font-size: 0.8rem; font-weight: 700;">Progress Bacaan</span>
                                </div>
                                <div class="ill-line ill-line-mid"></div>
                                <div class="ill-line ill-line-short"></div>
                                <div
                                    style="display: flex; justify-content: space-between; align-items: center; margin-top: 1rem;">
                                    <span style="font-size: 0.7rem; color: var(--text-muted);">Buku: Laskar
                                        Pelangi</span>
                                    <span style="font-size: 0.8rem; font-weight: 800; color: var(--accent);">84%</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Bento Grid Features Section -->
    <section class="features-section" id="features">
        <div class="container">
            <div class="section-header">
                <span class="section-tag">Modul Ekosistem</span>
                <h2 class="section-title">Satu Aplikasi, Ragam Solusi</h2>
                <p class="section-desc">Eduvay menyusun modul penting aktivitas sekolah secara terpadu demi kemudahan
                    manajemen guru dan peningkatan kemampuan siswa.</p>
            </div>

            <div class="bento-grid">
                <!-- Laporan Harian (Large Card) -->
                <a href="laporan_harian/" class="glass-panel bento-card bento-span-2" data-aos="fade-up">
                    <div class="bento-card-bg-glow"></div>
                    <div class="bento-card-content">
                        <div class="bento-icon"><i class="fas fa-clipboard-check"></i></div>
                        <h3>Laporan Harian</h3>
                        <p>Platform pengumpulan jurnal dan dokumentasi aktivitas guru secara terstruktur setiap hari.
                            Memudahkan Kepala Sekolah mengevaluasi efektivitas pembelajaran secara real-time tanpa
                            tumpukan kertas.</p>
                    </div>
                    <div class="bento-link">Akses Modul <i class="fas fa-arrow-right"></i></div>
                </a>

                <!-- Absensi Geotagging -->
                <a href="laporan_harian/guru/absensi.php" class="glass-panel bento-card" data-aos="fade-up" data-aos-delay="100">
                    <div class="bento-card-bg-glow"></div>
                    <div class="bento-card-content">
                        <div class="bento-icon"><i class="fas fa-map-marker-alt"></i></div>
                        <h3>Absensi Geotagging</h3>
                        <p>Absensi kehadiran berbasis lokasi GPS. Menghindari presensi fiktif dan meningkatkan
                            akuntabilitas posisi guru dengan validasi jarak radius sekolah.</p>
                    </div>
                    <div class="bento-link">Akses Modul <i class="fas fa-arrow-right"></i></div>
                </a>

                <!-- Literasi & Numerasi -->
                <a href="linum/" class="glass-panel bento-card" data-aos="fade-up" data-aos-delay="200">
                    <div class="bento-card-bg-glow"></div>
                    <div class="bento-card-content">
                        <div class="bento-icon"><i class="fas fa-book-reader"></i></div>
                        <h3>Literasi & Numerasi</h3>
                        <p>Program Linum interaktif untuk siswa melaporkan log bacaan harian, mengunggah ringkasan
                            materi, serta mengikuti tantangan literasi terpandu.</p>
                    </div>
                    <div class="bento-link">Akses Modul <i class="fas fa-arrow-right"></i></div>
                </a>

                <!-- Jurnal Mengajar -->
                <a href="Journal/" class="glass-panel bento-card" data-aos="fade-up" data-aos-delay="300">
                    <div class="bento-card-bg-glow"></div>
                    <div class="bento-card-content">
                        <div class="bento-icon"><i class="fas fa-file-invoice"></i></div>
                        <h3>Jurnal Mengajar</h3>
                        <p>Jurnal materi ajar harian. Rekam secara terperinci materi yang diajarkan, kompetensi dasar,
                            serta catatan kejadian kelas secara periodik.</p>
                    </div>
                    <div class="bento-link">Akses Modul <i class="fas fa-arrow-right"></i></div>
                </a>

                <!-- Administrasi Kelas -->
                <a href="laporan_harian/" class="glass-panel bento-card" data-aos="fade-up" data-aos-delay="400">
                    <div class="bento-card-bg-glow"></div>
                    <div class="bento-card-content">
                        <div class="bento-icon"><i class="fas fa-users-cog"></i></div>
                        <h3>Administrasi Kelas</h3>
                        <p>Kelola data murid, riwayat mutasi, pencatatan prestasi, poin pelanggaran tata tertib, jadwal
                            piket kelas, hingga denah tempat duduk secara komprehensif.</p>
                    </div>
                    <div class="bento-link">Akses Modul <i class="fas fa-arrow-right"></i></div>
                </a>

                <!-- Monitoring & Analitik (Large Card) -->
                <a href="laporan_harian/" class="glass-panel bento-card bento-span-2" data-aos="fade-up"
                    data-aos-delay="500">
                    <div class="bento-card-bg-glow"></div>
                    <div class="bento-card-content">
                        <div class="bento-icon"><i class="fas fa-chart-line"></i></div>
                        <h3>Monitoring & Analitik</h3>
                        <p>Visualisasi data kinerja sekolah dalam format grafik informatif. Pantau tingkat kehadiran
                            rata-rata guru per semester, jumlah laporan terkumpul, serta kemajuan mutu literasi siswa
                            demi pengambilan keputusan strategis.</p>
                    </div>
                    <div class="bento-link">Akses Modul <i class="fas fa-arrow-right"></i></div>
                </a>
            </div>
        </div>
    </section>

    <!-- Footer Section -->
    <footer class="footer">
        <div class="container">
            <div class="footer-grid">
                <div class="footer-info">
                    <a href="#" class="logo">
                        <?php if ($school_logo_path && file_exists($school_logo_path)): ?>
                            <img src="<?php echo htmlspecialchars($school_logo_path); ?>" alt="Logo" class="logo-img">
                        <?php else: ?>
                            <div class="logo-icon">
                                <i class="fas fa-graduation-cap"></i>
                            </div>
                        <?php endif; ?>
                        <span>Eduvay</span>
                    </a>
                    <p class="footer-desc">
                        Sistem Informasi Sekolah Terpadu (Eduvay) adalah solusi digital modern yang dirancang untuk
                        merampingkan proses birokrasi dan dokumentasi akademik sekolah secara cepat, portabel (SQLite),
                        dan efisien.
                    </p>
                    <div class="footer-socials">
                        <a href="#" class="social-btn"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" class="social-btn"><i class="fab fa-twitter"></i></a>
                        <a href="#" class="social-btn"><i class="fab fa-instagram"></i></a>
                        <a href="#" class="social-btn"><i class="fab fa-github"></i></a>
                    </div>
                </div>

                <div>
                    <h4 class="footer-links-title">Peta Navigasi</h4>
                    <ul class="footer-links">
                        <li><a href="#" class="footer-link">Beranda Utama</a></li>
                        <li><a href="#features" class="footer-link">Fitur & Modul</a></li>
                        <li><a href="#portal" class="footer-link">Akses Portal</a></li>
                        <li><a href="laporan_harian/" class="footer-link">Administrasi Guru</a></li>
                    </ul>
                </div>

                <div>
                    <h4 class="footer-links-title">Hubungi Kami</h4>
                    <ul class="footer-links"
                        style="color: var(--text-secondary); font-size: 0.95rem; display: flex; flex-direction: column; gap: 1rem;">
                        <li><i class="fas fa-school" style="margin-right: 0.5rem; color: var(--primary);"></i>
                            <?php echo htmlspecialchars($school_name); ?>
                        </li>
                        <li><i class="fas fa-map-marker-alt" style="margin-right: 0.5rem; color: var(--primary);"></i>
                            Warukulon, Lamongan, Jawa Timur</li>
                        <li><i class="fas fa-envelope" style="margin-right: 0.5rem; color: var(--primary);"></i>
                            info@sekolah.sch.id</li>
                    </ul>
                </div>
            </div>

            <div class="footer-bottom">
                <div class="footer-copyright">
                    &copy; 2026 Sistem Informasi Sekolah Terpadu. All rights reserved. • Powered by <a
                        href="https://vaywinar.web.id" target="_blank">Vaywinar</a>
                </div>
                <div style="display: flex; gap: 1.5rem;">
                    <a href="#" class="footer-link" style="font-size: 0.85rem;">Kebijakan Privasi</a>
                    <a href="#" class="footer-link" style="font-size: 0.85rem;">Syarat & Ketentuan</a>
                </div>
            </div>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        // Initialize AOS Animations
        AOS.init({
            once: true,
            offset: 120,
            duration: 800,
            easing: 'ease-out-cubic'
        });

        // Sticky Header scroll styling
        window.addEventListener('scroll', function () {
            const header = document.querySelector('.header');
            if (window.scrollY > 50) {
                header.classList.add('scrolled');
            } else {
                header.classList.remove('scrolled');
            }
        });

        // Theme Toggle Functionality
        const themeToggleBtn = document.getElementById('themeToggle');
        const themeIcon = themeToggleBtn.querySelector('i');

        // Check local storage for preference
        if (localStorage.getItem('theme') === 'light') {
            document.body.classList.add('light-theme');
            themeIcon.classList.replace('fa-moon', 'fa-sun');
        }

        themeToggleBtn.addEventListener('click', () => {
            document.body.classList.toggle('light-theme');
            const isLight = document.body.classList.contains('light-theme');

            if (isLight) {
                themeIcon.classList.replace('fa-moon', 'fa-sun');
                localStorage.setItem('theme', 'light');
            } else {
                themeIcon.classList.replace('fa-sun', 'fa-moon');
                localStorage.setItem('theme', 'dark');
            }
        });

        // Mouse Shadow Follower
        const mouseGlow = document.getElementById('mouse-glow');
        document.addEventListener('mousemove', (e) => {
            mouseGlow.style.left = e.clientX + 'px';
            mouseGlow.style.top = e.clientY + 'px';
        });

        // Mobile Menu Toggle
        const menuToggle = document.getElementById('menuToggle');
        const navMenu = document.getElementById('navMenu');

        menuToggle.addEventListener('click', () => {
            navMenu.classList.toggle('open');
            const icon = menuToggle.querySelector('i');
            if (navMenu.classList.contains('open')) {
                icon.classList.replace('fa-bars', 'fa-xmark');
            } else {
                icon.classList.replace('fa-xmark', 'fa-bars');
            }
        });

        // Close mobile menu on click nav links
        const navLinks = document.querySelectorAll('.nav-link');
        navLinks.forEach(link => {
            link.addEventListener('click', () => {
                navMenu.classList.remove('open');
                menuToggle.querySelector('i').classList.replace('fa-xmark', 'fa-bars');
            });
        });

        // Portal Section Switcher
        function switchPortal(role, ev) {
            // Remove active class from all tabs
            const tabs = document.querySelectorAll('.portal-tab');
            tabs.forEach(tab => tab.classList.remove('active'));

            // Find current tab and make active
            const evt = ev || (typeof event !== 'undefined' ? event : null);
            if (evt && evt.target) {
                evt.target.classList.add('active');
            }

            // Fade out current panel, fade in selected panel
            const panels = document.querySelectorAll('.portal-panel');
            panels.forEach(panel => {
                panel.classList.remove('active');
            });

            document.getElementById(`portal-${role}`).classList.add('active');
        }

        // Animate stats counter when visible
        const statsSection = document.querySelector('.stats-section');
        const stats = document.querySelectorAll('.stat-number');
        let animated = false;

        function startCounters() {
            stats.forEach(stat => {
                const target = parseInt(stat.getAttribute('data-target'));
                const duration = 2000; // 2 seconds
                const increment = target / (duration / 16); // 60 FPS
                let current = 0;

                const updateCount = () => {
                    current += increment;
                    if (current < target) {
                        stat.textContent = Math.floor(current).toLocaleString('id-ID');
                        if (target === 98) stat.textContent += '%';
                        if (target === 1200 || target === 2500) stat.textContent += '+';
                        if (target === 45) stat.textContent += '+';
                        requestAnimationFrame(updateCount);
                    } else {
                        stat.textContent = target.toLocaleString('id-ID');
                        if (target === 98) stat.textContent += '%';
                        if (target === 1200 || target === 2500) stat.textContent += '+';
                        if (target === 45) stat.textContent += '+';
                    }
                };

                updateCount();
            });
        }

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting && !animated) {
                    startCounters();
                    animated = true;
                }
            });
        }, { threshold: 0.5 });

        observer.observe(statsSection);
    </script>

    <!-- School Selector Dropdown Script -->
    <script>
        function toggleSchoolDropdown() {
            const dd = document.getElementById('schoolDropdown');
            if (dd) {
                dd.style.display = dd.style.display === 'none' ? 'block' : 'none';
            }
        }
        // Close dropdown if clicking outside
        document.addEventListener('click', function(e) {
            const wrap = document.getElementById('school-selector-wrap');
            if (wrap && !wrap.contains(e.target)) {
                const dd = document.getElementById('schoolDropdown');
                if (dd) dd.style.display = 'none';
            }
        });
    </script>

    <!-- Superadmin link (tersembunyi di footer) -->
    <div style="text-align:center;padding:8px;font-size:11px;">
        <a href="superadmin/" style="color:rgba(255,255,255,0.12);text-decoration:none;" title="Superadmin Panel">
            ⚙ Admin
        </a>
    </div>
</body>

</html>