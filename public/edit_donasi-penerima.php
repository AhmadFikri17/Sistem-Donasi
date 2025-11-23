<?php
session_start();
require_once '../config/db.php';

// ------------------------------
// CEK LOGIN
// ------------------------------
if (!isset($_SESSION['username'])) {
    header("Location: ../auth/login_penerima.php");
    exit;
}

$username = $_SESSION['username'];

// ------------------------------
// AMBIL ID PENERIMA
// ------------------------------
$stmt = oci_parse($conn, "
    SELECT id_penerima 
    FROM penerima 
    WHERE username = :usr
");
oci_bind_by_name($stmt, ":usr", $username);
oci_execute($stmt);

$row = oci_fetch_assoc($stmt);
oci_free_statement($stmt);

if (!$row) {
    header("Location: ../auth/login_penerima.php");
    exit;
}

$id_penerima = $row['ID_PENERIMA'];

// ------------------------------
// AMBIL ID DONASI
// ------------------------------
$id_donasi = $_GET['id'] ?? $_GET['id_donasi'] ?? null;
if (!$id_donasi) {
    header("Location: crud-donasi.php");
    exit;
}

// ------------------------------
// AMBIL DATA DONASI (HANYA campaign milik penerima ini)
// ------------------------------
$sql = "
    SELECT d.*, c.judul_campaign 
    FROM donasi d
    JOIN campaign c ON d.id_campaign = c.id_campaign
    WHERE d.id_donasi = :id
    AND c.id_penerima = :id_penerima
";
$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ":id", $id_donasi);
oci_bind_by_name($stmt, ":id_penerima", $id_penerima);
oci_execute($stmt);

$data = oci_fetch_assoc($stmt);
oci_free_statement($stmt);

if (!$data) {
    $_SESSION['message'] = "Data donasi tidak ditemukan atau tidak memiliki akses!";
    $_SESSION['message_class'] = "error";
    header("Location: crud-donasi.php");
    exit;
}

$message = "";
$message_class = "";

// ------------------------------
// PROSES UPDATE (HANYA UPDATE DONASI - biarkan trigger handle campaign)
// ------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $jumlah_baru = floatval(str_replace(['.', ','], '', $_POST['jumlah'] ?? 0));
    $metode      = trim($_POST['metode'] ?? '');
    $pesan       = trim($_POST['pesan'] ?? '');

    if ($jumlah_baru <= 0) {
        $message = "Jumlah tidak valid!";
        $message_class = "error";
    } else {
        // HANYA UPDATE DONASI - TRIGGER akan otomatis update campaign
        $stmt_up = oci_parse($conn, "
            UPDATE donasi 
            SET jumlah_donasi = :jml, metode = :met, pesan = :pes
            WHERE id_donasi = :id
        ");
        oci_bind_by_name($stmt_up, ":jml", $jumlah_baru);
        oci_bind_by_name($stmt_up, ":met", $metode);
        oci_bind_by_name($stmt_up, ":pes", $pesan);
        oci_bind_by_name($stmt_up, ":id", $id_donasi);

        if (@oci_execute($stmt_up, OCI_NO_AUTO_COMMIT)) {
            if (oci_commit($conn)) {
                $_SESSION['message']       = "Donasi berhasil diperbarui!";
                $_SESSION['message_class'] = "success";
                header("Location: crud-donasi.php");
                exit;
            } else {
                $message = "Gagal commit transaksi!";
                $message_class = "error";
                @oci_rollback($conn);
            }
        } else {
            $err = oci_error($stmt_up);
            $message = "Gagal memperbarui donasi: " . ($err['message'] ?? 'Unknown error');
            $message_class = "error";
            @oci_rollback($conn);
        }
        oci_free_statement($stmt_up);
    }
}

// ------------------------------
// NILAI FORM
// ------------------------------
$current_jumlah = $_POST['jumlah'] ?? $data['JUMLAH_DONASI'];
$current_metode = $_POST['metode'] ?? $data['METODE'] ?? '';
$current_pesan  = $_POST['pesan']  ?? $data['PESAN'] ?? '';

