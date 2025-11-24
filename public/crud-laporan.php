<?php
/**
 * crud-laporan.php - DIPERBAIKI
 * Menampilkan & mengelola laporan penggunaan dana campaign
 * Database Oracle (oci8)
 */
session_start();
require_once '../config/db.php';

// -----------------------------------------------------
// Pastikan penerima login
// -----------------------------------------------------
$username_penerima = $_SESSION['username'] ?? null;

if (!$username_penerima) {
    header("Location: ../auth/login_penerima.php");
    exit;
}

// -----------------------------------------------------
// Ambil id_penerima berdasarkan username login
// -----------------------------------------------------
$id_penerima = null;
$stmt = oci_parse($conn, "SELECT id_penerima FROM penerima WHERE username = :username");
oci_bind_by_name($stmt, ":username", $username_penerima);
oci_execute($stmt);

if ($row = oci_fetch_assoc($stmt)) {
    $id_penerima = intval($row['ID_PENERIMA']);
}
oci_free_statement($stmt);

if (!$id_penerima) {
    header("Location: ../auth/login_penerima.php");
    exit;
}

// -----------------------------------------------------
// Ambil daftar campaign aktif untuk dropdown
// -----------------------------------------------------
$campaigns_aktif = [];
$stmt_camp = oci_parse($conn, "
    SELECT id_campaign, judul_campaign 
    FROM campaign 
    WHERE id_penerima = :id_penerima 
    AND status = 'Aktif'
    ORDER BY judul_campaign
");
oci_bind_by_name($stmt_camp, ":id_penerima", $id_penerima);
oci_execute($stmt_camp);
while ($row = oci_fetch_assoc($stmt_camp)) {
    $campaigns_aktif[] = $row;
}
oci_free_statement($stmt_camp);

// -----------------------------------------------------
// Handle Generate Laporan Bulanan - DIPERBAIKI
// -----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_laporan'])) {
    $bulan = intval($_POST['bulan']);
    $tahun = intval($_POST['tahun']);
    $judul_laporan = trim($_POST['judul_laporan']);
    $id_campaign = isset($_POST['id_campaign']) && !empty($_POST['id_campaign']) ? intval($_POST['id_campaign']) : null;
    
    if ($bulan && $tahun && $judul_laporan) {
        try {
            // Panggil stored procedure yang diperbaiki
            $stmt_proc = oci_parse($conn, "BEGIN GEN_LAPORAN_BULANAN(:id_penerima, :bulan, :tahun, :judul, :id_campaign, :id_laporan); END;");
            
            $id_laporan = null;
            oci_bind_by_name($stmt_proc, ":id_penerima", $id_penerima);
            oci_bind_by_name($stmt_proc, ":bulan", $bulan);
            oci_bind_by_name($stmt_proc, ":tahun", $tahun);
            oci_bind_by_name($stmt_proc, ":judul", $judul_laporan);
            oci_bind_by_name($stmt_proc, ":id_campaign", $id_campaign);
            oci_bind_by_name($stmt_proc, ":id_laporan", $id_laporan, 40, SQLT_INT);
            
            if (oci_execute($stmt_proc)) {
                $_SESSION['success'] = "✅ Laporan berhasil digenerate!";
                if ($id_campaign) {
                    $_SESSION['success'] .= " (ID terakhir: " . $id_laporan . ")";
                } else {
                    $_SESSION['success'] .= " Multiple laporan dibuat untuk semua campaign aktif.";
                }
                header("Location: crud-laporan.php");
                exit;
            } else {
                $err = oci_error($stmt_proc);
                $_SESSION['error'] = "❌ Gagal execute procedure: " . $err['message'];
            }
            oci_free_statement($stmt_proc);
            
        } catch (Exception $e) {
            $_SESSION['error'] = "❌ Gagal generate laporan: " . $e->getMessage();
        }
    } else {
        $_SESSION['error'] = "❌ Semua field harus diisi!";
    }
}

// -----------------------------------------------------
// Jika klik HAPUS laporan
// -----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus'])) {
    $id_laporan = intval($_POST['id_laporan']);

    $del = oci_parse($conn, "DELETE FROM laporan WHERE id_laporan = :id AND id_penerima = :p");
    oci_bind_by_name($del, ":id", $id_laporan);
    oci_bind_by_name($del, ":p", $id_penerima);

    if (@oci_execute($del, OCI_NO_AUTO_COMMIT)) {
        oci_commit($conn);
        $_SESSION['success'] = "✅ Laporan berhasil dihapus";
        header("Location: crud-laporan.php");
        exit;
    } else {
        oci_rollback($conn);
        $err = oci_error($del);
        $_SESSION['error'] = "❌ Gagal menghapus laporan: " . $err['message'];
    }
}

