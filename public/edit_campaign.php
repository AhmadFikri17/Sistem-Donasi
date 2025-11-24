<?php
/**
 * edit_campaign.php
 * Edit campaign untuk penerima — versi dengan input path poster manual
 */

session_start();
require_once '../config/db.php';

// ================================
// Fungsi Helper
// ================================

// htmlspecialchars yang aman
function safe($v){
    if (is_array($v) || is_object($v)) return "";
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}

// Oracle CLOB reader
function readClob($v){
    if (is_object($v) && method_exists($v, "load")) {
        return $v->load();
    }
    return $v;
}

function formatRupiah($num) {
    return 'Rp ' . number_format(floatval($num), 0, ',', '.');
}

// ================================
// Pastikan penerima login
// ================================
$username_penerima = $_SESSION['username'] ?? null;
if (!$username_penerima) {
    header('Location: ../auth/login_penerima.php');
    exit;
}

// Ambil id_penerima
$id_penerima = null;
$stmt_chk = oci_parse($conn, "SELECT id_penerima FROM penerima WHERE username = :username");
oci_bind_by_name($stmt_chk, ':username', $username_penerima);

if (oci_execute($stmt_chk) && ($r = oci_fetch_assoc($stmt_chk))) {
    $id_penerima = intval($r['ID_PENERIMA']);
}
oci_free_statement($stmt_chk);

if (!$id_penerima) {
    header('Location: ../auth/login_penerima.php');
    exit;
}

// ================================
// Ambil ID Campaign
// ================================
$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: crud-campaign.php');
    exit;
}

// Ambil campaign (harus punya penerima ini)
$campaign = null;
$stmt = oci_parse($conn, "SELECT * FROM campaign WHERE id_campaign = :id AND id_penerima = :idp");
oci_bind_by_name($stmt, ':id', $id);
oci_bind_by_name($stmt, ':idp', $id_penerima);

if (oci_execute($stmt)) {
    $campaign = oci_fetch_assoc($stmt);
}
oci_free_statement($stmt);

if (!$campaign) {
    header('Location: crud-campaign.php');
    exit;
}

// Convert CLOB agar tidak error
if (isset($campaign['DESKRIPSI'])) {
    $campaign['DESKRIPSI'] = readClob($campaign['DESKRIPSI']);
}

