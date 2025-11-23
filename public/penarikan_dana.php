<?php
session_start();
require_once '../config/db.php';

// Cek login penerima
$username_penerima = $_SESSION['username'] ?? null;
if (!$username_penerima) {
    header("Location: ../auth/login_penerima.php");
    exit;
}

// Ambil id_penerima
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

// Handle ajukan penarikan dana
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajukan_penarikan'])) {
    $id_campaign = intval($_POST['id_campaign']);
    $judul = trim($_POST['judul_penarikan']);
    $deskripsi = trim($_POST['deskripsi']);
    $jumlah = floatval(str_replace(['.', ','], '', $_POST['jumlah']));
    $tanggal = $_POST['tanggal_penarikan'];
    $bukti_path = trim($_POST['bukti_path']); // Input path manual

    // Cek apakah campaign sudah selesai dan punya dana cukup
    $stmt_cek = oci_parse($conn, "
        SELECT c.judul_campaign, c.dana_terkumpul, c.status, c.status_dana
        FROM campaign c 
        WHERE c.id_campaign = :id_campaign 
        AND c.id_penerima = :id_penerima
    ");
    oci_bind_by_name($stmt_cek, ":id_campaign", $id_campaign);
    oci_bind_by_name($stmt_cek, ":id_penerima", $id_penerima);
    oci_execute($stmt_cek);
    $campaign = oci_fetch_assoc($stmt_cek);
    oci_free_statement($stmt_cek);

    if (!$campaign) {
        $_SESSION['error'] = "❌ Campaign tidak ditemukan";
    } elseif ($campaign['STATUS'] !== 'Selesai') {
        $_SESSION['error'] = "❌ Hanya bisa menarik dana dari campaign yang sudah selesai";
    } elseif ($campaign['STATUS_DANA'] === 'Telah Ditarik') {
        $_SESSION['error'] = "❌ Dana campaign ini sudah ditarik sebelumnya";
    } elseif ($jumlah > $campaign['DANA_TERKUMPUL']) {
        $_SESSION['error'] = "❌ Jumlah penarikan melebihi dana terkumpul";
    } else {
        // Generate ID penarikan
        $stmt_id = oci_parse($conn, "SELECT seq_penarikan_dana.NEXTVAL FROM DUAL");
        oci_execute($stmt_id);
        $row_id = oci_fetch_assoc($stmt_id);
        $id_penarikan = $row_id['NEXTVAL'];
        oci_free_statement($stmt_id);

        // Insert penarikan dana dengan status langsung "Berhasil"
        $stmt_ins = oci_parse($conn, "
            INSERT INTO penarikan_dana (
                id_penarikan, id_campaign, id_penerima, judul_penarikan, 
                deskripsi, jumlah_ditarik, tanggal_penarikan, bukti_penarikan, status_penarikan
            ) VALUES (
                :id, :id_campaign, :id_penerima, :judul, 
                :deskripsi, :jumlah, TO_DATE(:tanggal, 'YYYY-MM-DD'), :bukti, 'Berhasil'
            )
        ");

        oci_bind_by_name($stmt_ins, ":id", $id_penarikan);
        oci_bind_by_name($stmt_ins, ":id_campaign", $id_campaign);
        oci_bind_by_name($stmt_ins, ":id_penerima", $id_penerima);
        oci_bind_by_name($stmt_ins, ":judul", $judul);
        oci_bind_by_name($stmt_ins, ":deskripsi", $deskripsi);
        oci_bind_by_name($stmt_ins, ":jumlah", $jumlah);
        oci_bind_by_name($stmt_ins, ":tanggal", $tanggal);
        oci_bind_by_name($stmt_ins, ":bukti", $bukti_path);

        if (oci_execute($stmt_ins)) {
            // Update status dana campaign menjadi "Telah Ditarik"
            $stmt_upd = oci_parse($conn, "
                UPDATE campaign 
                SET status_dana = 'Telah Ditarik',
                    tanggal_penarikan = SYSDATE,
                    catatan_penarikan = :catatan
                WHERE id_campaign = :id_campaign
            ");
            $catatan = "Penarikan berhasil: " . $judul . " - " . $jumlah;
            oci_bind_by_name($stmt_upd, ":catatan", $catatan);
            oci_bind_by_name($stmt_upd, ":id_campaign", $id_campaign);
            oci_execute($stmt_upd);
            oci_free_statement($stmt_upd);

            $_SESSION['success'] = "✅ Penarikan dana berhasil dicatat";
            header("Location: penarikan_dana.php");
            exit;
        }
        oci_free_statement($stmt_ins);
    }
}

// Ambil daftar campaign yang sudah selesai dan belum ditarik
$campaigns = [];
$stmt_camp = oci_parse($conn, "
    SELECT id_campaign, judul_campaign, dana_terkumpul, status_dana
    FROM campaign 
    WHERE id_penerima = :id_penerima 
    AND status = 'Selesai'
    AND status_dana IN ('Terkumpul', 'Dalam Proses')
    ORDER BY tanggal_deadline DESC
");
oci_bind_by_name($stmt_camp, ":id_penerima", $id_penerima);
oci_execute($stmt_camp);
while ($row = oci_fetch_assoc($stmt_camp)) {
    $campaigns[] = $row;
}
oci_free_statement($stmt_camp);

// Ambil riwayat penarikan
$penarikan_list = [];
$stmt_pen = oci_parse($conn, "
    SELECT p.*, c.judul_campaign, c.dana_terkumpul
    FROM penarikan_dana p
    JOIN campaign c ON p.id_campaign = c.id_campaign
    WHERE p.id_penerima = :id_penerima
    ORDER BY p.tanggal_penarikan DESC
");
oci_bind_by_name($stmt_pen, ":id_penerima", $id_penerima);
oci_execute($stmt_pen);
while ($row = oci_fetch_assoc($stmt_pen)) {
    $penarikan_list[] = $row;
}
oci_free_statement($stmt_pen);

function rupiah($n) {
    return 'Rp ' . number_format(floatval($n), 0, ',', '.');
}

function getStatusBadgeClass($status) {
    $status = strtolower($status);
    switch ($status) {
        case 'berhasil': return 'status-berhasil';
        case 'diajukan': return 'status-diajukan';
        case 'ditolak': return 'status-ditolak';
        default: return 'status-default';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penarikan Dana - Takmir</title>
    <link rel="stylesheet" href="../assets/css/penarikan.css">
    <style>
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .status-berhasil {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .status-diajukan {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        .status-ditolak {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .status-default {
            background: #e2e3e5;
            color: #383d41;
            border: 1px solid #d6d8db;
        }
        .helper-text {
            font-size: 0.85rem;
            color: #6c757d;
            margin-top: 5px;
            display: block;
        }
        .required::after {
            content: " *";
            color: #dc3545;
        }
    </style>
</head>
<body>

<div class="wrap">

    <!-- SIDEBAR -->
    <div class="sidebar">
        <h3>Menu Admin</h3>
        <div class="side-list">
            <a href="dashboard_penerima.php">Dashboard</a>
            <a href="crud-campaign.php">Kelola Campaign</a>
            <a href="crud-donasi.php">Kelola Donasi</a>
            <a href="crud-donatur.php">Kelola Donatur</a>
            <a href="crud-laporan.php">Laporan Donasi</a>
            <a href="penarikan_dana.php" class="active">Penarikan Dana</a>
            <a href="../controller/logout_penerimaController.php" class="logout">Logout</a>
        </div>
    </div>

    <!-- CONTENT -->
    <div class="content">

        <div class="page-head">
            <h1>💰 Penarikan Dana Campaign</h1>
            <p>Catat penarikan dana dari campaign yang sudah selesai</p>
        </div>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert success">
                <?= $_SESSION['success']; unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert error">
                <?= $_SESSION['error']; unset($_SESSION['error']); ?>
            </div>
        <?php endif; ?>

        <!-- Form Ajukan Penarikan -->
        <div class="panel">
            <h2>➕ Catat Penarikan Dana</h2>
            
            <?php if (empty($campaigns)): ?>
                <div class="alert info">
                    <p><strong>📭 Tidak ada campaign yang bisa ditarik dananya.</strong></p>
                    <p>Pastikan:</p>
                    <ul style="margin-left: 1.5rem; margin-top: 0.5rem;">
                        <li>Campaign sudah berstatus <strong>"Selesai"</strong></li>
                        <li>Dana belum ditarik sebelumnya</li>
                        <li>Ada dana yang terkumpul</li>
                    </ul>
                </div>
            <?php else: ?>
                <form method="POST">
                    <div class="form-group">
                        <label for="id_campaign" class="required">Pilih Campaign</label>
                        <select name="id_campaign" id="id_campaign" required onchange="updateDanaTerkumpul(this)">
                            <option value="">-- Pilih Campaign --</option>
                            <?php foreach ($campaigns as $camp): ?>
                                <option value="<?= $camp['ID_CAMPAIGN'] ?>" data-dana="<?= $camp['DANA_TERKUMPUL'] ?>">
                                    <?= htmlspecialchars($camp['JUDUL_CAMPAIGN']) ?> 
                                    (<?= rupiah($camp['DANA_TERKUMPUL']) ?>)
                                    - Status: <?= $camp['STATUS_DANA'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="judul_penarikan" class="required">Judul Penarikan</label>
                        <input type="text" id="judul_penarikan" name="judul_penarikan" 
                               placeholder="Contoh: Penarikan dana untuk pembangunan tahap 1" required>
                    </div>

                    <div class="form-group">
                        <label for="deskripsi" class="required">Deskripsi Penggunaan</label>
                        <textarea id="deskripsi" name="deskripsi" rows="4" 
                                  placeholder="Jelaskan secara detail untuk apa dana akan digunakan..." required></textarea>
                    </div>

                    <div class="form-group">
                        <label for="jumlah" class="required">Jumlah yang Ditarik</label>
                        <input type="text" id="jumlah" name="jumlah" placeholder="Contoh: 5000000" required>
                        <span class="helper-text">Maksimal: <span id="maxDana">Rp 0</span></span>
                    </div>

                    <div class="form-group">
                        <label for="tanggal_penarikan" class="required">Tanggal Penarikan</label>
                        <input type="date" id="tanggal_penarikan" name="tanggal_penarikan" 
                               value="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="bukti_path">Path Bukti (Opsional)</label>
                        <input type="text" id="bukti_path" name="bukti_path" 
                               placeholder="Contoh: assets/img/bukti/struk-transfer.jpg">
                        <span class="helper-text">Contoh path: assets/img/bukti/nama-file.jpg</span>
                    </div>

                    <button type="submit" name="ajukan_penarikan" class="btn primary">
                        💾 Simpan Penarikan Dana
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <!-- Riwayat Penarikan -->
        <div class="panel">
            <h2>📋 Riwayat Penarikan Dana</h2>
            
            <?php if (empty($penarikan_list)): ?>
                <div class="empty-state">Belum ada riwayat penarikan dana</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Campaign</th>
                                <th>Judul Penarikan</th>
                                <th>Jumlah</th>
                                <th>Status</th>
                                <th>Bukti</th>
                                <th>Deskripsi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($penarikan_list as $p): 
                                $status_class = getStatusBadgeClass($p['STATUS_PENARIKAN'] ?? 'Berhasil');
                            ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($p['TANGGAL_PENARIKAN'])) ?></td>
                                    <td><?= htmlspecialchars($p['JUDUL_CAMPAIGN']) ?></td>
                                    <td><?= htmlspecialchars($p['JUDUL_PENARIKAN']) ?></td>
                                    <td class="amount-highlight"><?= rupiah($p['JUMLAH_DITARIK']) ?></td>
                                    <td>
                                        <span class="status-badge <?= $status_class ?>">
                                            <?= $p['STATUS_PENARIKAN'] ?? 'Berhasil' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($p['BUKTI_PENARIKAN'])): ?>
                                            <a href="../<?= htmlspecialchars($p['BUKTI_PENARIKAN']) ?>" 
                                               target="_blank" 
                                               style="color: #007bff; text-decoration: none;">
                                                📎 Lihat
                                            </a>
                                        <?php else: ?>
                                            <span style="color: #6c757d;">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($p['DESKRIPSI'] ?? '-') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<footer>
    <p>© 2025 Takmir Masjid — Sistem Donasi</p>
</footer>

<script>
    function updateDanaTerkumpul(select) {
        const selectedOption = select.options[select.selectedIndex];
        const danaTerkumpul = selectedOption.getAttribute('data-dana') || 0;
        const formattedAmount = 'Rp ' + parseInt(danaTerkumpul).toLocaleString('id-ID');
        
        document.getElementById('maxDana').textContent = formattedAmount;
        document.getElementById('jumlah').placeholder = 'Maksimal: ' + formattedAmount;
    }

    // Format amount input
    document.getElementById('jumlah')?.addEventListener('input', function(e) {
        // Remove non-numeric characters
        let value = this.value.replace(/[^\d]/g, '');
        
        // Format with thousand separators
        if (value) {
            value = parseInt(value, 10).toLocaleString('id-ID');
        }
        
        this.value = value;
    });

    // Auto-fill example path
    document.getElementById('bukti_path')?.addEventListener('focus', function() {
        if (!this.value) {
            this.value = 'assets/img/bukti/';
        }
    });
</script>

</body>
</html>
<?php oci_close($conn); ?>