<?php
/**
 * tambah_laporan.php
 * Form input laporan penggunaan dana campaign
 */
session_start();
require_once '../config/db.php';

// Pastikan penerima login
$username_penerima = $_SESSION['username'] ?? null;
if (!$username_penerima) {
    header('Location: ../auth/login_penerima.php');
    exit;
}

// Ambil id penerima
$stmt = oci_parse($conn, "SELECT id_penerima FROM penerima WHERE username = :u");
oci_bind_by_name($stmt, ":u", $username_penerima);
oci_execute($stmt);

$id_penerima = null;
if ($row = oci_fetch_assoc($stmt)) {
    $id_penerima = intval($row['ID_PENERIMA']);
}
oci_free_statement($stmt);

if (!$id_penerima) {
    header('Location: ../auth/login_penerima.php');
    exit;
}

// Ambil daftar campaign milik penerima
$campaigns = [];
$cq = oci_parse(
    $conn,
    "SELECT id_campaign, judul_campaign 
    FROM campaign 
    WHERE id_penerima = :p
    ORDER BY id_campaign DESC"
);
oci_bind_by_name($cq, ":p", $id_penerima);
oci_execute($cq);

while ($r = oci_fetch_assoc($cq)) {
    $campaigns[] = $r;
}
oci_free_statement($cq);

$message = "";

// Jika submit form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $judul              = trim($_POST['judul'] ?? '');
    $id_campaign        = intval($_POST['id_campaign'] ?? 0);
    $total              = floatval($_POST['total_dana'] ?? 0);
    $isi_laporan        = trim($_POST['isi_laporan'] ?? '');

    if ($judul == '' || $id_campaign == 0 || $total <= 0 || $isi_laporan == '') {
        $message = "Semua field wajib diisi.";
    } else {
        $stmt_ins = oci_parse(
            $conn,
            "INSERT INTO laporan (
                id_laporan,
                id_penerima,
                id_campaign,
                judul_laporan,
                total_dana_terkumpul,
                tanggal_generate,
                isi_laporan
            ) VALUES (
                seq_laporan.nextval,
                :p,
                :c,
                :j,
                :t,
                SYSDATE,
                :isi
            )"
        );

        oci_bind_by_name($stmt_ins, ":p",   $id_penerima);
        oci_bind_by_name($stmt_ins, ":c",   $id_campaign);
        oci_bind_by_name($stmt_ins, ":j",   $judul);
        oci_bind_by_name($stmt_ins, ":t",   $total);
        oci_bind_by_name($stmt_ins, ":isi", $isi_laporan);

        if (@oci_execute($stmt_ins, OCI_NO_AUTO_COMMIT)) {
            oci_commit($conn);
            header("Location: crud-laporan.php?msg=saved");
            exit;
        } else {
            oci_rollback($conn);
            $err = oci_error($stmt_ins);
            $message = "Gagal menyimpan laporan: " . ($err['message'] ?? '');
        }
    }
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tambah Laporan - Takmir</title>
    <link rel="stylesheet" href="../assets/css/tambah-laporan.css">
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
            <a href="crud-laporan.php" class="active">Kelola Laporan</a>
            <a href="../index.php">Logout</a>
        </div>
    </div>

    <!-- CONTENT -->
    <div class="content">

        <div class="page-head">
            <h1>Tambah Laporan Baru</h1>
            <p>Buat laporan transparansi penggunaan dana campaign</p>
        </div>

        <div class="panel">

            <?php if ($message): ?>
                <div class="alert error">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <div class="form-group">
                    <label class="required">Judul Laporan</label>
                    <input type="text" name="judul" 
                           value="<?= htmlspecialchars($_POST['judul'] ?? '') ?>"
                           placeholder="Masukkan judul laporan yang jelas"
                           required>
                </div>

                <div class="form-group">
                    <label class="required">Pilih Campaign</label>
                    <select name="id_campaign" required>
                        <option value="">-- Pilih Campaign --</option>
                        <?php foreach ($campaigns as $c): ?>
                            <option value="<?= $c['ID_CAMPAIGN'] ?>" 
                                <?= (isset($_POST['id_campaign']) && $_POST['id_campaign'] == $c['ID_CAMPAIGN']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['JUDUL_CAMPAIGN']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="required">Total Dana Digunakan</label>
                    <input type="number" min="1" name="total_dana" 
                           value="<?= htmlspecialchars($_POST['total_dana'] ?? '') ?>"
                           placeholder="Masukkan total dana yang digunakan"
                           required>
                </div>

                <div class="form-group">
                    <label class="required">Isi Laporan</label>
                    <textarea name="isi_laporan" 
                              placeholder="Jelaskan detail penggunaan dana, kegiatan yang dilakukan, hasil yang dicapai, dan informasi transparansi lainnya..."
                              required><?= htmlspecialchars($_POST['isi_laporan'] ?? '') ?></textarea>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn">Simpan Laporan</button>
                    <a href="crud-laporan.php" class="btn secondary">Batal</a>
                </div>

            </form>

        </div>

    </div>
</div>

<footer>
    <p>© 2025 Takmir Masjid — Sistem Donasi</p>
</footer>

</body>
</html>

<?php
oci_close($conn);
?>