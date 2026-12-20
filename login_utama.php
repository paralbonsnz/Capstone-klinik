<?php
include 'auth_staf.php';
include 'koneksi.php';

$validStaffRoles = ['dokter', 'petugas', 'admin'];
$selectedRole = isset($_GET['role']) && in_array($_GET['role'], $validStaffRoles, true) ? $_GET['role'] : '';
if (isset($_POST['role']) && in_array($_POST['role'], $validStaffRoles, true)) {
    $selectedRole = $_POST['role'];
}

// 1. Jika pasien SUDAH login dan mencoba iseng memilih role Dokter/Petugas/Admin → tetap kunci di Dashboard Pasien
if (isset($_SESSION['id_pasien']) && empty($_SESSION['staf_role'])) {
    if ($selectedRole !== '' || $_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Location: dashboard_pasien.php?peringatan=akses_terbatas');
        exit;
    }
}

// 2. Cek apakah sesi ini sedang terkunci sementara akibat 3x percobaan gagal masuk sebagai Staf/Dokter/Admin
$lockUntil = (int)($_SESSION['staf_lock_until'] ?? 0);
if ($selectedRole !== '' && $lockUntil > time() && !isset($_POST['ubah_sandi_staf'])) {
    header('Location: login.php?akses=dialihkan_pasien');
    exit;
}

$accounts = staf_accounts($koneksi);

// 3. Jika staf sudah login sesuai role yang dipilih dan tidak ada pesan error/akses, langsung arahkan ke halamannya
if ($selectedRole !== '' && isset($_SESSION['staf_role']) && $_SESSION['staf_role'] === $selectedRole && $_SERVER['REQUEST_METHOD'] !== 'POST' && empty($_GET['akses'])) {
    header('Location: ' . $accounts[$selectedRole]['home']);
    exit;
}

$error = '';
$info = '';
$success = '';
$openResetModal = false;