// ================================
// PROSES UPDATE
// ================================
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $judul = trim($_POST['judul'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $target = floatval($_POST['target'] ?? 0);
    $mulai = $_POST['tanggal_mulai'] ?? null;
    $deadline = $_POST['tanggal_deadline'] ?? null;
    $status = $_POST['status'] ?? 'Aktif';
    $poster_path = trim($_POST['poster_path'] ?? ''); // Input path poster manual

    if ($judul === '' || $deskripsi === '' || $target <= 0 || !$mulai || !$deadline) {
        $message = 'Semua field wajib diisi dan target harus > 0.';
    } else {

        // Validasi path poster (opsional)
        if ($poster_path !== '') {
            // Cek jika path mengandung karakter berbahaya
            if (preg_match('/\.\.\/|\.\.\\\\/', $poster_path)) {
                $message = 'Path poster tidak valid.';
            } else {
                // Pastikan path dimulai dengan assets/
                if (!preg_match('/^assets\//', $poster_path)) {
                    $poster_path = 'assets/img/campaign/' . $poster_path;
                }
            }
        }

        if (!$message) {
            // Update query
            $sql = "
                UPDATE campaign SET
                    judul_campaign = :judul,
                    deskripsi = :deskripsi,
                    target_dana = :target,
                    poster = :poster,
                    tanggal_mulai = TO_DATE(:mulai, 'YYYY-MM-DD'),
                    tanggal_deadline = TO_DATE(:deadline, 'YYYY-MM-DD'),
                    status = :status,
                    updated_at = SYSDATE
                WHERE id_campaign = :id AND id_penerima = :idp
            ";

            $s2 = oci_parse($conn, $sql);

            oci_bind_by_name($s2, ':judul', $judul);
            oci_bind_by_name($s2, ':deskripsi', $deskripsi);
            oci_bind_by_name($s2, ':target', $target);
            oci_bind_by_name($s2, ':poster', $poster_path);
            oci_bind_by_name($s2, ':mulai', $mulai);
            oci_bind_by_name($s2, ':deadline', $deadline);
            oci_bind_by_name($s2, ':status', $status);
            oci_bind_by_name($s2, ':id', $id);
            oci_bind_by_name($s2, ':idp', $id_penerima);

            if (@oci_execute($s2, OCI_NO_AUTO_COMMIT)) {
                oci_commit($conn);
                header('Location: crud-campaign.php?success=updated');
                exit;
            } else {
                $err = oci_error($s2);
                $message = 'Gagal update: ' . ($err['message'] ?? '(unknown)');
            }

            oci_free_statement($s2);
        }
    }
}

// Refresh data terbaru
$stmtR = oci_parse($conn, "SELECT * FROM campaign WHERE id_campaign = :id AND id_penerima = :idp");
oci_bind_by_name($stmtR, ':id', $id);
oci_bind_by_name($stmtR, ':idp', $id_penerima);
oci_execute($stmtR);
$campaign = oci_fetch_assoc($stmtR);
oci_free_statement($stmtR);

// Convert CLOB lagi
if (isset($campaign['DESKRIPSI'])) {
    $campaign['DESKRIPSI'] = readClob($campaign['DESKRIPSI']);
}

// Hitung progress
$target_val = floatval($campaign['TARGET_DANA'] ?? 0);
$terkumpul_val = floatval($campaign['DANA_TERKUMPUL'] ?? 0);
$progress = $target_val > 0 ? min(max(($terkumpul_val / $target_val) * 100, 0), 100) : 0;

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Campaign - Takmir</title>
    <link rel="stylesheet" href="../assets/css/edit-campaign.css">
    <style>
        .preview-image {
            max-width: 200px;
            max-height: 150px;
            margin-top: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            display: <?= !empty($campaign['POSTER']) ? 'block' : 'none' ?>;
        }
        .path-example {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }
    </style>
</head>

<body>

<div class="wrap">

    <div class="sidebar">
        <h3>Menu Admin</h3>
        <div class="side-list">
            <a href="dashboard_penerima.php">Dashboard</a>
            <a class="active" href="crud-campaign.php">Kelola Campaign</a>
            <a href="crud-donasi.php">Kelola Donasi</a>
            <a href="crud-donatur.php">Kelola Donatur</a>
            <a href="crud-laporan.php">Laporan Donasi</a>
            <a href="penarikan_dana.php">Penarikan Dana</a>
            <a href="../index.php">Logout</a>
        </div>
    </div>

    <div class="content">

        <div class="page-head">
            <h1>Edit Campaign</h1>
            <p>Perbarui data campaign</p>
        </div>

        <!-- Progress Cards -->
        <div class="progress-cards">
            <div class="progress-card">
                <h4>Progress Campaign</h4>
                <div class="progress-amount">
                    <?= formatRupiah($terkumpul_val) ?> terkumpul dari <?= formatRupiah($target_val) ?>
                </div>
                <div class="progress-bar-container">
                    <div class="progress-bar-fill" style="width: <?= intval($progress) ?>%">
                        <?= intval($progress) ?>%
                    </div>
                </div>
                <small style="color: #666; font-size: 12px; margin-top: 8px; display: block;">
                    * Dana terkumpul dihitung otomatis dari donasi yang masuk
                </small>
            </div>
        </div>

        <div class="panel">

            <?php if ($message): ?>
                <div class="alert error">
                    <?= safe($message) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="?id=<?= safe($id) ?>">

                <div class="form-group">
                    <label class="required">Judul Campaign</label>
                    <input type="text" name="judul"
                        value="<?= safe($campaign['JUDUL_CAMPAIGN']) ?>" 
                        placeholder="Masukkan judul campaign"
                        required>
                </div>

                <div class="form-group">
                    <label class="required">Deskripsi</label>
                    <textarea name="deskripsi" 
                              placeholder="Jelaskan detail campaign, tujuan, dan rencana penggunaan dana"
                              required><?= safe($campaign['DESKRIPSI']) ?></textarea>
                </div>

                <div class="form-group">
                    <label>Path Poster</label>
                    <input type="text" name="poster_path" 
                           value="<?= safe($campaign['POSTER']) ?>" 
                           placeholder="Contoh: assets/img/campaign/gambar.jpg"
                           id="poster_path">
                    <div class="path-example">
                        Contoh: assets/img/image.png
                    </div>
                    
                    <!-- Preview Image -->
                    <?php if (!empty($campaign['POSTER'])): ?>
                        <div class="preview-container">
                            <p><strong>Preview Poster Saat Ini:</strong></p>
                            <img src="../<?= safe($campaign['POSTER']) ?>" 
                                 alt="Preview Poster" 
                                 class="preview-image"
                                 id="preview_image">
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-row">
                    <div class="form-col">
                        <label class="required">Target Dana</label>
                        <input type="text" name="target" 
                               value="<?= safe($campaign['TARGET_DANA']) ?>" 
                               placeholder="Contoh: 5000000"
                               required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-col">
                        <label class="required">Tanggal Mulai</label>
                        <input type="date" name="tanggal_mulai"
                            value="<?= date('Y-m-d', strtotime($campaign['TANGGAL_MULAI'])) ?>" 
                            required>
                    </div>
                    <div class="form-col">
                        <label class="required">Tanggal Deadline</label>
                        <input type="date" name="tanggal_deadline"
                            value="<?= date('Y-m-d', strtotime($campaign['TANGGAL_DEADLINE'])) ?>" 
                            required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="required">Status</label>
                    <select name="status">
                        <option value="Aktif" <?= $campaign['STATUS']=='Aktif'?'selected':'' ?>>Aktif</option>
                        <option value="Selesai" <?= $campaign['STATUS']=='Selesai'?'selected':'' ?>>Selesai</option>
                        <option value="Ditangguhkan" <?= $campaign['STATUS']=='Ditangguhkan'?'selected':'' ?>>Ditangguhkan</option>
                    </select>
                </div>

                <div class="button-group">
                    <button class="btn" type="submit">Simpan Perubahan</button>
                    <a href="crud-campaign.php" class="btn secondary">Batal</a>
                </div>

            </form>

        </div>

    </div>
</div>

<footer>
  <p>© 2025 Takmir Masjid — Sistem Donasi</p>
</footer>

<script>
    // Preview image ketika path diubah
    document.getElementById('poster_path').addEventListener('input', function() {
        const path = this.value.trim();
        const preview = document.getElementById('preview_image');
        
        if (path) {
            if (!preview) {
                // Buat element preview jika belum ada
                const container = document.querySelector('.preview-container') || 
                                 document.createElement('div');
                if (!document.querySelector('.preview-container')) {
                    container.className = 'preview-container';
                    container.innerHTML = '<p><strong>Preview Poster:</strong></p>';
                    
                    const img = document.createElement('img');
                    img.id = 'preview_image';
                    img.className = 'preview-image';
                    img.alt = 'Preview Poster';
                    container.appendChild(img);
                    
                    this.parentNode.appendChild(container);
                }
            }
            
            const previewImg = document.getElementById('preview_image');
            previewImg.src = '../' + path;
            previewImg.style.display = 'block';
        } else if (preview) {
            preview.style.display = 'none';
        }
    });
</script>

</body>
</html>

<?php oci_close($conn); ?>