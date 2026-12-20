<?php
include 'auth_staf.php';
require_staf_role(['dokter'], 'dokter');
include 'koneksi.php';
include 'helper_antrean.php';

// Pastikan kolom anamnesa gigi tersedia di tabel kunjungan agar simpan_rekam_medis tidak gagal
$cekAnamnesaCol = @mysqli_query($koneksi, "SHOW COLUMNS FROM kunjungan LIKE 'tekanan_darah'");
if ($cekAnamnesaCol && mysqli_num_rows($cekAnamnesaCol) == 0) {
    $anamnesaCols = [
        "tekanan_darah VARCHAR(20) NULL",
        "nadi VARCHAR(10) NULL",
        "skala_nyeri TINYINT NULL",
        "onset_keluhan VARCHAR(100) NULL",
        "lokasi_keluhan VARCHAR(100) NULL",
        "kualitas_nyeri VARCHAR(100) NULL",
        "faktor_pemberat TEXT NULL",
        "faktor_peringan TEXT NULL",
        "obat_sudah_diminum TEXT NULL",
        "catatan_anamnesa TEXT NULL"
    ];
    foreach ($anamnesaCols as $cDef) {
        $cName = explode(' ', $cDef)[0];
        $chkC = @mysqli_query($koneksi, "SHOW COLUMNS FROM kunjungan LIKE '$cName'");
        if ($chkC && mysqli_num_rows($chkC) == 0) {
            @mysqli_query($koneksi, "ALTER TABLE kunjungan ADD COLUMN $cDef");
        }
    }
}

$pesan = "";
$pasien_diperiksa = null;

// 🔍 AMBIL KATA KUNCI PENCARIAN
$search_keyword = "";
if (isset($_GET['search'])) {
    $search_keyword = mysqli_real_escape_string($koneksi, $_GET['search']);
}

// 🔵 AKSI: MASUKKAN PASIEN LAMA KE ANTREAN
if (isset($_GET['aksi']) && $_GET['aksi'] == 'antreskan') {
    $id_pasien_pilih = mysqli_real_escape_string($koneksi, $_GET['id_pasien']);
    $tanggal_hari_ini = date('Y-m-d');
    $cek_antrean = mysqli_query($koneksi, "SELECT id_kunjungan FROM kunjungan WHERE id_pasien = '$id_pasien_pilih' AND DATE(tanggal_kunjungan) = '$tanggal_hari_ini' AND status_antrean NOT IN ('Selesai','Batal')");
    if (mysqli_num_rows($cek_antrean) == 0) {
        $nomor_baru = generate_nomor_antrean($koneksi, 'Ruangan Pemeriksaan', $tanggal_hari_ini);
        mysqli_query($koneksi, "INSERT INTO kunjungan (id_pasien, nomor_antrean, poli_tujuan, loket_meja, tanggal_kunjungan, keluhan, status_antrean) VALUES ('$id_pasien_pilih', '$nomor_baru', 'Ruangan Pemeriksaan', 'Ruangan Pemeriksaan', '$tanggal_hari_ini', 'Kunjungan Ulang / Chat Admin', 'Menunggu')");
        $pesan = "Pasien lama berhasil dimasukkan ke antrean dengan No: <strong>$nomor_baru</strong>!";
    } else {
        $pesan = "⚠️ Pasien sudah ada di antrean hari ini!";
    }
}

// 🟢 AKSI 3: KETIKA DOKTER KLIK TOMBOL "PERIKSA" (BUKA REKAM MEDIS)
if (isset($_GET['aksi']) && $_GET['aksi'] == 'periksa') {
    $today = date('Y-m-d');
    $id_kunjungan_pilih = (int)$_GET['id'];
    $waktu_sekarang = date('Y-m-d H:i:s');
    mysqli_query($koneksi, "UPDATE kunjungan SET status_antrean = 'Menunggu' WHERE DATE(tanggal_kunjungan) = '$today' AND status_antrean = 'Diperiksa'");
    mysqli_query($koneksi, "UPDATE kunjungan SET status_antrean = 'Diperiksa', waktu_panggil = IFNULL(waktu_panggil, '$waktu_sekarang') WHERE id_kunjungan = $id_kunjungan_pilih");
}

// 🔴 AKSI: BATAL
if (isset($_GET['aksi']) && $_GET['aksi'] == 'batal') {
    $id_kunjungan_batal = mysqli_real_escape_string($koneksi, $_GET['id']);
    mysqli_query($koneksi, "UPDATE kunjungan SET status_antrean = 'Batal' WHERE id_kunjungan = '$id_kunjungan_batal'");
}

