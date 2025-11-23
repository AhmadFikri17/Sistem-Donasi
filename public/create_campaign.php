<?php
/**
 * create_campaign.php
 * Form dan handler untuk penerima membuat campaign
 */
session_start();
require_once '../config/db.php';

// 1. INISIALISASI DAN FUNGSI HELPER
$stmt = null; 
$message = ''; 

// Fungsi helper untuk escaping output HTML
function esc($s) { 
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); 
}

// 2. CEK LOGIN DAN AMBIL ID PENERIMA
$username_penerima = $_SESSION['username'] ?? null;

if (!$username_penerima) {
    header('Location: ../auth/login_penerima.php');
    exit;
}

$id_penerima = null;
$sql_cek = "SELECT id_penerima FROM penerima WHERE username = :username";
$stmt_cek = oci_parse($conn, $sql_cek); 

if ($stmt_cek) {
    oci_bind_by_name($stmt_cek, ':username', $username_penerima);
    if (oci_execute($stmt_cek)) {
        if ($row = oci_fetch_assoc($stmt_cek)) {
            $id_penerima = intval($row['ID_PENERIMA']);
        }
    }
    oci_free_statement($stmt_cek); 
} else {
    $err = oci_error($conn);
    $message = 'Gagal mempersiapkan query cek penerima: ' . ($err['message'] ?? '');
}

if (!$id_penerima) {
    header('Location: ../auth/login_penerima.php');
    exit;
}

