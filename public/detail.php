<?php
// Koneksi database Oracle
require_once '../config/db.php';

// Ambil ID campaign dari URL
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id <= 0) {
    header('Location: campaign.php');
    exit;
}

// Query untuk mengambil detail campaign
$query = "
    SELECT * FROM campaign 
    WHERE ID_CAMPAIGN = :id
";

$stid = oci_parse($conn, $query);
oci_bind_by_name($stid, ':id', $id);
oci_execute($stid);

$campaign = oci_fetch_assoc($stid);

if (!$campaign) {
    header('Location: campaign.php');
    exit;
}

// Fungsi helper
function formatRupiah($number) {
    return 'Rp ' . number_format($number, 0, ',', '.');
}

function getImagePath($poster_path) {
    if (empty($poster_path)) {
        return '../assets/img/default-campaign.jpg';
    }
    
    if (strpos($poster_path, '../') === 0) {
        return $poster_path;
    }
    
    if (strpos($poster_path, 'assets/') === 0) {
        return '../' . $poster_path;
    }
    
    return '../assets/img/campaign/' . $poster_path;
}

// Hitung progress
$target_dana = floatval($campaign['TARGET_DANA']);
$dana_terkumpul = floatval($campaign['DANA_TERKUMPUL']);
$progress = 0;

if ($target_dana > 0) {
    $progress = ($dana_terkumpul / $target_dana) * 100;
    $progress = min($progress, 100);
}

// Format tanggal
$tanggal_mulai = date('d F Y', strtotime($campaign['TANGGAL_MULAI']));
$tanggal_deadline = date('d F Y', strtotime($campaign['TANGGAL_DEADLINE']));
$sisa_hari = max(0, floor((strtotime($campaign['TANGGAL_DEADLINE']) - time()) / (60 * 60 * 24)));

// Path gambar
$poster = getImagePath($campaign['POSTER']);

oci_free_statement($stid);
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?php echo htmlspecialchars($campaign['JUDUL_CAMPAIGN']); ?> - Donasi Masjid & Amal</title>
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
      padding: 40px 20px;
    }

    .container {
      max-width: 1200px;
      margin: 0 auto;
    }

    /* Breadcrumb */
    .breadcrumb {
      margin-bottom: 30px;
    }

    .breadcrumb a {
      color: #90c943;
      text-decoration: none;
    }

    .breadcrumb a:hover {
      text-decoration: underline;
    }

    /* Campaign Detail */
    .campaign-detail {
      display: grid;
      grid-template-columns: 1fr 400px;
      gap: 40px;
      background: #fff;
      border-radius: 15px;
      overflow: hidden;
      box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
    }

    /* Campaign Image */
    .campaign-image {
      position: relative;
    }

    .campaign-image img {
      width: 100%;
      height: 500px;
      object-fit: cover;
      object-position: center;
    }

    /* Campaign Info */
    .campaign-info {
      padding: 40px;
    }

    .campaign-title {
      font-size: 2rem;
      font-weight: 800;
      color: #214a30;
      margin-bottom: 20px;
      line-height: 1.3;
    }

    /* Campaign Stats */
    .campaign-stats {
      background: #f8fdf0;
      padding: 25px;
      border-radius: 12px;
      margin-bottom: 30px;
    }

    .stat-item {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 15px;
    }

    .stat-item:last-child {
      margin-bottom: 0;
    }

    .stat-label {
      color: #666;
      font-size: 0.95rem;
    }

    .stat-value {
      font-weight: 700;
      color: #214a30;
    }

    .progress-container {
      margin: 20px 0;
    }

    .progress-info {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 10px;
    }

    .progress-percentage {
      font-weight: 700;
      color: #214a30;
      font-size: 1.1rem;
    }

    .progress-bar-bg {
      background: #e8f2e3;
      border-radius: 10px;
      height: 12px;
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
      text-align: center;
      margin: 25px 0;
    }

    .donation-amount .collected {
      font-size: 1.8rem;
      font-weight: 800;
      color: #214a30;
      display: block;
    }

    .donation-amount .target {
      color: #666;
      font-size: 1rem;
    }

    /* Action Buttons */
    .action-buttons {
      display: flex;
      gap: 15px;
      margin-top: 30px;
    }

    .btn {
      text-decoration: none;
      font-weight: 700;
      font-size: 1rem;
      padding: 15px 25px;
      border-radius: 10px;
      transition: all 0.3s ease;
      flex: 1;
      text-align: center;
      display: inline-block;
    }

    .btn-donate {
      background: #c0ff28;
      color: #214a30;
      border: none;
      box-shadow: 0 4px 12px rgba(192, 255, 40, 0.3);
    }

    .btn-donate:hover {
      background: #90c943;
      transform: translateY(-2px);
      box-shadow: 0 6px 15px rgba(192, 255, 40, 0.4);
    }

    .btn-share {
      background: #fff;
      border: 2px solid #90c943;
      color: #214a30;
    }

    .btn-share:hover {
      background: #90c943;
      color: #fff;
      transform: translateY(-2px);
    }

    /* Campaign Description */
    .campaign-description {
      margin-top: 40px;
    }

    .description-title {
      font-size: 1.5rem;
      font-weight: 700;
      color: #214a30;
      margin-bottom: 20px;
      border-bottom: 2px solid #c0ff28;
      padding-bottom: 10px;
    }

    .description-content {
      color: #333;
      line-height: 1.8;
      font-size: 1.05rem;
    }

    .description-content p {
      margin-bottom: 15px;
    }

    .description-content p:last-child {
      margin-bottom: 0;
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

    /* Responsive */
    @media (max-width: 968px) {
      .campaign-detail {
        grid-template-columns: 1fr;
        gap: 0;
      }
      
      .campaign-image img {
        height: 350px;
      }
      
      .campaign-info {
        padding: 30px;
      }
    }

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

      .campaign-title {
        font-size: 1.6rem;
      }

      .action-buttons {
        flex-direction: column;
      }

      .btn {
        padding: 12px 20px;
      }
    }

    @media (max-width: 480px) {
      .campaign-info {
        padding: 20px;
      }
      
      .campaign-stats {
        padding: 20px;
      }
      
      .donation-amount .collected {
        font-size: 1.5rem;
      }
    }
  </style>