// 💾 AKSI: SIMPAN REKAM MEDIS + ANAMNESA
if (isset($_POST['simpan_rekam_medis'])) {
    $id_kunjungan  = mysqli_real_escape_string($koneksi, $_POST['id_kunjungan']);
    $id_pasien     = mysqli_real_escape_string($koneksi, $_POST['id_pasien']);
    $nama_edit     = mysqli_real_escape_string($koneksi, $_POST['nama_lengkap']);
    $tgl_lahir_edit= mysqli_real_escape_string($koneksi, $_POST['tanggal_lahir']);
    $gender_edit   = mysqli_real_escape_string($koneksi, $_POST['gender']);
    $alamat_edit   = mysqli_real_escape_string($koneksi, $_POST['alamat']);
    $keluhan_edit  = mysqli_real_escape_string($koneksi, $_POST['keluhan']);
    $diagnosa      = mysqli_real_escape_string($koneksi, $_POST['diagnosa']);
    $terapi        = mysqli_real_escape_string($koneksi, $_POST['terapi_penanganan']);
    $riwayat_baru  = mysqli_real_escape_string($koneksi, $_POST['riwayat_penyakit']);

    // Anamnesa Gigi
    $td            = mysqli_real_escape_string($koneksi, $_POST['tekanan_darah'] ?? '');
    $nadi          = mysqli_real_escape_string($koneksi, $_POST['nadi'] ?? '');
    $skala         = intval($_POST['skala_nyeri'] ?? 0);
    $onset         = mysqli_real_escape_string($koneksi, $_POST['onset_keluhan'] ?? '');
    $lokasi        = mysqli_real_escape_string($koneksi, $_POST['lokasi_keluhan'] ?? '');
    $kualitas      = mysqli_real_escape_string($koneksi, $_POST['kualitas_nyeri'] ?? '');
    $pemberat      = mysqli_real_escape_string($koneksi, $_POST['faktor_pemberat'] ?? '');
    $peringan      = mysqli_real_escape_string($koneksi, $_POST['faktor_peringan'] ?? '');
    $obat_sdh      = mysqli_real_escape_string($koneksi, $_POST['obat_sudah_diminum'] ?? '');
    $catatan       = mysqli_real_escape_string($koneksi, $_POST['catatan_anamnesa'] ?? '');

    mysqli_query($koneksi, "UPDATE pasien SET nama_lengkap='$nama_edit', tanggal_lahir='$tgl_lahir_edit', gender='$gender_edit', alamat='$alamat_edit', riwayat_penyakit='$riwayat_baru' WHERE id_pasien='$id_pasien'");
    mysqli_query($koneksi, "UPDATE kunjungan SET
        keluhan='$keluhan_edit', diagnosa='$diagnosa', terapi_penanganan='$terapi', status_antrean='Selesai',
        tekanan_darah='$td', nadi='$nadi',
        skala_nyeri=$skala, onset_keluhan='$onset', lokasi_keluhan='$lokasi', kualitas_nyeri='$kualitas',
        faktor_pemberat='$pemberat', faktor_peringan='$peringan', obat_sudah_diminum='$obat_sdh', catatan_anamnesa='$catatan'
        WHERE id_kunjungan='$id_kunjungan'");
    $pesan = "✅ Rekam medis berhasil disimpan beserta anamnesa gigi!";
}

// 🔍 QUERY PASIEN DI PERIKSA HARI INI (Selaras dengan Admin, Loket, & Monitor TV)
$today = date('Y-m-d');
$cek_diperiksa = mysqli_query($koneksi, "SELECT k.*, p.nama_lengkap, p.tanggal_lahir, p.gender, p.alamat, p.riwayat_penyakit FROM kunjungan k JOIN pasien p ON k.id_pasien = p.id_pasien WHERE DATE(k.tanggal_kunjungan) = '$today' AND k.status_antrean = 'Diperiksa' ORDER BY k.id_kunjungan DESC LIMIT 1");
if ($cek_diperiksa && mysqli_num_rows($cek_diperiksa) > 0) {
    $pasien_diperiksa = mysqli_fetch_assoc($cek_diperiksa);
    $id_p_aktif = $pasien_diperiksa['id_pasien'];
    $hitung_kunjungan = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM kunjungan WHERE id_pasien='$id_p_aktif' AND status_antrean='Selesai'");
    $data_hitung = mysqli_fetch_assoc($hitung_kunjungan);
    $status_pasien_label = ($data_hitung['total'] > 0) ? "Pasien Lama" : "Pasien Baru";
}

// 📋 QUERY ANTREAN AKTIF HARI INI (Selaras: Dipanggil, Diperiksa, & Menunggu hari ini)
$daftar_antrean = mysqli_query($koneksi, "SELECT k.id_kunjungan, k.nomor_antrean, k.status_antrean, k.loket_meja, p.nama_lengkap, p.tanggal_lahir, k.keluhan FROM kunjungan k JOIN pasien p ON k.id_pasien = p.id_pasien WHERE DATE(k.tanggal_kunjungan) = '$today' AND k.status_antrean IN ('Dipanggil', 'Menunggu', 'Diperiksa') ORDER BY CASE WHEN k.status_antrean = 'Dipanggil' THEN 1 WHEN k.status_antrean = 'Diperiksa' THEN 2 ELSE 3 END, k.id_kunjungan ASC");

// QUERY MASTER DATA PASIEN
if (!empty($search_keyword)) {
    $query_master_pasien = "SELECT * FROM pasien WHERE nama_lengkap LIKE '%$search_keyword%' ORDER BY nama_lengkap ASC";
} else {
    $query_master_pasien = "SELECT * FROM pasien ORDER BY id_pasien DESC LIMIT 5";
}
$master_pasien = mysqli_query($koneksi, $query_master_pasien);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ruang Dokter - Praktek Mandiri drg. Azwari</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        :root {
            --bg: #f4f4f9;
            --white: #ffffff;
            --blue: #2563eb;
            --blue-light: #eff6ff;
            --green: #16a34a;
            --red: #dc2626;
            --text: #1e293b;
            --text-mid: #475569;
            --text-light: #94a3b8;
            --border: #e2e8f0;
        }
        body { font-family: 'Inter', Arial, sans-serif; margin: 20px; background-color: #f4f4f9; color: #1e293b; display: flex; gap: 20px; }
        @media (max-width: 960px) { body { flex-direction: column; margin: 12px; } }
        .sidebar-left { flex: 1.2; display: flex; flex-direction: column; gap: 15px; }
        .box { background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; }
        .box-pemeriksaan { flex: 2; background: #fff; border-top: 5px solid #28a745; height: fit-content; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 13px; }
        table, th, td { border: 1px solid #eee; }
        th, td { padding: 8px; text-align: left; }
        th { background-color: #f8f9fa; color: #333; }
        .btn-periksa { background: #28a745; color: white; padding: 4px 8px; text-decoration: none; border-radius: 4px; font-weight: bold; font-size: 12px; }
        .btn-batal { background: #dc3545; color: white; padding: 4px 8px; text-decoration: none; border-radius: 4px; font-weight: bold; font-size: 12px; }
        .btn-antreskan { background: #007BFF; color: white; padding: 4px 8px; text-decoration: none; border-radius: 4px; font-size: 11px; font-weight: bold; }
        .btn-simpan { background: #16a34a; color: white; padding: 13px; border: none; border-radius: 8px; width: 100%; font-weight: bold; font-size: 15px; cursor: pointer; margin-top: 10px; }
        .btn-simpan:hover { background: #15803d; }
        .badge { padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: bold; color: white; display: inline-block; }
        .badge-baru { background-color: #28a745; }
        .badge-lama { background-color: #007BFF; }
        .alert { padding: 10px 14px; background: #d4edda; color: #155724; border-radius: 8px; font-weight: bold; text-align: center; border: 1px solid #c3e6cb; }
        .input-inline { border: 1px solid #ccc; padding: 6px; width: 100%; box-sizing: border-box; }
        .search-container { display: flex; gap: 5px; margin-bottom: 10px; }
        .search-input { flex: 1; padding: 7px 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 13px; }
        .btn-search { background: #6c757d; color: white; border: none; padding: 7px 12px; border-radius: 6px; cursor: pointer; font-weight: bold; }

        /* Form Pemeriksaan & Anamnesa Gigi */
        .periksa-wrap { display: flex; flex-direction: column; gap: 14px; margin-top: 10px; }
        .pasien-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 10px; }
        .strip-field label { display: block; font-size: 10.5px; font-weight: 700; color: var(--text-mid); text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 4px; }
        .strip-input { width: 100%; padding: 8px 10px; font-size: 13px; border: 1px solid var(--border); border-radius: 8px; outline: none; font-family: inherit; color: var(--text); background: #fff; }
        .strip-input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(37,99,235,0.08); }
        select.strip-input { cursor: pointer; }
        .section-label { font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; color: var(--text-mid); padding: 8px 12px; background: #f8fafc; border-radius: 8px; border-left: 3px solid var(--blue); margin: 4px 0; }
        .vitals-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; }
        .anamnesa-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .skala-wrap { display: flex; align-items: center; gap: 10px; }
        .skala-slider { flex: 1; -webkit-appearance: none; height: 6px; border-radius: 4px; outline: none; cursor: pointer; background: linear-gradient(to right, #22c55e 0%, #facc15 50%, #ef4444 100%); }
        .skala-slider::-webkit-slider-thumb { -webkit-appearance: none; width: 18px; height: 18px; border-radius: 50%; background: #fff; border: 2px solid var(--blue); cursor: pointer; box-shadow: 0 1px 4px rgba(0,0,0,0.2); }
        .skala-val { width: 32px; height: 32px; border-radius: 50%; background: var(--blue); color: #fff; font-size: 13px; font-weight: 800; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .rm-textarea { width: 100%; padding: 9px 11px; font-size: 13px; border: 1px solid var(--border); border-radius: 8px; outline: none; font-family: inherit; resize: vertical; color: var(--text); }
        .rm-textarea:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(37,99,235,0.08); }
        .empty-state { text-align: center; padding: 50px 20px; color: #64748b; }
        .empty-state .icon { font-size: 42px; margin-bottom: 10px; }
        @media (max-width: 768px) {
            .vitals-grid, .anamnesa-grid, .pasien-strip { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <!-- CONTAINER KIRI (ANTREAN & MASTER DATA) -->
    <div class="sidebar-left">

        <!-- HEADER TANGGAL & AKUN DOKTER -->
        <div style="background:#fff; padding:12px 20px; border-radius:10px; box-shadow:0 2px 10px rgba(0,0,0,0.05); border:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <button type="button" onclick="if (window.history.length > 1 && document.referrer && document.referrer !== window.location.href) { window.history.back(); } else { window.location.href='login_utama.php'; }" style="background:#f1f5f9; color:#0f172a; border:1px solid #cbd5e1; padding:6px 12px; border-radius:6px; font-size:12px; font-weight:bold; cursor:pointer;">← Kembali</button>
                <div>
                    <h2 style="margin:0; font-size:18px; color:#333;">🩺 Ruang Dokter (POV Dokter)</h2>
                    <small style="color:#0d9488; font-weight:bold;">Login: <?php echo htmlspecialchars($_SESSION['staf_nama'] ?? 'drg. Azwari'); ?> • Praktek Mandiri drg. Azwari</small>
                </div>
            </div>
            <div style="text-align:right; display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <div>
                    <div style="font-size:13px; font-weight:bold; color:#333;"><?php echo strftime('%A', time()); ?>, <?php echo date('d M Y'); ?></div>
                    <small style="color:#888;"><?php echo date('H:i'); ?> WIB</small>
                </div>
                <a href="monitor_antrean.php" target="_blank" style="background:#0284c7; color:#fff; padding:6px 10px; border-radius:6px; text-decoration:none; font-size:12px; font-weight:bold;">📺 TV</a>
                <a href="pengaturan_akun_staf.php" style="background:#e0f2fe; color:#0369a1; padding:6px 10px; border-radius:6px; text-decoration:none; font-size:12px; font-weight:bold;">⚙️ Akun</a>
                <a href="portal.php" style="background:#f1f5f9; color:#334155; padding:6px 10px; border-radius:6px; text-decoration:none; font-size:12px; font-weight:bold;">Portal</a>
                <a href="logout_staf.php?role=dokter" style="background:#fee2e2; color:#dc2626; padding:6px 10px; border-radius:6px; text-decoration:none; font-size:12px; font-weight:bold;">Keluar</a>
            </div>
        </div>

        <!-- PENGUMUMAN NOTIFIKASI -->
        <?php if ($pesan != ""): ?>
            <div class="alert"><?php echo $pesan; ?></div>
        <?php endif; ?>

        <!-- BOX 1: ANTREAN AKTIF HARI INI -->
        <div class="box">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                <h3 style="margin:0;">📋 Antrean Pasien</h3>
                <a href="laporan.php" target="_blank" style="background:#17a2b8; color:white; padding:5px 10px; text-decoration:none; border-radius:4px; font-size:12px; font-weight:bold;">📥 Excel Report</a>
            </div>

            <div id="dokterQueueWrap">
            <?php if (!$daftar_antrean || mysqli_num_rows($daftar_antrean) == 0): ?>
                <p style="color: #999; font-size:13px;">Belum ada pasien dalam antrean aktif hari ini.</p>
            <?php else: ?>
                <table>
                    <?php while($row = mysqli_fetch_assoc($daftar_antrean)):
                        $noJs = htmlspecialchars($row['nomor_antrean'] ?: 'A-000', ENT_QUOTES);
                        $loketJs = htmlspecialchars($row['loket_meja'] ?: 'Ruangan Pemeriksaan', ENT_QUOTES);
                        $st = $row['status_antrean'];
                    ?>
                        <tr>
                            <td>
                                <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-bottom:2px;">
                                    <span style="background:#e0f2fe; color:#0284c7; font-weight:800; font-size:11px; padding:2px 7px; border-radius:5px;"><?php echo htmlspecialchars($row['nomor_antrean'] ?: 'A-000'); ?></span>
                                    <strong><?php echo htmlspecialchars($row['nama_lengkap']); ?></strong>
                                    <?php if ($st === 'Dipanggil'): ?>
                                        <span class="badge" style="background:#0284c7;">📢 Dipanggil</span>
                                    <?php elseif ($st === 'Diperiksa'): ?>
                                        <span class="badge badge-baru">🩺 Diperiksa</span>
                                    <?php else: ?>
                                        <span class="badge" style="background:#d97706;">⏳ Menunggu</span>
                                    <?php endif; ?>
                                </div>
                                <small style="color:#666;"><?php echo date('d M Y', strtotime($row['tanggal_lahir'])); ?> • <?php echo htmlspecialchars($row['keluhan'] ?: '-'); ?></small>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <button type="button" onclick="panggilDariDokter(<?php echo (int)$row['id_kunjungan']; ?>, '<?php echo $noJs; ?>', '<?php echo $loketJs; ?>')" style="background:<?php echo $st === 'Dipanggil' ? '#f59e0b' : '#0284c7'; ?>; color:#fff; border:none; padding:4px 8px; border-radius:4px; font-weight:bold; cursor:pointer; font-size:12px;">
                                    <?php echo $st === 'Dipanggil' ? '🔁 Ulang' : '📢 Panggil'; ?>
                                </button>
                                <a href="dokter.php?aksi=periksa&id=<?php echo $row['id_kunjungan']; ?>" class="btn-periksa">🩺 Periksa</a>
                                <a href="dokter.php?aksi=batal&id=<?php echo $row['id_kunjungan']; ?>" class="btn-batal" onclick="return confirm('Batalkan?')">✕</a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </table>
            <?php endif; ?>
            </div>
        </div>

        <!-- BOX 2: MASTER DATA REGISTER PASIEN + SEARCH -->
        <div class="box" style="background: #edf2f7;">
            <h3 style="margin-top:0; margin-bottom:10px;">🔍 Buku Registrasi & Cari Pasien</h3>

            <form action="dokter.php" method="GET" class="search-container">
                <input type="text" name="search" class="search-input" placeholder="Ketik nama pasien lama..." value="<?php echo htmlspecialchars($search_keyword); ?>">
                <button type="submit" class="btn-search">Cari</button>
                <?php if(!empty($search_keyword)): ?>
                    <a href="dokter.php" style="background:#e2e8f0; color:#333; padding:6px 10px; text-decoration:none; border-radius:6px; font-size:12px; font-weight:bold;">Reset</a>
                <?php endif; ?>
            </form>

            <table>
                <thead>
                    <tr>
                        <th>Nama Pasien (Master)</th>
                        <th>Aksi Cepat</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(!$master_pasien || mysqli_num_rows($master_pasien) == 0): ?>
                        <tr><td colspan="2" style="color:#777; text-align:center;">Pasien tidak ditemukan.</td></tr>
                    <?php else: ?>
                        <?php while($p = mysqli_fetch_assoc($master_pasien)): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($p['nama_lengkap']); ?></strong><br>
                                    <small><?php echo date('d M Y', strtotime($p['tanggal_lahir'])); ?> | <?php echo htmlspecialchars($p['alamat']); ?></small>
                                </td>
                                <td>
                                    <a href="dokter.php?aksi=antreskan&id_pasien=<?php echo $p['id_pasien']; ?>" class="btn-antreskan">+ Antrean</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div><!-- end sidebar-left -->

    <!-- CONTAINER KANAN (RUANG PERIKSA & ANAMNESA GIGI) -->
    <div class="box box-pemeriksaan">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; border-bottom:1px solid #e2e8f0; padding-bottom:12px; margin-bottom:14px;">
            <h3 style="margin:0;">
                🩺 Ruang Pemeriksaan
                <?php if($pasien_diperiksa != null): ?>
                    <span class="badge <?php echo ($status_pasien_label == 'Pasien Lama') ? 'badge-lama' : 'badge-baru'; ?>">
                        <?php echo $status_pasien_label; ?>
                    </span>
                <?php endif; ?>
            </h3>
            <?php if($pasien_diperiksa != null): ?>
                <span style="font-size:12px; color:#475569; font-weight:700;">
                    No. <?php echo htmlspecialchars($pasien_diperiksa['nomor_antrean'] ?? '-'); ?>
                </span>
            <?php endif; ?>
        </div>

        <div>
            <?php if ($pasien_diperiksa == null): ?>
                <div class="empty-state">
                    <div class="icon">🪑</div>
                    <p style="margin:0 0 6px; font-weight:700; color:#334155;">Belum ada pasien yang sedang diperiksa</p>
                    <small>Pilih pasien dari daftar antrean di sebelah kiri, lalu klik <strong>🩺 Periksa</strong></small>
                </div>

            <?php else: ?>
            <form action="" method="POST">
                <input type="hidden" name="id_kunjungan" value="<?php echo $pasien_diperiksa['id_kunjungan']; ?>">
                <input type="hidden" name="id_pasien" value="<?php echo $pasien_diperiksa['id_pasien']; ?>">

                <div class="periksa-wrap">

                    <!-- ── BAGIAN 1: DATA PASIEN ── -->
                    <div class="section-label">👤 Data Identitas Pasien</div>
                    <div class="pasien-strip">
                        <div class="strip-field">
                            <label>Nama Lengkap</label>
                            <input type="text" name="nama_lengkap" class="strip-input" value="<?php echo htmlspecialchars($pasien_diperiksa['nama_lengkap']); ?>" required>
                        </div>
                        <div class="strip-field">
                            <label>Tanggal Lahir</label>
                            <input type="date" name="tanggal_lahir" class="strip-input" value="<?php echo $pasien_diperiksa['tanggal_lahir']; ?>" required>
                        </div>
                        <div class="strip-field">
                            <label>Jenis Kelamin</label>
                            <select name="gender" class="strip-input" required>
                                <option value="Laki-laki" <?php echo $pasien_diperiksa['gender']=='Laki-laki'?'selected':''; ?>>Laki-laki</option>
                                <option value="Perempuan" <?php echo $pasien_diperiksa['gender']=='Perempuan'?'selected':''; ?>>Perempuan</option>
                                <option value="-" <?php echo $pasien_diperiksa['gender']=='-'?'selected':''; ?>>-</option>
                            </select>
                        </div>
                        <div class="strip-field" style="grid-column: span 2;">
                            <label>Alamat Tinggal</label>
                            <input type="text" name="alamat" class="strip-input" value="<?php echo htmlspecialchars($pasien_diperiksa['alamat']); ?>" required>
                        </div>
                        <div class="strip-field">
                            <label>Riwayat Alergi & Penyakit</label>
                            <input type="text" name="riwayat_penyakit" class="strip-input" value="<?php echo htmlspecialchars($pasien_diperiksa['riwayat_penyakit']); ?>" placeholder="Contoh: Alergi amoxicillin">
                        </div>
                    </div>

                    <!-- ── BAGIAN 2: KELUHAN UTAMA ── -->
                    <div class="section-label">🗣️ Keluhan Utama</div>
                    <div>
                        <label style="font-size:11px;font-weight:700;color:var(--text-light);text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:4px;">Keluhan yang Disampaikan Pasien</label>
                        <textarea name="keluhan" class="rm-textarea" rows="2" required placeholder="Contoh: Gigi geraham bawah kiri terasa nyeri saat dikunyah"><?php echo htmlspecialchars($pasien_diperiksa['keluhan']); ?></textarea>
                    </div>

                    <!-- ── BAGIAN 3: ANAMNESA GIGI ── -->
                    <div class="section-label">🦷 Anamnesa Gigi</div>

                    <div class="anamnesa-grid">
                        <div class="strip-field">
                            <label>Onset / Sejak Kapan</label>
                            <input type="text" name="onset_keluhan" class="strip-input" value="<?php echo htmlspecialchars($pasien_diperiksa['onset_keluhan'] ?? ''); ?>" placeholder="Contoh: 3 hari yang lalu, sejak kemarin">
                        </div>
                        <div class="strip-field">
                            <label>Lokasi Gigi yang Sakit</label>
                            <select name="lokasi_keluhan" class="strip-input">
                                <?php
                                $lokasi_options = [
                                    '' => '-- Pilih Lokasi --',
                                    'RA Anterior (gigi depan atas)' => 'RA Anterior (gigi depan atas)',
                                    'RA Posterior Kanan (gigi belakang kanan atas)' => 'RA Posterior Kanan (gigi belakang kanan atas)',
                                    'RA Posterior Kiri (gigi belakang kiri atas)' => 'RA Posterior Kiri (gigi belakang kiri atas)',
                                    'RB Anterior (gigi depan bawah)' => 'RB Anterior (gigi depan bawah)',
                                    'RB Posterior Kanan (gigi belakang kanan bawah)' => 'RB Posterior Kanan (gigi belakang kanan bawah)',
                                    'RB Posterior Kiri (gigi belakang kiri bawah)' => 'RB Posterior Kiri (gigi belakang kiri bawah)',
                                    'Gusi / Jaringan Lunak' => 'Gusi / Jaringan Lunak',
                                    'Beberapa Area' => 'Beberapa Area',
                                ];
                                $savedLokasi = $pasien_diperiksa['lokasi_keluhan'] ?? '';
                                foreach ($lokasi_options as $val => $label) {
                                    $sel = ($savedLokasi === $val) ? 'selected' : '';
                                    echo "<option value=\"$val\" $sel>$label</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="strip-field">
                            <label>Sifat / Kualitas Nyeri</label>
                            <select name="kualitas_nyeri" class="strip-input">
                                <?php
                                $nyeri_opts = [
                                    '' => '-- Pilih Sifat Nyeri --',
                                    'Spontan (nyeri tanpa sebab)' => 'Spontan (nyeri tanpa sebab)',
                                    'Saat dikunyah / ditekan' => 'Saat dikunyah / ditekan',
                                    'Terhadap rangsang dingin' => 'Terhadap rangsang dingin',
                                    'Terhadap rangsang panas' => 'Terhadap rangsang panas',
                                    'Terhadap rangsang manis' => 'Terhadap rangsang manis',
                                    'Berdenyut-denyut' => 'Berdenyut-denyut',
                                    'Nyeri tajam / menusuk' => 'Nyeri tajam / menusuk',
                                    'Ngilu ringan' => 'Ngilu ringan',
                                    'Tidak nyeri (kontrol / tambal)' => 'Tidak nyeri (kontrol / tambal)',
                                ];
                                $savedKualitas = $pasien_diperiksa['kualitas_nyeri'] ?? '';
                                foreach ($nyeri_opts as $val => $label) {
                                    $sel = ($savedKualitas === $val) ? 'selected' : '';
                                    echo "<option value=\"$val\" $sel>$label</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="strip-field">
                            <label>Skala Nyeri (0 = tidak sakit, 10 = sangat sakit)</label>
                            <div class="skala-wrap">
                                <input type="range" name="skala_nyeri" class="skala-slider" min="0" max="10" value="<?php echo $pasien_diperiksa['skala_nyeri'] ?? 0; ?>" oninput="document.getElementById('skalaVal').textContent=this.value">
                                <div class="skala-val" id="skalaVal"><?php echo $pasien_diperiksa['skala_nyeri'] ?? 0; ?></div>
                            </div>
                        </div>
                        <div class="strip-field">
                            <label>Faktor Pemberat</label>
                            <input type="text" name="faktor_pemberat" class="strip-input" value="<?php echo htmlspecialchars($pasien_diperiksa['faktor_pemberat'] ?? ''); ?>" placeholder="Contoh: Minum dingin, dikunyah, malam hari">
                        </div>
                        <div class="strip-field">
                            <label>Faktor Peringan</label>
                            <input type="text" name="faktor_peringan" class="strip-input" value="<?php echo htmlspecialchars($pasien_diperiksa['faktor_peringan'] ?? ''); ?>" placeholder="Contoh: Setelah minum obat, berkumur">
                        </div>
                        <div class="strip-field" style="grid-column: span 2;">
                            <label>Obat yang Sudah Diminum</label>
                            <input type="text" name="obat_sudah_diminum" class="strip-input" value="<?php echo htmlspecialchars($pasien_diperiksa['obat_sudah_diminum'] ?? ''); ?>" placeholder="Contoh: Paracetamol 500mg, Asam Mefenamat, belum minum obat">
                        </div>
                        <div class="strip-field" style="grid-column: span 2;">
                            <label>Catatan Anamnesa Tambahan</label>
                            <textarea name="catatan_anamnesa" class="rm-textarea" rows="2" placeholder="Contoh: Pasien pernah tambal gigi yang sama 1 tahun lalu, tambalan lepas..."><?php echo htmlspecialchars($pasien_diperiksa['catatan_anamnesa'] ?? ''); ?></textarea>
                        </div>
                    </div>

                    <!-- ── BAGIAN 4: TANDA VITAL (Penting sebelum tindakan/anestesi) ── -->
                    <div class="section-label">💓 Tanda Vital <span style="font-size:10px;font-weight:500;color:var(--text-light);">(Penting sebelum tindakan / anestesi lokal)</span></div>
                    <div class="vitals-grid">
                        <div class="strip-field">
                            <label>Tekanan Darah</label>
                            <input type="text" name="tekanan_darah" class="strip-input" value="<?php echo htmlspecialchars($pasien_diperiksa['tekanan_darah'] ?? ''); ?>" placeholder="120/80">
                        </div>
                        <div class="strip-field">
                            <label>Nadi (x/menit)</label>
                            <input type="text" name="nadi" class="strip-input" value="<?php echo htmlspecialchars($pasien_diperiksa['nadi'] ?? ''); ?>" placeholder="80">
                        </div>
                    </div>

                    <!-- ── BAGIAN 5: REKAM MEDIS ── -->
                    <div class="section-label">📝 Rekam Medis & Tindakan</div>
                    <div style="display:flex;flex-direction:column;gap:10px;">
                        <div>
                            <label style="font-size:11px;font-weight:700;color:var(--text-mid);text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:4px;">Diagnosa (Deskripsi Medis)</label>
                            <textarea name="diagnosa" class="rm-textarea" rows="2" required placeholder="Contoh: Karies dentin gigi 36 / Pulpitis reversibel"><?php echo htmlspecialchars($pasien_diperiksa['diagnosa'] ?? ''); ?></textarea>
                        </div>
                        <div>
                            <label style="font-size:11px;font-weight:700;color:var(--text-mid);text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:4px;">Terapi Tindakan & Resep Obat</label>
                            <textarea name="terapi_penanganan" class="rm-textarea" rows="3" required placeholder="Contoh: Tambal komposit gigi 36 / Amoxicillin 500mg 3x1"><?php echo htmlspecialchars($pasien_diperiksa['terapi_penanganan'] ?? ''); ?></textarea>
                        </div>
                    </div>

                    <!-- TOMBOL SIMPAN -->
                    <button type="submit" name="simpan_rekam_medis" class="btn-simpan">
                        ✓ Simpan Rekam Medis &amp; Selesai Berobat
                    </button>

                </div><!-- end periksa-wrap -->
            </form>
            <?php endif; ?>
        </div>
    </div><!-- end box-pemeriksaan -->

<script src="suara_antrean.js"></script>
<script>
function escHtmlDok(str) {
    return String(str || '').replace(/[&<>"']/g, function(m) {
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
    });
}

async function panggilDariDokter(idKunjungan, nomorAntrean, loketMeja) {
    if (window.KlinikVoice) {
        window.KlinikVoice.speak(nomorAntrean, loketMeja || 'Ruangan Pemeriksaan');
    }
    try {
        const fd = new FormData();
        fd.append('aksi', 'update_status');
        fd.append('id_kunjungan', idKunjungan);
        fd.append('status', 'Dipanggil');
        fd.append('loket_meja', loketMeja || 'Ruangan Pemeriksaan');
        const res = await fetch('api_antrean.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.status === 'success') {
            await syncDokterQueue();
        } else {
            alert('Gagal: ' + (data.message || 'Tidak diketahui'));
        }
    } catch (e) {}
}

async function syncDokterQueue() {
    try {
        const res = await fetch('api_antrean.php?aksi=get_antrean_hari_ini&t=' + Date.now());
        const data = await res.json();
        if (data.status !== 'success') return;
        const wrap = document.getElementById('dokterQueueWrap');
        if (!wrap) return;
        const rows = (data.antrean || []).filter(r => ['Dipanggil', 'Diperiksa', 'Menunggu'].includes(r.status_antrean));
        if (!rows.length) {
            wrap.innerHTML = '<p style="color: #999; font-size:13px;">Belum ada pasien dalam antrean aktif hari ini.</p>';
            return;
        }
        let html = '<table>';
        rows.forEach(row => {
            const st = row.status_antrean;
            const noEsc = escHtmlDok(row.nomor_antrean);
            const loketEsc = escHtmlDok(row.loket_meja);
            let stBadge = '<span class="badge" style="background:#d97706;">⏳ Menunggu</span>';
            if (st === 'Dipanggil') stBadge = '<span class="badge" style="background:#0284c7;">📢 Dipanggil</span>';
            else if (st === 'Diperiksa') stBadge = '<span class="badge badge-baru">🩺 Diperiksa</span>';
            const btnBg = st === 'Dipanggil' ? '#f59e0b' : '#0284c7';
            const btnTxt = st === 'Dipanggil' ? '🔁 Ulang' : '📢 Panggil';
            html += `
                <tr>
                    <td>
                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-bottom:2px;">
                            <span style="background:#e0f2fe; color:#0284c7; font-weight:800; font-size:11px; padding:2px 7px; border-radius:5px;">${noEsc}</span>
                            <strong>${escHtmlDok(row.nama_lengkap)}</strong>
                            ${stBadge}
                        </div>
                        <small style="color:#666;">${escHtmlDok(row.tgl_lahir_fmt)} • ${escHtmlDok(row.keluhan)}</small>
                    </td>
                    <td style="text-align: right; white-space: nowrap;">
                        <button type="button" onclick="panggilDariDokter(${row.id_kunjungan}, '${noEsc}', '${loketEsc}')" style="background:${btnBg}; color:#fff; border:none; padding:4px 8px; border-radius:4px; font-weight:bold; cursor:pointer; font-size:12px;">${btnTxt}</button>
                        <a href="dokter.php?aksi=periksa&id=${row.id_kunjungan}" class="btn-periksa">🩺 Periksa</a>
                        <a href="dokter.php?aksi=batal&id=${row.id_kunjungan}" class="btn-batal" onclick="return confirm('Batalkan?')">✕</a>
                    </td>
                </tr>
            `;
        });
        html += '</table>';
        wrap.innerHTML = html;
    } catch (e) {}
}
setInterval(syncDokterQueue, 3000);
</script>
</body>
</html>