// 3. HANDLE FORM POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $judul = trim($_POST['judul'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $poster_path = trim($_POST['poster_path'] ?? ''); // Input path poster manual
    
    // Pembersihan input numerik
    $target_input = $_POST['target'] ?? 0;
    $dana_terkumpul_input = $_POST['dana_terkumpul'] ?? 0;

    // Mengganti koma dengan titik untuk float/numeric input yang lebih aman
    $target = (float)preg_replace('/[^0-9\.]/', '', str_replace(',', '.', $target_input));
    $dana_terkumpul = (float)preg_replace('/[^0-9\.]/', '', str_replace(',', '.', $dana_terkumpul_input));
    
    $mulai = $_POST['tanggal_mulai'] ?? null;
    $deadline = $_POST['tanggal_deadline'] ?? null;

    // Validasi
    if ($judul === '' || $deskripsi === '' || $target <= 0 || !$mulai || !$deadline) {
        $message = 'Semua field wajib diisi dengan nilai yang valid.';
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

        if (empty($message)) { 
            // ============== INSERT INTO DATABASE ==================
            $sql = "
            INSERT INTO campaign (
                id_campaign, id_penerima, judul_campaign, deskripsi, target_dana, 
                dana_terkumpul, tanggal_mulai, tanggal_deadline, status, 
                created_at, updated_at, poster
            ) VALUES (
                seq_campaign.nextval, :id_penerima, :judul, :deskripsi, :target,
                :dana, TO_DATE(:mulai,'YYYY-MM-DD'), TO_DATE(:deadline,'YYYY-MM-DD'),
                'Aktif', SYSDATE, SYSDATE, :poster
            )";

            $stmt = oci_parse($conn, $sql);
            
            if ($stmt) {
                oci_bind_by_name($stmt, ':id_penerima', $id_penerima);
                oci_bind_by_name($stmt, ':judul', $judul);
                oci_bind_by_name($stmt, ':deskripsi', $deskripsi);
                oci_bind_by_name($stmt, ':target', $target);
                oci_bind_by_name($stmt, ':dana', $dana_terkumpul);
                oci_bind_by_name($stmt, ':poster', $poster_path);
                oci_bind_by_name($stmt, ':mulai', $mulai);
                oci_bind_by_name($stmt, ':deadline', $deadline);

                if (@oci_execute($stmt, OCI_NO_AUTO_COMMIT)) {
                    if (oci_commit($conn)) {
                        oci_free_statement($stmt); 
                        header('Location: crud-campaign.php');
                        exit;
                    } else {
                        $err = oci_error($conn);
                        $message = 'Gagal commit: ' . ($err['message'] ?? '');
                    }
                } else {
                    $err = oci_error($stmt);
                    $message = "Gagal menyimpan data: " . ($err['message'] ?? '');
                }

                oci_free_statement($stmt); 
            } else {
                $err = oci_error($conn);
                $message = 'Gagal mempersiapkan query: ' . ($err['message'] ?? '');
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Campaign - Takmir</title>
    <link rel="stylesheet" href="../assets/css/create-campaign.css"> 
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
            <a href="penarikan_dana.php">Penarikan dana</a>
            <a href="../index.php">Logout</a>
        </div>
    </div>

    <div class="content">

        <div class="page-head">
            <h1>Buat Campaign Baru</h1>
            <p>Tambahkan campaign donasi baru</p>
        </div>

        <div class="panel">

            <?php if ($message): ?>
            <div class="alert error">
                <?= esc($message) ?>
            </div>
            <?php endif; ?>

            <form method="post" action="">

                <div class="form-group">
                    <label class="required">Judul Campaign</label>
                    <input type="text" name="judul"
                         value="<?= esc($_POST['judul'] ?? '') ?>"
                         placeholder="Masukkan judul campaign"
                         required>
                </div>

                <div class="form-group">
                    <label class="required">Deskripsi</label>
                    <textarea name="deskripsi" 
                              placeholder="Jelaskan detail campaign dan tujuan penggalangan dana"
                              required><?= esc($_POST['deskripsi'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label>Path Poster</label>
                    <input type="text" name="poster_path" 
                           value="<?= esc($_POST['poster_path'] ?? '') ?>" 
                           placeholder="Contoh: assets/img/campaign/g3.png"
                           id="poster_path">
                    <div class="path-example">
                        Contoh: assets/img/campaign/g3.png atau assets/img/campaign/renovasi-masjid.jpg
                    </div>
                    
                    <!-- Preview Image -->
                    <div class="preview-container" id="image_preview_container" style="display: none;">
                        <p><strong>Preview Poster:</strong></p>
                        <img src="" alt="Preview Poster" class="preview-image" id="preview_image">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-col">
                        <label class="required">Target Dana</label>
                        <input type="text" name="target"
                             value="<?= esc($_POST['target'] ?? '') ?>"
                             placeholder="Contoh: 5000000"
                             required>
                    </div>
                    <div class="form-col">
                        <label>Dana Terkumpul</label>
                        <input type="text" name="dana_terkumpul" id="dana_terkumpul"
                             value="<?= esc($_POST['dana_terkumpul'] ?? '0') ?>"
                             placeholder="Contoh: 1000000">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-col">
                        <label class="required">Tanggal Mulai</label>
                        <input type="date" name="tanggal_mulai"
                             value="<?= esc($_POST['tanggal_mulai'] ?? date('Y-m-d')) ?>"
                             required>
                    </div>
                    <div class="form-col">
                        <label class="required">Tanggal Deadline</label>
                        <input type="date" name="tanggal_deadline"
                             value="<?= esc($_POST['tanggal_deadline'] ?? date('Y-m-d', strtotime('+30 days'))) ?>"
                             required>
                    </div>
                </div>

                <!-- Preview Progress Section -->
                <div class="preview-container">
                    <h4>Preview Progress</h4>
                    <div id="preview_amount" class="preview-amount">Rp 0 terkumpul dari Rp 0</div>
                    <div class="progress-bar">
                        <div id="preview_bar" class="progress-fill">0%</div>
                    </div>
                </div>

                <div class="button-group">
                    <button class="btn" type="submit">Buat Campaign</button>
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
// JavaScript untuk preview progress
function parseNum(v){
    if(!v) return 0;
    return parseInt(String(v).replace(/[^0-9]/g, ''), 10) || 0;
}

function updatePreview(){
    var target = parseNum(document.querySelector('input[name="target"]').value);
    var dana = parseNum(document.getElementById('dana_terkumpul').value);
    var pct = (target>0)? Math.min(Math.max(Math.round((dana/target)*100),0),100) : 0;
    var previewBar = document.getElementById('preview_bar');
    var previewAmount = document.getElementById('preview_amount');
    
    var formatRupiah = new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0
    }).format;

    if(previewBar) {
        previewBar.style.width = pct + '%';
        previewBar.textContent = pct + '%';
        
        if (pct === 0) {
            previewBar.style.background = 'transparent';
            previewBar.style.color = 'transparent';
        } else {
            previewBar.style.background = 'linear-gradient(90deg, #90c943, #c0ff28)';
            previewBar.style.color = 'white';
        }
        
        if (pct > 0 && pct <= 5) {
            previewBar.style.minWidth = '40px';
        } else {
            previewBar.style.minWidth = '0px';
        }
    }
    
    if(previewAmount) {
        previewAmount.textContent = formatRupiah(dana) + ' terkumpul dari ' + formatRupiah(target);
    }
}

// JavaScript untuk preview gambar
function updateImagePreview() {
    const path = document.getElementById('poster_path').value.trim();
    const previewContainer = document.getElementById('image_preview_container');
    const previewImage = document.getElementById('preview_image');
    
    if (path) {
        // Tambahkan ../ di depan path untuk preview
        const previewPath = path.startsWith('../') ? path : '../' + path;
        previewImage.src = previewPath;
        previewContainer.style.display = 'block';
        
        // Handle error gambar
        previewImage.onerror = function() {
            previewContainer.style.display = 'none';
        };
        
        // Handle load gambar berhasil
        previewImage.onload = function() {
            previewContainer.style.display = 'block';
        };
    } else {
        previewContainer.style.display = 'none';
    }
}

// Event listeners
document.querySelector('input[name="target"]').addEventListener('input', updatePreview);
document.getElementById('dana_terkumpul').addEventListener('input', updatePreview);
document.getElementById('poster_path').addEventListener('input', updateImagePreview);

// Initialize preview
updatePreview();
</script>

</body>
</html>