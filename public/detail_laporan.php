<?php
session_start();
require_once '../config/db.php';

// Cek login
$username_penerima = $_SESSION['username'] ?? null;
if (!$username_penerima) {
    header("Location: ../auth/login_penerima.php");
    exit;
}

$id_laporan = $_GET['id'] ?? 0;

// Ambil detail laporan - query diperbaiki
$sql = oci_parse($conn, "
    SELECT 
        l.*, 
        c.judul_campaign,
        p.username as penerima_username
    FROM laporan l
    JOIN campaign c ON l.id_campaign = c.id_campaign
    JOIN penerima p ON l.id_penerima = p.id_penerima
    WHERE l.id_laporan = :id
");

oci_bind_by_name($sql, ":id", $id_laporan);
oci_execute($sql);
$laporan = oci_fetch_assoc($sql);
oci_free_statement($sql);

if (!$laporan) {
    die("Laporan tidak ditemukan");
}

// Ambil detail donatur untuk laporan ini
$donatur_sql = oci_parse($conn, "
    SELECT 
        d.nama_donatur,
        d.email,
        dn.jumlah_donasi,
        dn.tanggal_donasi,
        dn.metode
    FROM donasi dn
    JOIN donatur d ON dn.id_donatur = d.id_donatur
    WHERE dn.id_campaign = :id_campaign
      AND EXTRACT(MONTH FROM dn.tanggal_donasi) = :bulan
      AND EXTRACT(YEAR FROM dn.tanggal_donasi) = :tahun
    ORDER BY dn.tanggal_donasi DESC
");

oci_bind_by_name($donatur_sql, ":id_campaign", $laporan['ID_CAMPAIGN']);
oci_bind_by_name($donatur_sql, ":bulan", $laporan['BULAN']);
oci_bind_by_name($donatur_sql, ":tahun", $laporan['TAHUN']);
oci_execute($donatur_sql);

$donatur_list = [];
while ($row = oci_fetch_assoc($donatur_sql)) {
    $donatur_list[] = $row;
}
oci_free_statement($donatur_sql);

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
    <title>Detail Laporan</title>
    <style>
        body { 
            font-family: 'Segoe UI', Arial, sans-serif; 
            background: #f5f7fa; 
            padding: 20px; 
            margin: 0;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        .laporan-header { 
            background: linear-gradient(135deg, #2f4a2f, #3a5c3a);
            color: white;
            padding: 30px;
            text-align: center;
        }
        .laporan-header h1 {
            margin: 0 0 10px 0;
            font-size: 28px;
        }
        .laporan-header p {
            margin: 5px 0;
            opacity: 0.9;
        }
        .stats-container {
            display: flex;
            justify-content: center;
            gap: 20px;
            padding: 30px;
            flex-wrap: wrap;
        }
        .stat-box { 
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            text-align: center;
            min-width: 200px;
            border: 1px solid #e8f4e8;
        }
        .stat-box h3 {
            margin: 0 0 15px 0;
            color: #2f4a2f;
            font-size: 16px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .stat-value {
            font-size: 28px;
            font-weight: bold;
            margin: 0;
        }
        .total-dana { color: #28a745; }
        .total-donatur { color: #17a2b8; }
        .donatur-section {
            padding: 30px;
        }
        .donatur-section h2 {
            color: #2f4a2f;
            margin-bottom: 20px;
            border-bottom: 2px solid #e8f4e8;
            padding-bottom: 10px;
        }
        .table-donatur {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        .table-donatur th {
            background: #f8f9fa;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #2f4a2f;
            border-bottom: 2px solid #e8f4e8;
        }
        .table-donatur td {
            padding: 12px 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        .table-donatur tr:hover {
            background: #f8fff8;
        }
        .btn-back {
            display: inline-block;
            background: #6c757d;
            color: white;
            padding: 12px 25px;
            border-radius: 6px;
            text-decoration: none;
            margin: 20px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .btn-back:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }
        .empty-state p {
            font-size: 16px;
            margin: 0;
        }
        @media (max-width: 768px) {
            .stats-container {
                flex-direction: column;
                align-items: center;
            }
            .stat-box {
                width: 100%;
                max-width: 300px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="laporan-header">
            <h1>📊 <?= htmlspecialchars($laporan['JUDUL_LAPORAN']) ?></h1>
            <p><strong>Campaign:</strong> <?= htmlspecialchars($laporan['JUDUL_CAMPAIGN']) ?></p>
            <p><strong>Periode:</strong> <?= namaBulan($laporan['BULAN']) ?> <?= $laporan['TAHUN'] ?></p>
            <p><strong>Dibuat oleh:</strong> <?= htmlspecialchars($laporan['PENERIMA_USERNAME']) ?></p>
            <p><strong>Tanggal Generate:</strong> <?= date('d F Y H:i', strtotime($laporan['TANGGAL_GENERATE'])) ?></p>
        </div>
        
        <div class="stats-container">
            <div class="stat-box">
                <h3>Total Donasi</h3>
                <p class="stat-value total-dana"><?= rupiah($laporan['TOTAL_DANA_TERKUMPUL']) ?></p>
            </div>
            
            <div class="stat-box">
                <h3>Jumlah Donatur</h3>
                <p class="stat-value total-donatur"><?= $laporan['JUMLAH_DONATUR'] ?> orang</p>
            </div>
        </div>

        <div class="donatur-section">
            <h2>📋 Daftar Donatur</h2>
            
            <?php if (empty($donatur_list)): ?>
                <div class="empty-state">
                    <p>📭 Tidak ada data donatur untuk periode ini</p>
                </div>
            <?php else: ?>
                <table class="table-donatur">
                    <thead>
                        <tr>
                            <th>Nama Donatur</th>
                            <th>Email</th>
                            <th>Jumlah Donasi</th>
                            <th>Tanggal</th>
                            <th>Metode</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($donatur_list as $donatur): ?>
                            <tr>
                                <td><?= htmlspecialchars($donatur['NAMA_DONATUR']) ?></td>
                                <td><?= htmlspecialchars($donatur['EMAIL']) ?></td>
                                <td style="font-weight: bold; color: #28a745;">
                                    <?= rupiah($donatur['JUMLAH_DONASI']) ?>
                                </td>
                                <td>
                                    <?= date('d M Y', strtotime($donatur['TANGGAL_DONASI'])) ?>
                                </td>
                                <td>
                                    <span style="background: #e8f4e8; padding: 4px 8px; border-radius: 12px; font-size: 0.8rem;">
                                        <?= htmlspecialchars($donatur['METODE']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <center>
            <a href="crud-laporan.php" class="btn-back">← Kembali ke Daftar Laporan</a>
        </center>
    </div>
</body>
</html>
<?php oci_close($conn); ?>