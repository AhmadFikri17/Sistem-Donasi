<?php
// Koneksi database Oracle
require_once '../config/db.php';

// Query untuk mengambil campaign aktif
$query = "
    SELECT * FROM campaign 
    WHERE UPPER(STATUS) = UPPER('aktif')
    AND TANGGAL_DEADLINE >= TRUNC(SYSDATE)
    ORDER BY CREATED_AT DESC
";

$stid = oci_parse($conn, $query);
oci_execute($stid);

$campaigns = [];
while ($row = oci_fetch_assoc($stid)) {
    $campaigns[] = $row;
}

// Fungsi untuk format Rupiah
function formatRupiah($number) {
    return 'Rp ' . number_format($number, 0, ',', '.');
}

// Fungsi untuk mendapatkan path gambar yang benar
function getImagePath($poster_path) {
    if (empty($poster_path)) {
        return '../assets/img/default-campaign.jpg';
    }
    
    // Jika path sudah mengandung '../', biarkan seperti itu
    if (strpos($poster_path, '../') === 0) {
        return $poster_path;
    }
    
    // Jika path relatif, tambahkan ../
    if (strpos($poster_path, 'assets/') === 0) {
        return '../' . $poster_path;
    }
    
    // Default
    return '../assets/img/campaign/' . $poster_path;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Campaign Aktif - Donasi Masjid & Amal</title>
  <style>
    /* Reset dasar */
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    body {
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
      color: #1f3d2f;
      background: #dfede4;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      line-height: 1.6;
    }

    /* Header */
    header {
      background: #fff;
      border-bottom: 1px solid #dfede4;
      position: sticky;
      top: 0;
      z-index: 100;
    }

    .nav-container {
      max-width: 1200px;
      margin: 0 auto;
      padding: 18px 28px;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .logo {
      display: flex;
      align-items: center;
      gap: 10px;
      color: #90c943;
      font-weight: 700;
      font-size: 1.3rem;
    }

    .logo .icon {
      font-size: 1.7rem;
    }

    .nav-links {
      list-style: none;
      display: flex;
      gap: 36px;
    }

    .nav-links a {
      color: #2f4a2f;
      font-weight: 600;
      text-decoration: none;
      font-size: 0.98rem;
      transition: all 0.3s ease;
    }

    .nav-links a:hover {
      color: #90c943;
      text-decoration: underline;
    }

    /* Main Content */
    main {
      flex: 1;
      background: #dfede4;
      display: flex;
      flex-direction: column;
      align-items: center;
      padding: 40px 20px;
    }

    h2.page-title {
      font-size: 2rem;
      font-weight: 800;
      color: #214a30;
      text-align: center;
      margin-bottom: 40px;
      border-bottom: 3px solid #c0ff28;
      display: inline-block;
      padding-bottom: 5px;
    }

    /* Campaign Grid */
    .campaign-list {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
      gap: 25px;
      width: 100%;
      max-width: 1200px;
      justify-items: center;
    }

    .campaign-card {
      background: #fff;
      border-radius: 12px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
      overflow: hidden;
      text-align: center;
      transition: all 0.3s ease;
      width: 100%;
      max-width: 320px;
      display: flex;
      flex-direction: column;
    }

    .campaign-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
    }

    .campaign-image {
      width: 100%;
      height: 200px;
      overflow: hidden;
      position: relative;
    }

    .campaign-card img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      object-position: center;
      transition: transform 0.3s ease;
    }

    .campaign-card:hover img {
      transform: scale(1.05);
    }

    .campaign-content {
      padding: 20px;
      flex: 1;
      display: flex;
      flex-direction: column;
    }

    .campaign-card h3 {
      font-size: 1.2rem;
      font-weight: 700;
      color: #214a30;
      margin-bottom: 15px;
      line-height: 1.4;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    /* Progress Bar */
    .progress-container {
      margin-bottom: 15px;
    }

    .progress-info {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 8px;
      font-size: 0.85rem;
      color: #2f4a2f;
    }

    .progress-percentage {
      font-weight: 700;
      color: #214a30;
    }

    .progress-bar-bg {
      background: #e8f2e3;
      border-radius: 10px;
      height: 8px;
      width: 100%;
      overflow: hidden;
    }

    .progress-bar-fg {
      background: linear-gradient(90deg, #90c943, #c0ff28);
      height: 100%;
      border-radius: 10px;
      transition: width 0.5s ease;
    }

    /* Donation Amount */
    .donation-amount {
      margin-bottom: 20px;
    }

    .donation-amount span {
      font-weight: 700;
      color: #214a30;
      font-size: 1.1rem;
      display: block;
      margin-bottom: 5px;
    }

    .donation-amount small {
      color: #666;
      font-size: 0.85rem;
    }

    /* Buttons */
    .btn-group {
      display: flex;
      gap: 10px;
      margin-top: auto;
    }

    .btn {
      text-decoration: none;
      font-weight: 700;
      font-size: 0.9rem;
      padding: 10px 16px;
      border-radius: 8px;
      transition: all 0.3s ease;
      flex: 1;
      text-align: center;
    }

    .btn-detail {
      background: #fff;
      border: 2px solid #90c943;
      color: #214a30;
    }

    .btn-detail:hover {
      background: #90c943;
      color: #fff;
      transform: translateY(-2px);
    }

    .btn-donate {
      background: #c0ff28;
      color: #214a30;
      border: none;
      box-shadow: 0 3px 8px rgba(192, 255, 40, 0.3);
    }

    .btn-donate:hover {
      background: #90c943;
      transform: translateY(-2px);
      box-shadow: 0 5px 12px rgba(192, 255, 40, 0.4);
    }

    /* Footer */
    footer {
      background: #1f3d2f;
      color: #c0ff28;
      text-align: center;
      padding: 20px 10px;
      font-size: 0.95rem;
      letter-spacing: 0.3px;
      margin-top: auto;
    }

    /* Empty State */
    .empty-state {
      text-align: center;
      padding: 60px 20px;
      color: #666;
      grid-column: 1 / -1;
    }

    .empty-state h3 {
      font-size: 1.5rem;
      margin-bottom: 10px;
      color: #214a30;
    }

    .empty-state p {
      font-size: 1rem;
      color: #666;
    }

    /* Responsive */
    @media (max-width: 768px) {
      .nav-container {
        padding: 15px 20px;
        flex-direction: column;
        gap: 15px;
      }

      .nav-links {
        gap: 20px;
        flex-wrap: wrap;
        justify-content: center;
      }

      h2.page-title {
        font-size: 1.6rem;
        margin-bottom: 30px;
      }

      .campaign-list {
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 20px;
      }

      .campaign-card {
        max-width: 100%;
      }

      .btn-group {
        flex-direction: column;
      }
    }

    @media (max-width: 480px) {
      .campaign-list {
        grid-template-columns: 1fr;
      }
      
      .campaign-content {
        padding: 15px;
      }
      
      .campaign-card h3 {
        font-size: 1.1rem;
      }
    }
  </style>
</head>
<body>
  <header>
    <nav class="nav-container">
      <div class="logo">
        <span class="icon">👤</span>
        <span class="logo-text">Campaign Aktif</span>
      </div>
      <ul class="nav-links">
        <li><a href="../index.php">Beranda</a></li>
        <li><a href="campaign.php" class="active">Campaign</a></li>
        <li><a href="tentang-kami.php">Tentang Kami</a></li>
        <li><a href="../auth/login_penerima.php">Login penerima</a></li>
        <li><a href="../auth/login_donatur.php">Login donatur</a></li>
      </ul>
    </nav>
  </header>

  <main>
    <h2 class="page-title">Campaign Aktif</h2>
    
    <section class="campaign-list">
      <?php if (!empty($campaigns)): ?>
        <?php foreach ($campaigns as $campaign): ?>
          <?php
          // Hitung persentase progress
          $progress = 0;
          $target_dana = floatval($campaign['TARGET_DANA']);
          $dana_terkumpul = floatval($campaign['DANA_TERKUMPUL']);
          
          if ($target_dana > 0) {
              $progress = ($dana_terkumpul / $target_dana) * 100;
              $progress = min($progress, 100);
          }
          
          // Format angka ke format Rupiah
          $dana_terkumpul_formatted = formatRupiah($dana_terkumpul);
          $target_dana_formatted = formatRupiah($target_dana);
          
          // Path gambar
          $poster = getImagePath($campaign['POSTER']);
          ?>
          
          <article class="campaign-card">
            <div class="campaign-image">
              <img src="<?php echo htmlspecialchars($poster); ?>" 
                   alt="<?php echo htmlspecialchars($campaign['JUDUL_CAMPAIGN']); ?>" 
                   onerror="this.src='../assets/img/default-campaign.jpg'" />
            </div>
            <div class="campaign-content">
              <h3><?php echo htmlspecialchars($campaign['JUDUL_CAMPAIGN']); ?></h3>
              
              <div class="progress-container">
                <div class="progress-info">
                  <span class="progress-percentage"><?php echo round($progress); ?>%</span>
                </div>
                <div class="progress-bar-bg">
                  <div class="progress-bar-fg" style="width: <?php echo round($progress); ?>%"></div>
                </div>
              </div>
              
              <div class="donation-amount">
                <span><?php echo $dana_terkumpul_formatted; ?></span>
                <small>dari <?php echo $target_dana_formatted; ?></small>
              </div>
              
              <div class="btn-group">
                <a href="detail.php?id=<?php echo $campaign['ID_CAMPAIGN']; ?>" class="btn btn-detail">Detail</a>
                <a href="form-donasi.php?id=<?php echo $campaign['ID_CAMPAIGN']; ?>" class="btn btn-donate">Donasi</a>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="empty-state">
          <h3>Tidak Ada Campaign Aktif Saat Ini</h3>
          <p>Silakan kembali lagi nanti untuk melihat campaign yang tersedia.</p>
        </div>
      <?php endif; ?>
    </section>
  </main>

  <footer>
    <p>© 2025 Donasi Masjid & Amal | "Berbagi untuk Keberkahan"</p>
  </footer>

  <script>
    // Fallback untuk gambar yang error
    document.addEventListener('DOMContentLoaded', function() {
      const images = document.querySelectorAll('.campaign-card img');
      images.forEach(img => {
        img.addEventListener('error', function() {
          this.src = '../assets/img/default-campaign.jpg';
        });
      });
    });
  </script>
</body>
</html>

<?php
// Tutup koneksi
oci_free_statement($stid);
oci_close($conn);
?>