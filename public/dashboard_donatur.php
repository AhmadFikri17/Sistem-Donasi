<?php
/**
 * Dashboard Donatur (Donor Dashboard)
 * Menampilkan riwayat donasi, laporan penggunaan dana, dan statistik donor
 * Database: Oracle (oci8)
 */
session_start();
require_once '../config/db.php';

// Cek apakah user sudah login
$email_donatur = $_SESSION['email'] ?? null;

if (!$email_donatur) {
    header('Location: ../auth/login_donatur.php');
    exit;
}

// Query untuk mendapatkan id_donatur dari email
$id_donatur = null;
$stmt_cek = oci_parse($conn, "SELECT id_donatur FROM donatur WHERE email = :email");
if ($stmt_cek) {
    oci_bind_by_name($stmt_cek, ':email', $email_donatur);
    if (oci_execute($stmt_cek)) {
        if ($row = oci_fetch_assoc($stmt_cek)) {
            $id_donatur = intval($row['ID_DONATUR']);
        }
    }
    oci_free_statement($stmt_cek);
}

if (!$id_donatur) {
    header('Location: ../auth/login_donatur.php');
    exit;
}

// ========================================
// FUNCTIONS
// ========================================

function formatRupiah($num) {
    if ($num === null || $num === '') {
        return 'Rp 0';
    }
    return 'Rp ' . number_format(floatval($num), 0, ',', '.');
}

function safeHtml($value) {
    if ($value === null || $value === '') {
        return '';
    }
    return htmlspecialchars($value);
}

// ========================================
// QUERY DATA STATISTIK DONATUR
// ========================================

// Initialize variables dengan default values
$total_donasi = 0;
$total_nominal = 0;
$program_aktif = 0;
$transparansi_count = 0;