if ($selectedRole !== '') {
    $meta = staf_role_meta($selectedRole);
    $roleAcc = $accounts[$selectedRole];

    if (isset($_GET['akses'])) {
        if ($_GET['akses'] === 'wajib_login') {
            $info = 'Silakan masuk menggunakan Username, Kata Sandi, dan PIN Keamanan khusus ' . htmlspecialchars($meta['title']) . '.';
        } elseif ($_GET['akses'] === 'ditolak') {
            $currentNama = htmlspecialchars($_SESSION['staf_nama'] ?? 'Staf');
            $currentJabatan = htmlspecialchars($_SESSION['staf_jabatan'] ?? '');
            $error = "Akses ditolak! Anda saat ini masuk sebagai <strong>$currentNama ($currentJabatan)</strong> dan tidak memiliki hak akses ke <strong>" . htmlspecialchars($meta['title']) . "</strong>.";
        } elseif ($_GET['akses'] === 'logout') {
            $info = 'Anda telah keluar dari sesi ' . htmlspecialchars($meta['title']) . '.';
        }
    }

    // Handler Ubah Username, Kata Sandi & PIN Aktor secara real-time untuk Staf / Dokter / Admin
    if (isset($_POST['ubah_sandi_staf'])) {
        $verifikator  = (string)($_POST['ubah_verifikasi'] ?? '');
        $usernameBaru = trim((string)($_POST['ubah_username_baru'] ?? ''));
        $sandiBaru    = (string)($_POST['ubah_sandi_baru'] ?? '');
        $konfirmasi   = (string)($_POST['ubah_sandi_konfirmasi'] ?? '');
        $pinBaru      = trim((string)($_POST['ubah_pin_baru'] ?? ''));

        if ($usernameBaru !== '' && is_patient_account_attempt($koneksi, $usernameBaru)) {
            header('Location: login.php?akses=terdeteksi_pasien');
            exit;
        }

        if ($sandiBaru === '' && $pinBaru === '' && ($usernameBaru === '' || strtolower($usernameBaru) === strtolower($roleAcc['username']))) {
            $error = 'Isi minimal satu perubahan (Username baru, Kata Sandi baru, atau PIN Aktor baru).';
            $openResetModal = true;
        } elseif ($sandiBaru !== '' && $sandiBaru !== $konfirmasi) {
            $error = 'Konfirmasi kata sandi baru tidak cocok.';
            $openResetModal = true;
        } else {
            $resUbah = staf_update_credentials(
                $koneksi,
                $selectedRole,
                $usernameBaru,
                $sandiBaru,
                $pinBaru,
                $verifikator,
                false
            );
            if ($resUbah['ok']) {
                unset($_SESSION['staf_fail_count'], $_SESSION['staf_lock_until']);
                $success = $resUbah['message'];
                $accounts = staf_accounts($koneksi);
                $roleAcc = $accounts[$selectedRole];
            } else {
                $error = $resUbah['message'];
                $openResetModal = true;
            }
        }
    }

    // Handler Login Staf / Dokter / Admin
    if (isset($_POST['login_aktor'])) {
        $usernameInput = strtolower(trim($_POST['username'] ?? ''));
        $passwordInput = (string)($_POST['password'] ?? '');
        $pinInput      = trim((string)($_POST['pin_aktor'] ?? ''));

        // Anti-iseng: jika yang diinput adalah identitas pasien di DB (No. RM / NIK / No. HP / Nama Pasien)
        if (is_patient_account_attempt($koneksi, $usernameInput)) {
            $_SESSION['staf_fail_count'] = 0;
            header('Location: login.php?akses=terdeteksi_pasien');
            exit;
        }

        $authOk = false;
        $failReason = '';
        $acc = find_staf_by_username($accounts, $usernameInput);

        if (empty($usernameInput) || empty($passwordInput) || empty($pinInput)) {
            $failReason = 'Username, Kata Sandi, dan PIN Keamanan Aktor wajib diisi.';
        } elseif (!$acc) {
            $failReason = 'Username tidak terdaftar sebagai akun ' . htmlspecialchars($meta['title']) . '.';
        } elseif ($acc['role'] !== $selectedRole) {
            $failReason = 'Akun <strong>' . htmlspecialchars($acc['username']) . '</strong> bukan untuk peran <strong>' . htmlspecialchars($meta['title']) . '</strong>.';
        } elseif (!password_verify($passwordInput, $acc['password_hash'])) {
            $failReason = 'Kata Sandi salah.';
        } elseif (!password_verify($pinInput, $acc['pin_hash'])) {
            $failReason = 'PIN Keamanan Aktor tidak cocok.';
        } else {
            $authOk = true;
        }

        if ($authOk) {
            unset($_SESSION['staf_fail_count'], $_SESSION['staf_lock_until']);
            $_SESSION['staf_username'] = $acc['username'];
            $_SESSION['staf_role']     = $acc['role'];
            $_SESSION['staf_nama']     = $acc['nama'];
            $_SESSION['staf_jabatan']  = $acc['jabatan'];

            header('Location: ' . $acc['home']);
            exit;
        } else {
            $fails = (int)($_SESSION['staf_fail_count'] ?? 0) + 1;
            $_SESSION['staf_fail_count'] = $fails;

            if ($fails >= 3) {
                $_SESSION['staf_lock_until'] = time() + 60;
                $_SESSION['staf_fail_count'] = 0;
                header('Location: login.php?akses=dialihkan_pasien');
                exit;
            }

            $sisa = 3 - $fails;
            $error = $failReason . " Sisa percobaan: <strong>$sisa kali</strong> (jika gagal 3x, otomatis dialihkan ke halaman Pasien).";
        }
    }
}