// -----------------------------------------------------
// Ambil semua laporan milik penerima
// -----------------------------------------------------
$laporan = [];

$sql = oci_parse(
    $conn,
    "SELECT
        l.id_laporan,
        l.judul_laporan,
        l.total_dana_terkumpul,
        l.tanggal_generate,
        l.bulan,
        l.tahun,
        l.jumlah_donatur,
        c.judul_campaign
     FROM laporan l
     JOIN campaign c ON l.id_campaign = c.id_campaign
     WHERE l.id_penerima = :p
     ORDER BY l.tahun DESC, l.bulan DESC, l.tanggal_generate DESC"
);

oci_bind_by_name($sql, ":p", $id_penerima);
oci_execute($sql);

while ($row = oci_fetch_assoc($sql)) {
    $laporan[] = $row;
}

oci_free_statement($sql);

// -----------------------------------------------------
// Helper functions
// -----------------------------------------------------
function rupiah($n) {
    return 'Rp ' . number_format(floatval($n), 0, ',', '.');
}

function namaBulan($bulan) {
    $nama_bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];
    return $nama_bulan[$bulan] ?? 'Unknown';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Laporan — Dashboard Takmir</title>
    <link rel="stylesheet" href="../assets/css/crud-donatur.css">
    <link rel="stylesheet" href="../assets/css/crud-laporan.css">
    <style>
        .form-generate {
            background: #f8fff8;
            border: 1px solid #dfede4;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2f4a2f;
            font-size: 14px;
        }
        .form-group input, .form-group select {
            padding: 10px 15px;
            border: 1px solid #c8d8ca;
            border-radius: 8px;
            width: 250px;
            font-size: 14px;
            transition: border 0.3s ease;
        }
        .form-group input:focus, .form-group select:focus {
            border-color: #90c943;
            outline: none;
            box-shadow: 0 0 0 3px rgba(144, 201, 67, 0.1);
        }
        .btn-generate {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        .btn-generate:hover {
            background: linear-gradient(135deg, #218838, #1ea085);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(40, 167, 69, 0.3);
        }
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 600;
            border-left: 4px solid;
        }
        .alert-success {
            background: #e8f5e8;
            color: #2e7d32;
            border-left-color: #4caf50;
        }
        .alert-error {
            background: #ffebee;
            color: #c62828;
            border-left-color: #f44336;
        }
        .badge {
            background: linear-gradient(135deg, #90c943, #6ba832);
            color: white;
            padding: 6px 12px;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }
        .no-bulan {
            color: #888;
            font-style: italic;
            font-size: 0.9rem;
        }
        .periode-info {
            font-weight: 600;
            color: #2f4a2f;
        }
        .table-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn-detail {
            background: #17a2b8;
            color: white;
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            font-size: 0.8rem;
            cursor: pointer;
        }
        .btn-detail:hover {
            background: #138496;
        }
        .info-text {
            font-size: 0.85rem;
            color: #666;
            margin-top: 5px;
            display: block;
        }
    </style>
</head>

<body>

<!-- ================= WRAPPER ================= -->
<div class="wrap">

<!-- SIDEBAR -->
<aside class="sidebar">
    <h3>Menu Admin</h3>
    <div class="side-list">
        <a href="dashboard_penerima.php">Dashboard</a>
        <a href="crud-campaign.php">Kelola Campaign</a>
        <a href="crud-donasi.php">Kelola Donasi</a>
        <a href="crud-donatur.php">Kelola Donatur</a>
        <a href="crud-laporan.php" class="active">Laporan Donasi</a>
        <a href="penarikan_dana.php">Penarikan Dana</a>
        <a href="../controller/logout_penerimaController.php" class="logout">Logout</a>
    </div>
</aside>

<!-- CONTENT -->
<main class="content">

    <h1 style="color:#2f4a2f; font-size:28px; font-weight:700; margin-bottom:8px;">
        📊 Kelola Laporan
    </h1>
    <p style="color:#777; margin-bottom:25px;">Transparansi penggunaan dana setiap campaign</p>

    <!-- Notifikasi -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success">
            <?= $_SESSION['success']; unset($_SESSION['success']); ?>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-error">
            <?= $_SESSION['error']; unset($_SESSION['error']); ?>
        </div>
    <?php endif; ?>

    <!-- FORM GENERATE LAPORAN BULANAN - DIPERBAIKI -->
    <div class="form-generate">
        <h3 style="margin-bottom:20px; color:#2f4a2f; font-size:20px;">🚀 Generate Laporan Bulanan</h3>
        <form method="POST">
            <div style="display: flex; gap: 20px; flex-wrap: wrap;">
                <div class="form-group">
                    <label>📅 Bulan</label>
                    <select name="bulan" required>
                        <option value="">Pilih Bulan</option>
                        <?php for($i=1; $i<=12; $i++): ?>
                            <option value="<?= $i ?>" <?= $i == date('n') ? 'selected' : '' ?>>
                                <?= namaBulan($i) ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>📅 Tahun</label>
                    <input type="number" name="tahun" min="2020" max="2030" value="<?= date('Y') ?>" required>
                </div>
                
                <div class="form-group">
                    <label>🎯 Pilih Campaign</label>
                    <select name="id_campaign">
                        <option value="">-- Semua Campaign Aktif --</option>
                        <?php foreach ($campaigns_aktif as $camp): ?>
                            <option value="<?= $camp['ID_CAMPAIGN'] ?>">
                                <?= htmlspecialchars($camp['JUDUL_CAMPAIGN']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span class="info-text">
                        Kosongkan untuk generate laporan semua campaign aktif yang memiliki donasi
                    </span>
                </div>
                
                <div class="form-group">
                    <label>📝 Judul Laporan</label>
                    <input type="text" name="judul_laporan" 
                           placeholder="Contoh: Laporan Donasi Bulan <?= namaBulan(date('n')) ?> <?= date('Y') ?>" 
                           required style="width: 350px;">
                    <span class="info-text">
                        Judul akan ditambahkan dengan nama campaign secara otomatis
                    </span>
                </div>
            </div>
            
            <button type="submit" name="generate_laporan" class="btn-generate">
                📈 Generate Laporan Bulanan
            </button>
        </form>
    </div>

    <!-- TABLE PANEL -->
    <div class="panel">
        <h3 style="margin-bottom:20px; color:#2f4a2f; font-size:20px;">📋 Daftar Laporan</h3>

        <?php if (empty($laporan)) : ?>
            <div style="text-align:center; padding:40px; color:#888; background:#f9f9f9; border-radius:8px;">
                <p style="font-size:16px; margin-bottom:10px;">📭 Belum ada laporan</p>
                <p style="font-size:14px;">Gunakan form di atas untuk generate laporan pertama Anda</p>
            </div>
        <?php else : ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Periode</th>
                            <th>Judul Laporan</th>
                            <th>Campaign</th>
                            <th>Total Dana</th>
                            <th>Donatur</th>
                            <th>Tanggal Generate</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($laporan as $l) : ?>
                            <tr>
                                <td>
                                    <?php if (!empty($l['BULAN'])): ?>
                                        <div class="periode-info">
                                            <?= namaBulan($l['BULAN']) ?> <?= $l['TAHUN'] ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="no-bulan">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($l['JUDUL_LAPORAN']) ?></strong>
                                </td>
                                <td><?= htmlspecialchars($l['JUDUL_CAMPAIGN']) ?></td>
                                <td style="font-weight:bold; color:#2e7d32;">
                                    <?= rupiah($l['TOTAL_DANA_TERKUMPUL']) ?>
                                </td>
                                <td>
                                    <?php if (!empty($l['JUMLAH_DONATUR'])): ?>
                                        <span class="badge"><?= $l['JUMLAH_DONATUR'] ?> donatur</span>
                                    <?php else: ?>
                                        <span style="color:#888;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small style="color:#666;">
                                        <?= date('d M Y H:i', strtotime($l['TANGGAL_GENERATE'])) ?>
                                    </small>
                                </td>
                                <td>
                                    <div class="table-actions">
                                        <a href="detail_laporan.php?id=<?= $l['ID_LAPORAN'] ?>" 
                                           class="btn-detail">
                                           Detail
                                        </a>

                                        <form method="POST" style="display:inline;"
                                              onsubmit="return confirm('Yakin menghapus laporan ini?')">
                                            <input type="hidden" name="id_laporan" value="<?= $l['ID_LAPORAN'] ?>">
                                            <button type="submit" name="hapus" class="btn small danger">
                                                Hapus
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

</main>
</div>

<!-- ================= FOOTER ================= -->
<footer>
    © 2025 Masjid Al-Falah — Dashboard Takmir
</footer>

</body>
</html>

<?php oci_close($conn); ?>