$stmt_stat = oci_parse($conn, "
    SELECT 
        COUNT(DISTINCT d.id_donasi) as total_donasi,
        SUM(d.jumlah_donasi) as total_nominal,
        COUNT(DISTINCT c.id_campaign) as program_count
    FROM donasi d
    LEFT JOIN campaign c ON d.id_campaign = c.id_campaign
    WHERE d.id_donatur = :id_donatur
");

if ($stmt_stat) {
    oci_bind_by_name($stmt_stat, ':id_donatur', $id_donatur);
    if (oci_execute($stmt_stat)) {
        if ($row = oci_fetch_assoc($stmt_stat)) {
            $total_donasi = intval($row['TOTAL_DONASI'] ?? 0);
            $total_nominal = floatval($row['TOTAL_NOMINAL'] ?? 0);
            $program_aktif = intval($row['PROGRAM_COUNT'] ?? 0);
        }
    }
    oci_free_statement($stmt_stat);
}

// ========================================
// QUERY RIWAYAT DONASI (untuk table)
// ========================================
$riwayat_donasi = [];
$stmt_riwayat = oci_parse($conn, "
    SELECT 
        d.id_donasi,
        d.tanggal_donasi,
        d.jumlah_donasi,
        d.is_anonim,
        c.id_campaign,
        c.judul_campaign,
        c.status as campaign_status,
        c.status_dana
    FROM donasi d
    JOIN campaign c ON d.id_campaign = c.id_campaign
    WHERE d.id_donatur = :id_donatur
    ORDER BY d.tanggal_donasi DESC
");

if ($stmt_riwayat) {
    oci_bind_by_name($stmt_riwayat, ':id_donatur', $id_donatur);
    if (oci_execute($stmt_riwayat)) {
        while ($row = oci_fetch_assoc($stmt_riwayat)) {
            $riwayat_donasi[] = $row;
        }
    }
    oci_free_statement($stmt_riwayat);
}

// ========================================
// QUERY TRANSPARANSI PENARIKAN DANA (BARU)
// ========================================
$transparansi_dana = [];
$stmt_transparansi = oci_parse($conn, "
    SELECT DISTINCT
        c.id_campaign,
        c.judul_campaign,
        c.target_dana,
        c.dana_terkumpul,
        c.status_dana,
        c.tanggal_penarikan,
        c.catatan_penarikan,
        pd.judul_penarikan,
        pd.deskripsi as deskripsi_penarikan,
        pd.jumlah_ditarik,
        pd.tanggal_penarikan as tgl_penarikan_detail,
        pd.status_penarikan,
        pd.bukti_penarikan
    FROM campaign c
    LEFT JOIN penarikan_dana pd ON c.id_campaign = pd.id_campaign
    WHERE c.status = 'Selesai'
    AND EXISTS (
        SELECT 1 FROM donasi d 
        WHERE d.id_donatur = :id_donatur 
        AND d.id_campaign = c.id_campaign
    )
    ORDER BY c.tanggal_penarikan DESC, pd.tanggal_penarikan DESC
");

if ($stmt_transparansi) {
    oci_bind_by_name($stmt_transparansi, ':id_donatur', $id_donatur);
    if (oci_execute($stmt_transparansi)) {
        while ($row = oci_fetch_assoc($stmt_transparansi)) {
            $transparansi_dana[] = $row;
        }
    }
    oci_free_statement($stmt_transparansi);
}

$transparansi_count = count($transparansi_dana);

// ========================================
// QUERY LAPORAN PENGGUNAAN DANA (LAMA)
// ========================================
$laporan_list = [];
$stmt_laporan = oci_parse($conn, "
    SELECT 
        lr.id_laporan,
        lr.judul_laporan,
        lr.isi_laporan,
        lr.tanggal_generate,
        lr.total_dana_terkumpul,
        c.judul_campaign
    FROM laporan lr
    JOIN campaign c ON lr.id_campaign = c.id_campaign
    WHERE EXISTS (
        SELECT 1 FROM donasi d2
        WHERE d2.id_donatur = :id_donatur
        AND d2.id_campaign = lr.id_campaign
    )
    ORDER BY lr.tanggal_generate DESC
");

if ($stmt_laporan) {
    oci_bind_by_name($stmt_laporan, ':id_donatur', $id_donatur);
    if (oci_execute($stmt_laporan)) {
        while ($row = oci_fetch_assoc($stmt_laporan)) {
            $laporan_list[] = $row;
        }
    }
    oci_free_statement($stmt_laporan);
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Donatur - Donasi Masjid & Amal</title>
    <link rel="stylesheet" href="../assets/css/dashboard_donatur.css">
    <style>
        /* ================================
           🎨 MODERN DESIGN SYSTEM
           ================================ */
        
        :root {
            --primary: #2f4a2f;
            --primary-light: #3a5c3a;
            --secondary: #90c943;
            --accent: #28a745;
            --danger: #dc3545;
            --warning: #ffc107;
            --info: #17a2b8;
            --light: #f8f9fa;
            --dark: #343a40;
            --gray: #6c757d;
            --gray-light: #e9ecef;
            --border: #dee2e6;
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --radius: 12px;
            --radius-sm: 8px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        /* ================================
           🏛️ TRANSPARANSI SECTION
           ================================ */
        
        .transparansi-section {
            background: linear-gradient(135deg, #ffffff 0%, #f8fff8 100%);
            border-radius: var(--radius);
            padding: 2rem;
            margin-top: 2rem;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-light);
            position: relative;
            overflow: hidden;
        }

        .transparansi-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--secondary), var(--accent));
        }

        .transparansi-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--gray-light);
        }

        .transparansi-header h3 {
            color: var(--primary);
            margin: 0;
            font-size: 1.5rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .transparansi-header h3::before {
            content: '🏛️';
            font-size: 1.3em;
        }

        .info-note {
            background: linear-gradient(135deg, #e8f5e8 0%, #d4edda 100%);
            padding: 1rem 1.25rem;
            border-radius: var(--radius-sm);
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--secondary);
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            box-shadow: var(--shadow);
        }

        .info-note::before {
            content: '💡';
            font-size: 1.2em;
            flex-shrink: 0;
        }

        .info-note strong {
            color: var(--primary);
        }

        /* ================================
           🎯 CAMPAIGN CARDS
           ================================ */
        
        .campaign-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8fff8 100%);
            border: 1px solid var(--gray-light);
            border-radius: var(--radius);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .campaign-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(180deg, var(--secondary), var(--accent));
        }

        .campaign-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-color: var(--secondary);
        }

        .campaign-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .campaign-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.25rem;
        }

        .stat-item {
            background: white;
            padding: 1rem;
            border-radius: var(--radius-sm);
            border: 1px solid var(--gray-light);
            text-align: center;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .stat-item::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--gray-light);
        }

        .stat-item:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        .stat-label {
            font-size: 0.85rem;
            color: var(--gray);
            margin-bottom: 0.5rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-value {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--primary);
        }

        .dana-masuk { color: var(--accent); }
        .dana-keluar { color: var(--danger); }
        .saldo { color: var(--info); }

        /* ================================
           💰 PENARIKAN LIST
           ================================ */
        
        .penarikan-list {
            margin-top: 1.25rem;
        }

        .penarikan-list h4 {
            margin-bottom: 1rem;
            color: var(--primary);
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .penarikan-list h4::before {
            content: '📋';
        }

        .penarikan-item {
            background: white;
            padding: 1.25rem;
            border-radius: var(--radius-sm);
            border-left: 4px solid var(--secondary);
            margin-bottom: 0.75rem;
            transition: var(--transition);
            box-shadow: var(--shadow);
            position: relative;
        }

        .penarikan-item:hover {
            transform: translateX(4px);
            box-shadow: var(--shadow-lg);
        }

        .penarikan-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 0.75rem;
            gap: 1rem;
        }

        .penarikan-judul {
            font-weight: 600;
            color: var(--primary);
            flex: 1;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .penarikan-jumlah {
            font-weight: 700;
            color: var(--danger);
            font-size: 1.1rem;
            white-space: nowrap;
        }

        .penarikan-deskripsi {
            color: var(--gray);
            font-size: 0.9rem;
            line-height: 1.5;
            background: var(--light);
            padding: 0.75rem;
            border-radius: var(--radius-sm);
            margin: 0.5rem 0;
        }

        .penarikan-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 0.75rem;
            padding-top: 0.75rem;
            border-top: 1px solid var(--gray-light);
            font-size: 0.8rem;
            color: var(--gray);
        }

        /* ================================
           🖼️ BUKTI PENARIKAN STYLES
           ================================ */
        
       .bukti-penarikan {
        text-align: center; /* Untuk membuat konten di dalamnya rata tengah */
        margin-top: 1rem;
        padding: 1rem;
        background: var(--light);
        border-radius: var(--radius-sm);
        border: 1px solid var(--border);
        }

        .bukti-title {
            font-weight: 600;
            color: var(--primary);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .bukti-title::before {
            content: '📎';
        }

        .bukti-image {
        max-width: 50%; /* 50% dari container parent */
        max-height: 200px;
        width: auto;
        height: auto;
        border-radius: var(--radius-sm);
        border: 2px solid var(--border);
        transition: var(--transition);
        cursor: pointer;
        object-fit: contain;
        }

        .bukti-image:hover {
            transform: scale(1.02);
            box-shadow: var(--shadow-lg);
        }

        /* Modal untuk preview gambar */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.9);
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal-content {
            margin: auto;
            display: block;
            max-width: 90%;
            max-height: 90%;
            margin-top: 2%;
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
        }

        .modal-close {
            position: absolute;
            top: 20px;
            right: 35px;
            color: white;
            font-size: 40px;
            font-weight: bold;
            cursor: pointer;
            transition: var(--transition);
        }

        .modal-close:hover {
            color: var(--secondary);
            transform: scale(1.1);
        }

        .modal-caption {
            text-align: center;
            color: white;
            padding: 10px 0;
            font-size: 1.1rem;
        }

        /* ================================
           🏷️ STATUS BADGES
           ================================ */
        
        .status-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 1px solid transparent;
        }

        .status-badge::before {
            font-size: 0.7em;
        }

        .status-diajukan { 
            background: #fff3cd; 
            color: #856404;
            border-color: #ffeaa7;
        }
        .status-diajukan::before { content: '⏳'; }

        .status-disetujui { 
            background: #d4edda; 
            color: #155724;
            border-color: #c3e6cb;
        }
        .status-disetujui::before { content: '✅'; }

        .status-ditolak { 
            background: #f8d7da; 
            color: #721c24;
            border-color: #f5c6cb;
        }
        .status-ditolak::before { content: '❌'; }

        .status-terkumpul { 
            background: #e8f4e8; 
            color: var(--primary);
            border-color: #c8e6c9;
        }
        .status-terkumpul::before { content: '💰'; }

        .status-diproses { 
            background: #cce7ff; 
            color: #004085;
            border-color: #b3d7ff;
        }
        .status-diproses::before { content: '⚡'; }

        .status-berhasil { 
            background: #d4edda; 
            color: #155724;
            border-color: #c3e6cb;
        }
        .status-berhasil::before { content: '✅'; }

        /* ================================
           📊 EMPTY STATES
           ================================ */
        
        .empty-transparansi {
            text-align: center;
            padding: 3rem 2rem;
            color: var(--gray);
        }

        .empty-transparansi::before {
            content: '📭';
            font-size: 3rem;
            display: block;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .empty-transparansi p {
            margin: 0;
            font-size: 1.1rem;
        }

        .empty-transparansi p:last-child {
            font-size: 0.9rem;
            margin-top: 0.5rem;
            opacity: 0.8;
        }

        /* ================================
           📱 RESPONSIVE DESIGN
           ================================ */
        
        @media (max-width: 768px) {
            .transparansi-section {
                padding: 1.5rem;
                margin-top: 1.5rem;
            }

            .campaign-stats {
                grid-template-columns: 1fr;
            }

            .campaign-title {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.75rem;
            }

            .penarikan-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.75rem;
            }

            .penarikan-judul {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }

            .penarikan-meta {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }

            .stat-item {
                padding: 0.75rem;
            }

            .stat-value {
                font-size: 1.1rem;
            }

            .modal-content {
                max-width: 95%;
                margin-top: 10%;
            }

            .modal-close {
                top: 10px;
                right: 20px;
                font-size: 30px;
            }
        }

        @media (max-width: 480px) {
            .transparansi-section {
                padding: 1rem;
            }

            .campaign-card {
                padding: 1rem;
            }

            .penarikan-item {
                padding: 1rem;
            }

            .transparansi-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .transparansi-header h3 {
                font-size: 1.3rem;
            }
        }

        /* ================================
           🎭 ANIMATIONS
           ================================ */
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .campaign-card {
            animation: fadeInUp 0.6s ease-out;
        }

        .campaign-card:nth-child(odd) {
            animation-delay: 0.1s;
        }

        .campaign-card:nth-child(even) {
            animation-delay: 0.2s;
        }

        /* ================================
        📏 FIX SPACING ISSUES
        ================================ */
        
        /* Tambahkan margin bottom yang cukup untuk transparansi section */
        .transparansi-section {
            margin-bottom: 3rem !important; /* Tambah ini */
        }

        /* Tambahkan margin top yang cukup untuk riwayat donasi */
        .donasi-box {
            margin-top: 2rem !important; /* Tambah ini */
        }

        /* Beri jarak antara campaign cards */
        .campaign-card {
            margin-bottom: 2rem !important; /* Tambah ini */
        }

        /* Beri jarak antara stats dan section berikutnya */
        .stats-container {
            margin-bottom: 2.5rem !important; /* Tambah ini */
        }

        /* Beri jarak antara penarikan items */
        .penarikan-item {
            margin-bottom: 1.25rem !important; /* Tambah ini */
        }

    </style>
