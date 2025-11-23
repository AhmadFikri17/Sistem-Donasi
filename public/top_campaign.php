<?php
/**
 * top_campaigns.php
 * Menampilkan Top 5 Campaign berdasarkan dana terkumpul menggunakan VIEW
 * Database: Oracle (oci8)
 */
session_start();
require_once '../config/db.php'; 

// Cek apakah admin/penerima sudah login
if (!isset($_SESSION['email'])) { 
    header('Location: ../auth/login_donatur.php');
    exit;
}

$top_campaigns = [];
$message = '';
$message_class = '';

// Query menggunakan VIEW VW_CAMPAIGN_SUMMARY yang sudah ada
$sql = "
    SELECT * FROM (
        SELECT 
            ID_CAMPAIGN,
            JUDUL_CAMPAIGN,
            TARGET_DANA,
            DANA_TERKUMPUL,
            PERSENTASE_TARGET,
            STATUS,
            TANGGAL_MULAI,
            TANGGAL_DEADLINE,
            HARI_TERSISA,
            JUMLAH_DONATUR
        FROM VW_CAMPAIGN_SUMMARY
        WHERE STATUS = 'Aktif'
        ORDER BY DANA_TERKUMPUL DESC
    )
    WHERE ROWNUM <= 5
";

$stmt = oci_parse($conn, $sql);

if (!oci_execute($stmt)) {
    $e = oci_error($stmt);
    $message = 'Gagal memuat data campaign: ' . ($e['message'] ?? 'Error Database');
    $message_class = 'error';
} else {
    while ($row = oci_fetch_array($stmt, OCI_ASSOC)) {
        $top_campaigns[] = [
            'ID_CAMPAIGN' => $row['ID_CAMPAIGN'],
            'JUDUL_CAMPAIGN' => htmlspecialchars($row['JUDUL_CAMPAIGN']),
            'TARGET_DANA' => $row['TARGET_DANA'],
            'DANA_TERKUMPUL' => $row['DANA_TERKUMPUL'],
            'PERSENTASE_TARGET' => $row['PERSENTASE_TARGET'],
            'STATUS' => $row['STATUS'],
            'TANGGAL_MULAI' => $row['TANGGAL_MULAI'],
            'TANGGAL_DEADLINE' => $row['TANGGAL_DEADLINE'],
            'HARI_TERSISA' => $row['HARI_TERSISA'],
            'JUMLAH_DONATUR' => $row['JUMLAH_DONATUR']
        ];
    }
    oci_free_statement($stmt);
}

function formatRupiah($num) {
    return 'Rp ' . number_format(floatval($num), 0, ',', '.');
}