// Format jumlah untuk display
$jumlah_lama_formatted = number_format($data['JUMLAH_DONASI'], 0, ',', '.');

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Donasi - Takmir</title>
    <link rel="stylesheet" href="../assets/css/edit-donasi-penerima.css">
</head>
<body>

<div class="wrap">

    <!-- SIDEBAR -->
    <div class="sidebar">
        <h3>Menu Admin</h3>
        <div class="side-list">
            <a href="dashboard_penerima.php">Dashboard</a>
            <a href="crud-campaign.php">Kelola Campaign</a>
            <a href="crud-donasi.php" class="active">Kelola Donasi</a>
            <a href="crud-donatur.php">Kelola Donatur</a>
            <a href="crud-laporan.php">Laporan Donasi</a>
            <a href="penarikan_dana.php">Penarikan Dana</a>
            <a href="../controller/logout_penerimaController.php" class="logout">Logout</a>
        </div>
    </div>

    <!-- CONTENT -->
    <div class="content">

        <div class="page-head">
            <h1>Edit Donasi</h1>
            <p>Perbarui informasi donasi</p>
        </div>

        <div class="form-container">
            
            <!-- Donation Information -->
            <div class="donation-info">
                <div class="info-item">
                    <span class="info-label">Campaign:</span>
                    <span class="info-value"><?= htmlspecialchars($data['JUDUL_CAMPAIGN']) ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">ID Donasi:</span>
                    <span class="info-value"><?= htmlspecialchars($id_donasi) ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Jumlah Saat Ini:</span>
                    <span class="info-value amount">Rp <?= $jumlah_lama_formatted ?></span>
                </div>
            </div>

            <?php if ($message): ?>
                <div class="message <?= $message_class ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-group">
                    <label for="jumlah" class="required">Jumlah Donasi Baru</label>
                    <div class="amount-input">
                        <input type="text" id="jumlah" name="jumlah" 
                               value="<?= htmlspecialchars($current_jumlah) ?>" 
                               placeholder="Masukkan jumlah donasi" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="metode" class="required">Metode Pembayaran</label>
                    <select id="metode" name="metode" required>
                        <option value="">-- Pilih Metode --</option>
                        <option value="Transfer Bank" <?= $current_metode == 'Transfer Bank' ? 'selected' : '' ?>>Transfer Bank</option>
                        <option value="E-Wallet" <?= $current_metode == 'E-Wallet' ? 'selected' : '' ?>>E-Wallet</option>
                        <option value="Tunai" <?= $current_metode == 'Tunai' ? 'selected' : '' ?>>Tunai</option>
                        <option value="QRIS" <?= $current_metode == 'QRIS' ? 'selected' : '' ?>>QRIS</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="pesan">Pesan (Opsional)</label>
                    <textarea id="pesan" name="pesan" rows="4" maxlength="500" 
                              placeholder="Masukkan pesan atau catatan (maksimal 500 karakter)"><?= htmlspecialchars($current_pesan) ?></textarea>
                    <div class="char-counter">
                        <span id="char-count"><?= strlen($current_pesan) ?></span>/500 karakter
                    </div>
                </div>

                <div class="btn-group">
                    <button type="submit" class="btn primary">Simpan Perubahan</button>
                    <a href="crud-donasi.php" class="btn secondary">Kembali</a>
                </div>
            </form>
        </div>

    </div>
</div>

<footer>
    <p>© 2025 Takmir Masjid — Sistem Donasi</p>
</footer>

<script>
// Character counter for message textarea
document.getElementById('pesan').addEventListener('input', function() {
    const charCount = this.value.length;
    document.getElementById('char-count').textContent = charCount;
});

// Format amount input
document.getElementById('jumlah').addEventListener('input', function(e) {
    // Remove non-numeric characters
    let value = this.value.replace(/[^\d]/g, '');
    
    // Format with thousand separators
    if (value) {
        value = parseInt(value, 10).toLocaleString('id-ID');
    }
    
    this.value = value;
});
</script>

</body>
</html>

<?php oci_close($conn); ?>