</head>
<body>
    <!-- SIDEBAR -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <a href="../index.php" class="sidebar-logo">
                <span class="icon">🕌</span>
                <span>Donasi Masjid</span>
            </a>
        </div>
        
        <nav class="sidebar-nav">
            <a href="dashboard_donatur.php" class="nav-item active">
                <span class="nav-icon">📊</span>
                <span>Dashboard</span>
            </a>
            <a href="campaign.php" class="nav-item">
                <span class="nav-icon">📋</span>
                <span>Program</span>
            </a>
            <a href="form_donasi.php" class="nav-item">
                <span class="nav-icon">💰</span>
                <span>Donasi</span>
            </a>
            <a href="top_campaign.php" class="nav-item">
                <span class="nav-icon">🏆</span>
                <span>Top Campaign</span>
            </a>
        </nav>
        
        <div class="sidebar-footer">
            <a href="../controller/logout_donaturController.php" class="nav-item logout">
                <span class="nav-icon">🚪</span>
                <span>Logout</span>
            </a>
        </div>
    </aside>

    <!-- MAIN WRAPPER -->
    <div class="main-wrapper">
        <!-- MAIN CONTENT -->
        <main class="main-content">
            <div class="page-header">
                <h1>Dashboard Donatur</h1>
                <p>Selamat datang kembali! Lihat transparansi penggunaan dana dari campaign yang Anda dukung.</p>
            </div>

            <!-- STATISTIK KARTU -->
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-label">Total Donasi</div>
                    <div class="stat-value" id="totalDonasiCount"><?php echo safeHtml($total_donasi); ?> Donasi</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Total Nominal</div>
                    <div class="stat-value" id="totalDonasiNominal"><?php echo formatRupiah($total_nominal); ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Program Didukung</div>
                    <div class="stat-value" id="programAktif"><?php echo safeHtml($program_aktif); ?> Program</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Transparansi</div>
                    <div class="stat-value" id="transparansiCount"><?php echo safeHtml($transparansi_count); ?> Campaign</div>
                </div>
            </div>

            <!-- TRANSPARANSI PENGGUNAAN DANA -->
            <div class="transparansi-section">
                <div class="transparansi-header">
                    <h3>Transparansi Penggunaan Dana</h3>
                </div>
                
                <div class="info-note">
                    <strong>Informasi:</strong> Berikut adalah campaign yang sudah selesai dan proses penarikan dana untuk transparansi penggunaan dana yang Anda donasikan.
                </div>
                
                <?php if (empty($transparansi_dana)): ?>
                    <div class="empty-transparansi">
                        <p>Belum ada data transparansi dana</p>
                        <p>Data akan muncul ketika campaign yang Anda dukung sudah selesai dan dana ditarik untuk digunakan.</p>
                    </div>
                <?php else: ?>
                    <?php
                    $grouped_campaigns = [];
                    foreach ($transparansi_dana as $item) {
                        $campaign_id = $item['ID_CAMPAIGN'];
                        if (!isset($grouped_campaigns[$campaign_id])) {
                            $grouped_campaigns[$campaign_id] = [
                                'campaign' => $item,
                                'penarikan' => []
                            ];
                        }
                        if ($item['JUMLAH_DITARIK']) {
                            $grouped_campaigns[$campaign_id]['penarikan'][] = $item;
                        }
                    }
                    ?>
                    
                    <?php foreach ($grouped_campaigns as $campaign_id => $data): ?>
                        <?php $campaign = $data['campaign']; ?>
                        <div class="campaign-card">
                            <div class="campaign-title">
                                <?= safeHtml($campaign['JUDUL_CAMPAIGN']) ?>
                                <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $campaign['STATUS_DANA'] ?? 'Terkumpul')) ?>">
                                    <?= safeHtml($campaign['STATUS_DANA'] ?? 'Terkumpul') ?>
                                </span>
                            </div>
                            
                            <div class="campaign-stats">
                                <div class="stat-item">
                                    <div class="stat-label">Target Dana</div>
                                    <div class="stat-value"><?= formatRupiah($campaign['TARGET_DANA']) ?></div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-label">Dana Terkumpul</div>
                                    <div class="stat-value dana-masuk"><?= formatRupiah($campaign['DANA_TERKUMPUL']) ?></div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-label">Dana Tersisa</div>
                                    <?php 
                                    $total_ditarik = 0;
                                    foreach ($data['penarikan'] as $penarikan) {
                                        $total_ditarik += $penarikan['JUMLAH_DITARIK'] ?? 0;
                                    }
                                    $sisa_dana = ($campaign['DANA_TERKUMPUL'] ?? 0) - $total_ditarik;
                                    ?>
                                    <div class="stat-value saldo"><?= formatRupiah($sisa_dana) ?></div>
                                </div>
                            </div>
                            
                            <?php if (!empty($data['penarikan'])): ?>
                                <div class="penarikan-list">
                                    <h4>Riwayat Penarikan Dana:</h4>
                                    <?php foreach ($data['penarikan'] as $penarikan): ?>
                                        <div class="penarikan-item">
                                            <div class="penarikan-header">
                                                <div class="penarikan-judul">
                                                    <?= safeHtml($penarikan['JUDUL_PENARIKAN']) ?>
                                                    <span class="status-badge status-<?= strtolower($penarikan['STATUS_PENARIKAN'] ?? 'diajukan') ?>">
                                                        <?= safeHtml($penarikan['STATUS_PENARIKAN'] ?? 'Diajukan') ?>
                                                    </span>
                                                </div>
                                                <div class="penarikan-jumlah">
                                                    - <?= formatRupiah($penarikan['JUMLAH_DITARIK']) ?>
                                                </div>
                                            </div>
                                            <?php if (!empty($penarikan['DESKRIPSI_PENARIKAN'])): ?>
                                                <div class="penarikan-deskripsi">
                                                    <?= safeHtml($penarikan['DESKRIPSI_PENARIKAN']) ?>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <!-- BUKTI PENARIKAN DANA -->
                                            <?php if (!empty($penarikan['BUKTI_PENARIKAN'])): ?>
                                                <div class="bukti-penarikan">
                                                    <div class="bukti-title">Bukti Penarikan Dana:</div>
                                                    <?php
                                                    $bukti_path = $penarikan['BUKTI_PENARIKAN'];
                                                    // Pastikan path relatif dari root website
                                                    if (strpos($bukti_path, '../') === 0) {
                                                        $bukti_path = substr($bukti_path, 3); // Hapus ../ dari awal path
                                                    }
                                                    ?>
                                                    <img src="../<?= safeHtml($bukti_path) ?>" 
                                                         alt="Bukti Penarikan Dana" 
                                                         class="bukti-image"
                                                         onclick="openModal(this)">
                                                    <p style="margin-top: 0.5rem; font-size: 0.8rem; color: var(--gray);">
                                                        Klik gambar untuk memperbesar
                                                    </p>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <div class="penarikan-meta">
                                                <span>Tanggal: <?= date('d M Y', strtotime($penarikan['TGL_PENARIKAN_DETAIL'])) ?></span>
                                                <?php if ($penarikan['BUKTI_PENARIKAN']): ?>
                                                    <span class="status-badge status-berhasil">✅ Bukti tersedia</span>
                                                <?php else: ?>
                                                    <span style="color: var(--gray);">📎 Belum ada bukti</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div style="background: var(--light); padding: 1rem; border-radius: var(--radius-sm); text-align: center; color: var(--gray);">
                                    Dana belum ditarik dari campaign ini
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- RIWAYAT DONASI TABLE -->
            <div class="donasi-box">
                <h3 class="table-title">Riwayat Donasi</h3>
                <table id="donationTable">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Program</th>
                            <th>Jumlah</th>
                            <th>Status Campaign</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if (empty($riwayat_donasi)) {
                            echo "<tr><td colspan='5' style='text-align:center;color:#999;'>Belum ada riwayat donasi</td></tr>";
                        } else {
                            foreach ($riwayat_donasi as $donasi) {
                                $tanggal = !empty($donasi['TANGGAL_DONASI']) && strtotime($donasi['TANGGAL_DONASI']) !== false 
                                    ? date('Y-m-d', strtotime($donasi['TANGGAL_DONASI'])) 
                                    : '-';
                                $status = $donasi['CAMPAIGN_STATUS'] ?? 'Tidak Ada';
                                $status_class = match($status) {
                                    'Aktif' => 'status-aktif',
                                    'Selesai' => 'status-terkumpul',
                                    'Ditangguhkan' => 'status-diproses',
                                    default => 'status-default'
                                };
                                echo "<tr>";
                                echo "<td>" . safeHtml($tanggal) . "</td>";
                                echo "<td>" . safeHtml($donasi['JUDUL_CAMPAIGN'] ?? '') . "</td>";
                                echo "<td>" . formatRupiah($donasi['JUMLAH_DONASI'] ?? 0) . "</td>";
                                echo "<td><span class='status-badge {$status_class}'>" . safeHtml($status) . "</span></td>";
                                echo "</tr>";
                            }
                        }
                        ?>
                    </tbody>
                </table>
            </div>

            <!-- LAPORAN PENGGUNAAN DANA (LAMA) -->
            <div class="donasi-box" style="margin-top:18px;">
                <h3 class="table-title">Laporan Bulanan Donasi</h3>
                <div id="reportsList">
                    <?php
                    if (empty($laporan_list)) {
                        echo "<p style='color:#999;text-align:center;'>Belum ada laporan penggunaan dana</p>";
                    } else {
                        foreach ($laporan_list as $laporan) {
                            $tanggal = !empty($laporan['TANGGAL_GENERATE']) && strtotime($laporan['TANGGAL_GENERATE']) !== false 
                                ? date('Y-m-d', strtotime($laporan['TANGGAL_GENERATE'])) 
                                : '-';
                            $isi = $laporan['ISI_LAPORAN'];
                            if (is_object($isi)) {
                                $isi = $isi->load();
                            }
                            
                            $deskripsi = safeHtml($isi ?? '');
                            
                            if (strlen($deskripsi) > 150) {
                                $deskripsi = substr($deskripsi, 0, 150) . '…';
                            }

                            echo "<div class='report-card'>";
                            echo "<div style='display:flex;justify-content:space-between;align-items:start;'>";
                            echo "<div>";
                            echo "<h4>" . safeHtml($laporan['JUDUL_LAPORAN'] ?? '') . "</h4>";
                            echo "<p class='muted'>" . safeHtml($tanggal) . " • " . safeHtml($laporan['JUDUL_CAMPAIGN'] ?? '') . "</p>";
                            echo "</div>";
                            echo "<div style='text-align:right;'>";
                            echo "<div style='font-size:1.1rem;font-weight:600;color:#2c5f2d;'>" . formatRupiah($laporan['TOTAL_DANA_TERKUMPUL'] ?? 0) . "</div>";
                            echo "</div>";
                            echo "</div>";
                            echo "<p style='margin:10px 0 0 0;color:#666;'>" . $deskripsi . "</p>";
                            echo "</div>";
                        }
                    }
                    ?>
                </div>
            </div>
        </main>

        <!-- FOOTER -->
        <footer class="main-footer">
            <p>© 2025 Masjid Al-Falah | Donasi Masjid & Amal</p>
        </footer>
    </div>

    <!-- MODAL UNTUK PREVIEW GAMBAR -->
    <div id="imageModal" class="modal">
        <span class="modal-close" onclick="closeModal()">&times;</span>
        <img class="modal-content" id="modalImage">
        <div id="modalCaption" class="modal-caption"></div>
    </div>

    <script>
        // Fungsi untuk membuka modal gambar
        function openModal(img) {
            const modal = document.getElementById('imageModal');
            const modalImg = document.getElementById('modalImage');
            const caption = document.getElementById('modalCaption');
            
            modal.style.display = "block";
            modalImg.src = img.src;
            caption.innerHTML = img.alt;
            
            // Tambahkan event listener untuk close modal dengan ESC
            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    closeModal();
                }
            });
        }

        // Fungsi untuk menutup modal
        function closeModal() {
            const modal = document.getElementById('imageModal');
            modal.style.display = "none";
            
            // Hapus event listener
            document.removeEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    closeModal();
                }
            });
        }

        // Close modal ketika klik di luar gambar
        document.getElementById('imageModal').addEventListener('click', function(event) {
            if (event.target === this) {
                closeModal();
            }
        });
    </script>
</body>
</html>

<?php
oci_close($conn);
?>