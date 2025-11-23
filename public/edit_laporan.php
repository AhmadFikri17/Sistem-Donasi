<?php
/**
 * edit_laporan.php
 * Mengedit laporan penggunaan dana campaign
 */
session_start();
require_once '../config/db.php';

// Pastikan penerima login
$username_penerima = $_SESSION['username'] ?? null;
if (!$username_penerima) {
    header('Location: ../auth/login_penerima.php');
    exit;
}

// Ambil id_penerima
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

// Ambil ID laporan
$id_laporan = intval($_GET['id'] ?? 0);
if ($id_laporan <= 0) {
    header("Location: crud-laporan.php");
    exit;
}

// ================================
// LOAD DATA LAPORAN
// ================================
$stmt = oci_parse(
    $conn,
    "SELECT 
        lr.id_laporan,
        lr.judul_laporan,
        lr.id_campaign,
        lr.total_dana_terkumpul,
        lr.isi_laporan
     FROM laporan lr
     WHERE lr.id_laporan = :id AND lr.id_penerima = :p"
);
oci_bind_by_name($stmt, ":id", $id_laporan);
oci_bind_by_name($stmt, ":p", $id_penerima);
oci_execute($stmt);

$data = oci_fetch_assoc($stmt);
oci_free_statement($stmt);

if (!$data) {
    header("Location: crud-laporan.php?err=nodata");
    exit;
}

// Konversi ISI LAPORAN dari CLOB
$isi_laporan = "";
if (!empty($data['ISI_LAPORAN'])) {
    if (is_object($data['ISI_LAPORAN'])) {
        $isi_laporan = $data['ISI_LAPORAN']->load();
    } else {
        $isi_laporan = $data['ISI_LAPORAN'];
    }
}

$judul_lama = $data['JUDUL_LAPORAN'];
$total_lama = $data['TOTAL_DANA_TERKUMPUL'];
$id_campaign_lama = $data['ID_CAMPAIGN'];

// ================================
// LOAD CAMPAIGN LIST
// ================================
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

// ================================
// PROSES UPDATE
// ================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $judul_baru   = trim($_POST['judul'] ?? '');
    $campaign_baru = intval($_POST['id_campaign'] ?? 0);
    $total_baru    = floatval($_POST['total_dana'] ?? 0);
    $isi_baru      = trim($_POST['isi_laporan'] ?? '');

    if ($judul_baru == '' || $campaign_baru == 0 || $total_baru <= 0 || $isi_baru == '') {
        $message = "Semua field wajib diisi.";
    } else {

        // UPDATE
        $stmt_update = oci_parse(
            $conn,
            "UPDATE laporan SET
                judul_laporan = :j,
                id_campaign = :c,
                total_dana_terkumpul = :t,
                isi_laporan = EMPTY_CLOB(),
                tanggal_generate = SYSDATE
             WHERE id_laporan = :id"
        );

        oci_bind_by_name($stmt_update, ":j", $judul_baru);
        oci_bind_by_name($stmt_update, ":c", $campaign_baru);
        oci_bind_by_name($stmt_update, ":t", $total_baru);
        oci_bind_by_name($stmt_update, ":id", $id_laporan);

        if (!oci_execute($stmt_update, OCI_NO_AUTO_COMMIT)) {
            $err = oci_error($stmt_update);
            $message = "Gagal update laporan: " . ($err['message'] ?? '');
            oci_free_statement($stmt_update);
        } else {
            oci_free_statement($stmt_update);

            // SIMPAN CLOB ISI LAPORAN
            $stmt_clob = oci_parse(
                $conn,
                "SELECT isi_laporan FROM laporan WHERE id_laporan = :id FOR UPDATE"
            );
            oci_bind_by_name($stmt_clob, ":id", $id_laporan);
            oci_execute($stmt_clob);

            if ($clob_row = oci_fetch_assoc($stmt_clob)) {
                $clob = $clob_row['ISI_LAPORAN'];
                if (is_object($clob)) {
                    $clob->save($isi_baru);
                }
            }
            oci_free_statement($stmt_clob);

            oci_commit($conn);
            header("Location: crud-laporan.php?msg=updated");
            exit;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Laporan - Takmir</title>
    <link rel="stylesheet" href="../assets/css/edit-laporan.css">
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
            <a href="../auth/logout.php" class="logout">Logout</a>
        </div>
    </div>

    <!-- CONTENT -->
    <div class="content">

        <div class="page-head">
            <h1>Edit Laporan</h1>
            <p>Perbarui data laporan penggunaan dana</p>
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
                           value="<?= htmlspecialchars($judul_lama) ?>" 
                           placeholder="Masukkan judul laporan yang jelas"
                           required>
                </div>

                <div class="form-group">
                    <label class="required">Pilih Campaign</label>
                    <select name="id_campaign" required>
                        <option value="">-- Pilih Campaign --</option>
                        <?php foreach ($campaigns as $c): ?>
                            <option value="<?= $c['ID_CAMPAIGN'] ?>"
                                <?= ($c['ID_CAMPAIGN'] == $id_campaign_lama ? 'selected' : '') ?>>
                                <?= htmlspecialchars($c['JUDUL_CAMPAIGN']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="required">Total Dana Digunakan</label>
                    <input type="number" min="1" name="total_dana" 
                           value="<?= htmlspecialchars($total_lama) ?>" 
                           placeholder="Masukkan total dana yang digunakan"
                           required>
                </div>

                <div class="form-group">
                    <label class="required">Isi Laporan</label>
                    <textarea name="isi_laporan" 
                              placeholder="Jelaskan detail penggunaan dana, kegiatan yang dilakukan, hasil yang dicapai, dan informasi transparansi lainnya..."
                              required><?= htmlspecialchars($isi_laporan) ?></textarea>
                </div>

                <div class="button-group">
                    <button type="submit" class="btn">Simpan Perubahan</button>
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