$currentHome = isset($_SESSION['staf_role'], $accounts[$_SESSION['staf_role']])
    ? $accounts[$_SESSION['staf_role']]['home']
    : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>Portal Login Aktor - Praktek Mandiri drg. Azwari</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root { color-scheme: light; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, #eff6ff 0%, #f8fafc 55%, #f0fdfa 100%);
            color: #0f172a;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 18px;
        }
        .wrapper {
            width: 100%;
            max-width: 980px;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        .header-card {
            background: linear-gradient(135deg, #0077ff 0%, #0284c7 60%, #0d9488 100%);
            color: #ffffff;
            border-radius: 20px;
            padding: 24px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 14px;
            box-shadow: 0 14px 30px rgba(2, 132, 199, 0.18);
        }
        .brand { display: flex; align-items: center; gap: 14px; }
        .brand-icon {
            width: 48px; height: 48px;
            background: #ffffff; color: #0077ff;
            border-radius: 13px;
            display: flex; align-items: center; justify-content: center;
            font-size: 28px; font-weight: 800; flex-shrink: 0;
        }
        .brand h1 { font-size: 22px; font-weight: 800; line-height: 1.2; }
        .brand p { font-size: 12.5px; color: #e0f2fe; margin-top: 3px; }
        .pill-info {
            background: rgba(255, 255, 255, 0.18);
            border: 1px solid rgba(255, 255, 255, 0.35);
            padding: 7px 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        .choose-panel {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            padding: 28px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05);
        }
        .choose-head { text-align: center; margin-bottom: 24px; }
        .choose-head h2 { font-size: 22px; font-weight: 800; color: #0f172a; }
        .choose-head p { font-size: 13.5px; color: #64748b; margin-top: 6px; }

        .actors-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; }
        .actor-card {
            background: #f8fafc;
            border: 1.5px solid #e2e8f0;
            border-radius: 16px;
            padding: 22px 18px;
            text-decoration: none;
            color: inherit;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 10px;
            transition: all 0.18s ease;
        }
        .actor-card:hover {
            transform: translateY(-4px);
            background: #ffffff;
            border-color: #38bdf8;
            box-shadow: 0 12px 24px rgba(2, 132, 199, 0.12);
        }
        .actor-card.pasien-card {
            background: linear-gradient(180deg, #f0f9ff 0%, #ffffff 100%);
            border-color: #7dd3fc;
        }
        .actor-icon {
            width: 56px; height: 56px; border-radius: 16px;
            display: flex; align-items: center; justify-content: center;
            font-size: 28px; margin-bottom: 4px;
        }
        .actor-title { font-size: 16px; font-weight: 800; color: #0f172a; }
        .actor-desc { font-size: 12.5px; color: #64748b; line-height: 1.5; flex: 1; }
        .actor-btn { margin-top: 6px; font-size: 12.5px; font-weight: 800; padding: 8px 14px; border-radius: 999px; width: 100%; }

        .security-note {
            margin-top: 20px;
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 12.5px;
            color: #92400e;
            line-height: 1.5;
            text-align: center;
        }
        .tv-footer-link { text-align: center; margin-top: 14px; font-size: 12.5px; }
        .tv-footer-link a { color: #0d9488; font-weight: 700; text-decoration: none; }
        .tv-footer-link a:hover { text-decoration: underline; }

        .staff-card {
            background: #ffffff;
            border-radius: 22px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.1);
            overflow: hidden;
            display: grid;
            grid-template-columns: 0.9fr 1.15fr;
        }
        .side-role {
            padding: 36px 32px;
            color: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 20px;
        }
        .side-badge {
            display: inline-block;
            background: rgba(255, 255, 255, 0.2);
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 800;
            width: fit-content;
            margin-bottom: 12px;
        }
        .form-panel { padding: 34px 38px; background: #ffffff; color: #0f172a; }
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid #ef4444;
            padding: 11px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            margin-bottom: 16px;
            line-height: 1.5;
        }
        .alert-info {
            background: #eff6ff;
            color: #1e40af;
            border-left: 4px solid #3b82f6;
            padding: 11px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            margin-bottom: 16px;
            line-height: 1.5;
        }
        .alert-success {
            background: #dcfce7;
            color: #166534;
            border-left: 4px solid #22c55e;
            padding: 11px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            margin-bottom: 16px;
            line-height: 1.5;
        }
        .form-group { margin-bottom: 14px; }
        .form-group label {
            display: block;
            font-size: 12.5px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 6px;
        }
        .input-field {
            width: 100%;
            padding: 11px 14px;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            font-size: 14px;
            font-family: inherit;
            background: #ffffff;
            color: #0f172a;
        }
        .input-field::placeholder { color: #94a3b8; }
        .input-field:focus {
            outline: none;
            border-color: #0284c7;
            box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.12);
        }
        .options-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin: 6px 0 16px;
            font-size: 13px;
        }
        .checkbox-show {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            color: #334155;
            font-weight: 600;
            user-select: none;
        }
        .checkbox-show input[type="checkbox"] {
            width: 16px;
            height: 16px;
            accent-color: #0284c7;
            cursor: pointer;
        }
        .link-ubah { color: #0284c7; font-weight: 700; text-decoration: none; cursor: pointer; }
        .link-ubah:hover { text-decoration: underline; }
        .btn-submit {
            width: 100%;
            border: none;
            color: #ffffff;
            padding: 13px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
            margin-top: 4px;
        }
        .bottom-links {
            margin-top: 18px;
            padding-top: 14px;
            border-top: 1px solid #f1f5f9;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            font-size: 12.5px;
        }
        .bottom-links a { color: #0284c7; font-weight: 700; text-decoration: none; }
        .bottom-links a:hover { text-decoration: underline; }

        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.65);
            z-index: 999;
            align-items: center;
            justify-content: center;
            padding: 16px;
            backdrop-filter: blur(4px);
        }
        .modal-card {
            background: #ffffff;
            color: #0f172a;
            border-radius: 18px;
            max-width: 480px;
            width: 100%;
            padding: 26px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            position: relative;
            max-height: 92vh;
            overflow-y: auto;
        }
        .modal-close {
            position: absolute;
            top: 16px;
            right: 16px;
            background: #f1f5f9;
            color: #475569;
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            font-size: 18px;
            cursor: pointer;
        }

        @media (max-width: 900px) {
            .actors-grid { grid-template-columns: repeat(2, 1fr); }
            .staff-card { grid-template-columns: 1fr; }
        }
        @media (max-width: 560px) {
            .actors-grid { grid-template-columns: 1fr; }
            .form-panel { padding: 24px 20px; }
        }
    </style>
</head>
<body>
<div class="wrapper">
    <header class="header-card">
        <div class="brand">
            <div class="brand-icon">+</div>
            <div>
                <h1>Praktek Mandiri drg. Azwari</h1>
                <p>Sistem Pelayanan Klinik &amp; Pembatasan Hak Akses Per Aktor</p>
            </div>
        </div>
        <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
            <button type="button" onclick="if (window.history.length > 1 && document.referrer && document.referrer !== window.location.href) { window.history.back(); } else { window.location.href='login.php'; }" style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.45); color:#ffffff; padding: 7px 14px; border-radius: 999px; font-size: 12px; font-weight: 700; cursor: pointer;">← Kembali</button>
            <div class="pill-info">4 Aktor Terintegrasi</div>
        </div>
    </header>

    <?php if ($selectedRole === ''): ?>
        <main class="choose-panel">
            <div class="choose-head">
                <h2>Pilih Peran Anda Untuk Masuk</h2>
                <p>Silakan pilih salah satu dari 4 peran di bawah ini sesuai dengan tugas dan hak akses Anda.</p>
            </div>

            <?php if (isset($_SESSION['id_pasien'])): ?>
                <div class="alert-info">
                    Anda sedang login sebagai Pasien: <strong><?php echo htmlspecialchars($_SESSION['nama_lengkap'] ?? 'Pasien'); ?></strong>.
                    <a href="dashboard_pasien.php" style="font-weight:800; color:#1e40af; margin-left:6px;">Buka Dashboard Pasien →</a>
                </div>
            <?php endif; ?>

            <div class="actors-grid">
                <a href="login.php" class="actor-card pasien-card">
                    <div class="actor-icon" style="background:#e0f2fe;">👤</div>
                    <div class="actor-title">Pasien</div>
                    <div class="actor-desc">Masuk ke Portal Pasien Mandiri, daftar pasien baru, cek kartu digital &amp; riwayat berobat.</div>
                    <span class="actor-btn" style="background:#0077ff; color:#ffffff;">Masuk sebagai Pasien →</span>
                </a>

                <a href="login_utama.php?role=petugas" class="actor-card">
                    <div class="actor-icon" style="background:#eff6ff;">📋</div>
                    <div class="actor-title">Petugas Pendaftaran Loket</div>
                    <div class="actor-desc">Mendaftarkan pasien datang langsung, kelola loket, dan memanggil nomor antrean.</div>
                    <span class="actor-btn" style="background:#e0f2fe; color:#0369a1;">Login Petugas →</span>
                </a>

                <a href="login_utama.php?role=dokter" class="actor-card">
                    <div class="actor-icon" style="background:#ccfbf1;">🩺</div>
                    <div class="actor-title">Dokter</div>
                    <div class="actor-desc">Akses khusus Ruang Dokter (drg. Azwari) untuk pemeriksaan &amp; rekam medis pasien.</div>
                    <span class="actor-btn" style="background:#ccfbf1; color:#0f766e;">Login Dokter →</span>
                </a>

                <a href="login_utama.php?role=admin" class="actor-card">
                    <div class="actor-icon" style="background:#dbeafe;">🛡️</div>
                    <div class="actor-title">Admin</div>
                    <div class="actor-desc">Memantau Dashboard Admin, statistik kunjungan, rekapitulasi, serta ekspor laporan.</div>
                    <span class="actor-btn" style="background:#dbeafe; color:#1d4ed8;">Login Admin →</span>
                </a>
            </div>

            <div class="security-note">
                🔒 <strong>Keamanan Hak Akses:</strong> Halaman <strong>Dokter</strong>, <strong>Petugas Loket</strong>, dan <strong>Admin</strong> dilindungi kata sandi &amp; PIN khusus. Pasien hanya dapat mengakses Portal Pasien Mandiri; percobaan masuk menggunakan akun pasien atau tebakan salah akan otomatis dikembalikan ke halaman Pasien.
            </div>

            <div class="tv-footer-link">
                <a href="monitor_antrean.php" target="_blank">📺 Buka Layar Monitor Antrean TV Ruang Tunggu (Publik) ↗</a>
            </div>
        </main>

    <?php else: ?>
        <main class="staff-card">
            <div class="side-role" style="background: linear-gradient(145deg, <?php echo $meta['accent']; ?> 0%, <?php echo $meta['accent_dark']; ?> 100%);">
                <div>
                    <span class="side-badge"><?php echo htmlspecialchars($meta['badge']); ?></span>
                    <div style="font-size:42px; margin-bottom:10px;"><?php echo $meta['icon']; ?></div>
                    <h2 style="font-size:24px; font-weight:800; line-height:1.25; margin-bottom:10px;"><?php echo htmlspecialchars($meta['title']); ?></h2>
                    <p style="font-size:13.5px; line-height:1.6; opacity:0.94;"><?php echo htmlspecialchars($meta['subtitle']); ?></p>
                </div>
                <div style="font-size:12px; opacity:0.85; line-height:1.5;">
                    Jika Anda adalah <strong>Pasien</strong>, jangan login di sini. Gunakan tombol kembali untuk masuk lewat halaman <strong>Pasien</strong>.
                </div>
            </div>

            <div class="form-panel">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:12px; flex-wrap:wrap;">
                    <a href="login_utama.php" style="display:inline-flex; align-items:center; gap:6px; background:#f1f5f9; color:#334155; padding:6px 12px; border-radius:8px; font-size:12px; font-weight:700; text-decoration:none; border:1px solid #e2e8f0;">← Kembali ke Pilih 4 Aktor</a>
                </div>
                <h2 style="font-size:21px; font-weight:800; margin-bottom:4px;">Verifikasi Identitas <?php echo htmlspecialchars($meta['title']); ?></h2>
                <p style="font-size:13px; color:#64748b; margin-bottom:18px;">Masukkan Username, Kata Sandi, dan PIN Keamanan Aktor.</p>

                <?php if (!empty($error)): ?>
                    <div class="alert-error">
                        <?php echo $error; ?>
                        <?php if ($currentHome): ?>
                            <div style="margin-top:8px;">
                                <a href="<?php echo htmlspecialchars($currentHome); ?>" style="color:#991b1b; font-weight:800; text-decoration:underline;">← Kembali ke Halaman Saya</a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="alert-success">✅ <?php echo $success; ?></div>
                <?php endif; ?>

                <?php if (!empty($info)): ?>
                    <div class="alert-info"><?php echo $info; ?></div>
                <?php endif; ?>

                <form action="login_utama.php?role=<?php echo urlencode($selectedRole); ?>" method="POST">
                    <input type="hidden" name="role" value="<?php echo htmlspecialchars($selectedRole); ?>">

                    <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" class="input-field" placeholder="Masukkan username <?php echo htmlspecialchars($selectedRole); ?>" value="<?php echo isset($_POST['ubah_username_baru']) && !empty($success) ? htmlspecialchars($_POST['ubah_username_baru']) : ''; ?>" required autocomplete="username">
                    </div>

                    <div class="form-group">
                        <label for="staffPassword">Kata Sandi</label>
                        <input type="password" id="staffPassword" name="password" class="input-field" placeholder="Masukkan kata sandi" required autocomplete="current-password">
                    </div>

                    <div class="form-group">
                        <label for="staffPin">PIN Keamanan Aktor (4–6 Karakter)</label>
                        <input type="password" id="staffPin" name="pin_aktor" maxlength="6" class="input-field" placeholder="Masukkan PIN khusus <?php echo htmlspecialchars($selectedRole); ?>" required>
                    </div>

                    <div class="options-row">
                        <label class="checkbox-show">
                            <input type="checkbox" id="chkShowStaffPwd" onchange="toggleStaffPasswords(this.checked)">
                            Tampilkan Kata Sandi &amp; PIN
                        </label>
                        <a href="#" class="link-ubah" onclick="openModalUbahStaf(); return false;">Ubah Username / Sandi / PIN?</a>
                    </div>

                    <button type="submit" name="login_aktor" class="btn-submit" style="background: <?php echo $meta['accent']; ?>;">
                        Masuk ke <?php echo htmlspecialchars($meta['title']); ?> →
                    </button>
                </form>

                <div class="bottom-links">
                    <a href="login_utama.php">← Ganti Pilihan 4 Aktor</a>
                    <a href="login.php">Saya Pasien (Portal Pasien) →</a>
                </div>
            </div>
        </main>

        <!-- MODAL UBAH USERNAME, KATA SANDI & PIN AKTOR -->
        <div class="modal-overlay" id="modalUbahSandiStaf" style="display: <?php echo $openResetModal ? 'flex' : 'none'; ?>;">
            <div class="modal-card">
                <button type="button" class="modal-close" onclick="closeModalUbahStaf()">&times;</button>
                <h3 style="font-size:18px; font-weight:800; margin-bottom:6px;">🔐 Ubah Username, Sandi &amp; PIN Aktor</h3>
                <p style="font-size:12.5px; color:#64748b; margin-bottom:16px;">Untuk <strong><?php echo htmlspecialchars($meta['title']); ?></strong>. Perubahan langsung aktif secara real-time di database.</p>

                <form action="login_utama.php?role=<?php echo urlencode($selectedRole); ?>" method="POST">
                    <input type="hidden" name="role" value="<?php echo htmlspecialchars($selectedRole); ?>">

                    <div class="form-group">
                        <label>Verifikasi (PIN Aktor Saat Ini atau Kata Sandi Lama)</label>
                        <input type="password" id="ubahVerifikasi" name="ubah_verifikasi" class="input-field" placeholder="Masukkan PIN saat ini atau kata sandi lama" required>
                    </div>

                    <div class="form-group">
                        <label>Username Baru (Ubah atau biarkan tetap)</label>
                        <input type="text" name="ubah_username_baru" class="input-field" value="<?php echo htmlspecialchars($roleAcc['username']); ?>" required minlength="3">
                    </div>

                    <div class="form-group">
                        <label>Kata Sandi Baru (Kosongkan jika tetap)</label>
                        <input type="password" id="ubahSandiBaru" name="ubah_sandi_baru" class="input-field" placeholder="Minimal 4 karakter" minlength="4">
                    </div>

                    <div class="form-group">
                        <label>Konfirmasi Kata Sandi Baru</label>
                        <input type="password" id="ubahSandiKonf" name="ubah_sandi_konfirmasi" class="input-field" placeholder="Ulangi kata sandi baru" minlength="4">
                    </div>

                    <div class="form-group">
                        <label>PIN Keamanan Aktor Baru (4–6 Karakter, kosongkan jika tetap)</label>
                        <input type="password" id="ubahPinBaru" name="ubah_pin_baru" maxlength="6" class="input-field" placeholder="Contoh: 8899">
                    </div>

                    <div class="options-row" style="margin-top:4px;">
                        <label class="checkbox-show">
                            <input type="checkbox" id="chkShowStaffResetPwd" onchange="toggleStaffResetPasswords(this.checked)">
                            Tampilkan Semua Sandi &amp; PIN
                        </label>
                    </div>

                    <button type="submit" name="ubah_sandi_staf" class="btn-submit" style="background: <?php echo $meta['accent']; ?>;">
                        Simpan Perubahan Secara Real-Time
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    function toggleStaffPasswords(show) {
        const type = show ? 'text' : 'password';
        const pwd = document.getElementById('staffPassword');
        const pin = document.getElementById('staffPin');
        if (pwd) pwd.type = type;
        if (pin) pin.type = type;
    }

    function toggleStaffResetPasswords(show) {
        const type = show ? 'text' : 'password';
        ['ubahVerifikasi', 'ubahSandiBaru', 'ubahSandiKonf', 'ubahPinBaru'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) el.type = type;
        });
    }

    function openModalUbahStaf() {
        document.getElementById('modalUbahSandiStaf').style.display = 'flex';
    }

    function closeModalUbahStaf() {
        document.getElementById('modalUbahSandiStaf').style.display = 'none';
    }
</script>
</body>
</html>