</head>
<body>
  <header>
    <nav class="nav-container">
      <div class="logo">
        <span class="icon">👤</span>
        <span class="logo-text">Donasi Masjid & Amal</span>
      </div>
      <ul class="nav-links">
        <li><a href="../index.php">Beranda</a></li>
        <li><a href="campaign.php">Campaign</a></li>
        <li><a href="tentang-kami.php">Tentang Kami</a></li>
        <li><a href="../auth/login_penerima.php">Login penerima</a></li>
        <li><a href="../auth/login_donatur.php">Login donatur</a></li>
      </ul>
    </nav>
  </header>

  <main>
    <div class="container">
      <!-- Breadcrumb -->
      <div class="breadcrumb">
        <a href="campaign.php">Campaign Aktif</a> &raquo; 
        <span><?php echo htmlspecialchars($campaign['JUDUL_CAMPAIGN']); ?></span>
      </div>

      <!-- Campaign Detail -->
      <div class="campaign-detail">
        <!-- Campaign Image -->
        <div class="campaign-image">
          <img src="<?php echo htmlspecialchars($poster); ?>" 
               alt="<?php echo htmlspecialchars($campaign['JUDUL_CAMPAIGN']); ?>" 
               onerror="this.src='../assets/img/default-campaign.jpg'" />
        </div>

        <!-- Campaign Info -->
        <div class="campaign-info">
          <h1 class="campaign-title"><?php echo htmlspecialchars($campaign['JUDUL_CAMPAIGN']); ?></h1>
          
          <!-- Campaign Stats -->
          <div class="campaign-stats">
            <div class="stat-item">
              <span class="stat-label">Status</span>
              <span class="stat-value" style="color: #90c943;"><?php echo htmlspecialchars($campaign['STATUS']); ?></span>
            </div>
            <div class="stat-item">
              <span class="stat-label">Tanggal Mulai</span>
              <span class="stat-value"><?php echo $tanggal_mulai; ?></span>
            </div>
            <div class="stat-item">
              <span class="stat-label">Tanggal Berakhir</span>
              <span class="stat-value"><?php echo $tanggal_deadline; ?></span>
            </div>
            <div class="stat-item">
              <span class="stat-label">Sisa Waktu</span>
              <span class="stat-value"><?php echo $sisa_hari; ?> hari</span>
            </div>
          </div>

          <!-- Progress Bar -->
          <div class="progress-container">
            <div class="progress-info">
              <span class="progress-percentage"><?php echo round($progress); ?>% Tercapai</span>
            </div>
            <div class="progress-bar-bg">
              <div class="progress-bar-fg" style="width: <?php echo round($progress); ?>%"></div>
            </div>
          </div>

          <!-- Donation Amount -->
          <div class="donation-amount">
            <span class="collected"><?php echo formatRupiah($dana_terkumpul); ?></span>
            <span class="target">dari target <?php echo formatRupiah($target_dana); ?></span>
          </div>

          <!-- Action Buttons -->
          <div class="action-buttons">
            <a href="form-donasi.php?id=<?php echo $id; ?>" class="btn btn-donate">Donasi Sekarang</a>
            <button class="btn btn-share" onclick="shareCampaign()">Bagikan</button>
          </div>
        </div>
      </div>

      <!-- Campaign Description -->
      <div class="campaign-description">
        <h2 class="description-title">Deskripsi Campaign</h2>
        <div class="description-content">
          <?php 
          // Tampilkan deskripsi campaign
          $deskripsi = $campaign['DESKRIPSI'];
          // Jika deskripsi adalah CLOB object, convert ke string
          if (is_object($deskripsi) && method_exists($deskripsi, "load")) {
              $deskripsi = $deskripsi->load();
          }
          echo nl2br(htmlspecialchars($deskripsi)); 
          ?>
        </div>
      </div>
    </div>
  </main>

  <footer>
    <p>© 2025 Donasi Masjid & Amal | "Berbagi untuk Keberkahan"</p>
  </footer>

  <script>
    // Fallback untuk gambar yang error
    document.addEventListener('DOMContentLoaded', function() {
      const images = document.querySelectorAll('.campaign-image img');
      images.forEach(img => {
        img.addEventListener('error', function() {
          this.src = '../assets/img/default-campaign.jpg';
        });
      });
    });

    // Fungsi share campaign
    function shareCampaign() {
      const title = "<?php echo addslashes($campaign['JUDUL_CAMPAIGN']); ?>";
      const url = window.location.href;
      
      if (navigator.share) {
        navigator.share({
          title: title,
          url: url
        })
        .then(() => console.log('Berhasil dibagikan'))
        .catch((error) => console.log('Error sharing:', error));
      } else {
        // Fallback untuk browser yang tidak support Web Share API
        navigator.clipboard.writeText(url).then(function() {
          alert('Link campaign telah disalin ke clipboard!');
        }, function() {
          // Fallback jika clipboard tidak support
          prompt('Salin link berikut:', url);
        });
      }
    }
  </script>
</body>
</html>

<?php
// Tutup koneksi
oci_close($conn);
?>