function formatPersentase($num) {
    return number_format(floatval($num), 1) . '%';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Top 5 Campaign</title>
    <link rel="stylesheet" href="../assets/css/crud-donatur.css"> 
    
    <style>
        /* ================================
           🏆 Styling Peringkat Campaign
           ================================ */

        /* Layout utama */
        .content {
            max-width: 1000px;
            margin: 30px auto;
            background: #ffffff;
            padding: 25px;
            border-radius: 16px;
            box-shadow: 0 6px 20px rgba(0,0,0,0.08);
            border: 1px solid #e8f4e8;
        }

        /* Judul Halaman */
        .page-head {
            text-align: center;
            margin-bottom: 30px;
        }

        .page-head h1 {
            font-size: 2.2rem;
            color: #1a472a;
            margin-bottom: 8px;
            font-weight: 800;
            background: linear-gradient(135deg, #1a472a, #2e8b57);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .page-head p {
            color: #4a725a;
            font-size: 1.1rem;
            margin-bottom: 0;
        }

        /* Container Peringkat */
        .ranking-container {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-bottom: 25px;
        }

        /* Card Peringkat */
        .rank-card {
            display: flex;
            align-items: center;
            background: #ffffff;
            border-radius: 12px;
            padding: 20px;
            border: 2px solid #f0f0f0;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .rank-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
            border-color: #90c943;
        }

        /* Nomor Peringkat */
        .rank-number {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            font-weight: bold;
            color: white;
            margin-right: 20px;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }

        .rank-1 { 
            background: linear-gradient(135deg, #FFD700, #FFA500);
            border: 3px solid #ffeb3b;
        }
        .rank-2 { 
            background: linear-gradient(135deg, #C0C0C0, #909090);
            border: 3px solid #e0e0e0;
        }
        .rank-3 { 
            background: linear-gradient(135deg, #CD7F32, #A56A2B);
            border: 3px solid #d7ccc8;
        }
        .rank-4 { 
            background: linear-gradient(135deg, #90c943, #6ba832);
            border: 3px solid #c8e6c9;
        }
        .rank-5 { 
            background: linear-gradient(135deg, #90c943, #6ba832);
            border: 3px solid #c8e6c9;
        }

        /* Konten Card */
        .rank-content {
            flex: 1;
        }

        .campaign-title {
            font-size: 1.3rem;
            font-weight: 700;
            color: #1a472a;
            margin-bottom: 8px;
            line-height: 1.3;
        }

        .campaign-stats {
            display: flex;
            gap: 20px;
            margin-bottom: 10px;
            flex-wrap: wrap;
        }

        .stat-item {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.9rem;
            color: #5a7a65;
        }

        .stat-value {
            font-weight: 600;
            color: #1a472a;
        }

        /* Progress Bar */
        .progress-section {
            margin-top: 10px;
        }

        .progress-info {
            display: flex;
            justify-content: between;
            margin-bottom: 6px;
            font-size: 0.85rem;
            color: #5a7a65;
        }

        .progress-container {
            width: 100%;
            height: 10px;
            background: #e8f4e8;
            border-radius: 10px;
            overflow: hidden;
        }

        .progress-bar {
            height: 100%;
            border-radius: 10px;
            transition: width 0.5s ease;
            position: relative;
        }

        .progress-high { background: linear-gradient(90deg, #4caf50, #2e8b57); }
        .progress-medium { background: linear-gradient(90deg, #90c943, #4caf50); }
        .progress-low { background: linear-gradient(90deg, #cddc39, #90c943); }

        /* Badge Status */
        .status-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: #4caf50;
            color: white;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        /* Highlight untuk top 3 */
        .rank-card.highlight {
            border: 3px solid;
            background: linear-gradient(135deg, #f8fff3, #ffffff);
        }

        .rank-1.highlight { border-color: #FFD700; }
        .rank-2.highlight { border-color: #C0C0C0; }
        .rank-3.highlight { border-color: #CD7F32; }

        /* Pesan */
        .message {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 600;
            text-align: center;
        }

        .message.error {
            background: #ffebee;
            border: 1px solid #ffcdd2;
            color: #c62828;
        }

        .message.warning {
            background: #fff8e1;
            border: 1px solid #ffecb3;
            color: #ff8f00;
        }

        /* Tombol Kembali */
        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: linear-gradient(135deg, #90c943, #6ba832);
            color: white;
            font-weight: 600;
            font-size: 0.95rem;
            padding: 12px 24px;
            border-radius: 10px;
            text-decoration: none;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(144, 201, 67, 0.3);
            margin-top: 20px;
            border: none;
            cursor: pointer;
        }

        .btn-back:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 18px rgba(144, 201, 67, 0.4);
            background: linear-gradient(135deg, #7bb32e, #5a9528);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .content {
                margin: 15px;
                padding: 20px;
            }

            .rank-card {
                flex-direction: column;
                text-align: center;
                padding: 15px;
            }

            .rank-number {
                margin-right: 0;
                margin-bottom: 15px;
            }

            .campaign-stats {
                justify-content: center;
            }

            .status-badge {
                position: relative;
                top: auto;
                right: auto;
                margin-top: 10px;
                display: inline-block;
            }
        }

        /* Icon styling */
        .icon {
            font-size: 1.1rem;
        }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="content">
            <div class="page-head">
                <h1>🏆 Peringkat Top 5 Campaign</h1>
                <p>Campaign dengan dana terkumpul terbanyak</p>
            </div>

            <?php if ($message): ?>
                <div class="message <?php echo htmlspecialchars($message_class); ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <div class="ranking-container">
                <?php if (!empty($top_campaigns)): ?>
                    <?php 
                    $rank = 1;
                    foreach ($top_campaigns as $campaign): 
                        $progress = min(floatval($campaign['PERSENTASE_TARGET']), 100);
                        $progress_class = $progress >= 80 ? 'progress-high' : ($progress >= 50 ? 'progress-medium' : 'progress-low');
                        $is_highlight = $rank <= 3;
                    ?>
                    <div class="rank-card <?php echo $is_highlight ? 'highlight' : ''; ?>">
                        <div class="rank-number rank-<?php echo $rank; ?>">
                            <?php echo $rank; ?>
                        </div>
                        <div class="rank-content">
                            <div class="campaign-title">
                                <?php echo $campaign['JUDUL_CAMPAIGN']; ?>
                            </div>
                            
                            <div class="campaign-stats">
                                <div class="stat-item">
                                    <span class="icon">💰</span>
                                    <span class="stat-value"><?php echo formatRupiah($campaign['DANA_TERKUMPUL']); ?></span>
                                    <span>terkumpul</span>
                                </div>
                                <div class="stat-item">
                                    <span class="icon">🎯</span>
                                    <span class="stat-value"><?php echo formatRupiah($campaign['TARGET_DANA']); ?></span>
                                    <span>target</span>
                                </div>
                                <div class="stat-item">
                                    <span class="icon">👥</span>
                                    <span class="stat-value"><?php echo $campaign['JUMLAH_DONATUR']; ?></span>
                                    <span>donatur</span>
                                </div>
                                <?php if ($campaign['HARI_TERSISA'] > 0): ?>
                                <div class="stat-item">
                                    <span class="icon">⏳</span>
                                    <span class="stat-value"><?php echo $campaign['HARI_TERSISA']; ?></span>
                                    <span>hari lagi</span>
                                </div>
                                <?php endif; ?>
                            </div>

                            <div class="progress-section">
                                <div class="progress-info">
                                    <span>Progress: <?php echo formatPersentase($progress); ?></span>
                                </div>
                                <div class="progress-container">
                                    <div class="progress-bar <?php echo $progress_class; ?>" 
                                         style="width: <?php echo $progress; ?>%"></div>
                                </div>
                            </div>
                        </div>

                        <div class="status-badge">
                            <?php echo $campaign['STATUS']; ?>
                        </div>
                    </div>
                    <?php 
                    $rank++;
                    endforeach; 
                    ?>
                <?php else: ?>
                    <div class="message warning">
                        📊 Belum ada data campaign yang aktif atau terjadi kesalahan pemuatan data.
                    </div>
                <?php endif; ?>
            </div>
            
            <center>
                <a href="dashboard_donatur.php" class="btn-back">
                    ← Kembali ke Dashboard
                </a>
            </center>
        </div>
    </div>
</body>
</html>

<?php oci_close($conn); ?>