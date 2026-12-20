<?php
include 'auth_staf.php';
require_staf_role(['dokter', 'petugas', 'admin'], $_SESSION['staf_role'] ?? 'petugas');
include 'koneksi.php';

$role = $_SESSION['staf_role'];
$meta = staf_role_meta($role);
$accounts = staf_accounts($koneksi);
$acc = $accounts[$role];

$error = '';
$success = '';

if (isset($_POST['simpan_kredensial'])) {
    $newUsername = trim((string)($_POST['new_username'] ?? ''));
    $newNama     = trim((string)($_POST['new_nama'] ?? ''));
    $newPwd      = (string)($_POST['new_password'] ?? '');
    $confPwd     = (string)($_POST['confirm_password'] ?? '');
    $newPin      = trim((string)($_POST['new_pin'] ?? ''));

    if ($newPwd !== '' && $newPwd !== $confPwd) {
        $error = 'Konfirmasi kata sandi baru tidak cocok.';
    } else {
        $res = staf_update_credentials($koneksi, $role, $newUsername, $newPwd, $newPin, '', true, $newNama);
        if ($res['ok']) {
            $success = $res['message'];
            $accounts = staf_accounts($koneksi);
            $acc = $accounts[$role];
        } else {
            $error = $res['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>Pengaturan Akun <?php echo htmlspecialchars($meta['badge']); ?> - Praktek Mandiri drg. Azwari</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            background: #ffffff;
            width: 100%;
            max-width: 520px;
            border-radius: 18px;
            padding: 28px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.08);
            border-top: 5px solid <?php echo $meta['accent']; ?>;
        }
        .badge {
            display: inline-block;
            background: <?php echo $meta['accent_bg']; ?>;
            color: <?php echo $meta['accent_dark']; ?>;
            font-size: 11.5px;
            font-weight: 800;
            padding: 4px 12px;
            border-radius: 999px;
            margin-bottom: 10px;
        }
        h1 { font-size: 20px; font-weight: 800; margin-bottom: 4px; }
        .sub { font-size: 13px; color: #64748b; margin-bottom: 18px; }
        .form-group { margin-bottom: 14px; }
        label { display: block; font-size: 12.5px; font-weight: 700; margin-bottom: 6px; color: #1e293b; }
        input[type="text"], input[type="password"] {
            width: 100%;
            padding: 11px 14px;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            font-size: 14px;
            background: #ffffff;
            color: #0f172a;
            font-family: inherit;
        }
        .checkbox-show {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 600;
            color: #334155;
            margin: 4px 0 16px;
            cursor: pointer;
        }
        .btn-save {
            width: 100%;
            background: <?php echo $meta['accent']; ?>;
            color: #ffffff;
            border: none;
            padding: 13px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
        }
        .alert-error {
            background: #fee2e2; color: #991b1b; border-left: 4px solid #ef4444;
            padding: 11px 14px; border-radius: 8px; font-size: 13px; margin-bottom: 14px;
        }
        .alert-success {
            background: #dcfce7; color: #166534; border-left: 4px solid #22c55e;
            padding: 11px 14px; border-radius: 8px; font-size: 13px; margin-bottom: 14px;
        }
        .back-row {
            margin-top: 16px;
            display: flex;
            justify-content: space-between;
            font-size: 13px;
        }
        .back-row a { color: #0284c7; font-weight: 700; text-decoration: none; }
    </style>
</head>
<body>
    <div class="card">
        <span class="badge"><?php echo $meta['icon'] . ' ' . htmlspecialchars($meta['badge']); ?></span>
        <h1>Pengaturan Username, Sandi &amp; PIN</h1>
        <p class="sub">Ubah kredensial akun <strong><?php echo htmlspecialchars($meta['title']); ?></strong> kapan saja secara real-time.</p>

        <?php if ($error !== ''): ?>
            <div class="alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        <?php if ($success !== ''): ?>
            <div class="alert-success">✅ <?php echo $success; ?></div>
        <?php endif; ?>

        <form method="POST" action="pengaturan_akun_staf.php">
            <div class="form-group">
                <label>Nama Tampil</label>
                <input type="text" name="new_nama" value="<?php echo htmlspecialchars($acc['nama']); ?>" required>
            </div>
            <div class="form-group">
                <label>Username Login</label>
                <input type="text" name="new_username" value="<?php echo htmlspecialchars($acc['username']); ?>" required minlength="3">
            </div>
            <div class="form-group">
                <label>Kata Sandi Baru (Kosongkan jika tidak ingin mengganti)</label>
                <input type="password" id="ownPwd" name="new_password" placeholder="Minimal 4 karakter" minlength="4">
            </div>
            <div class="form-group">
                <label>Konfirmasi Kata Sandi Baru</label>
                <input type="password" id="ownConf" name="confirm_password" placeholder="Ulangi kata sandi baru" minlength="4">
            </div>
            <div class="form-group">
                <label>PIN Keamanan Aktor Baru (4–6 Karakter, kosongkan jika tetap)</label>
                <input type="password" id="ownPin" name="new_pin" maxlength="6" placeholder="Contoh: 1234">
            </div>

            <label class="checkbox-show">
                <input type="checkbox" onchange="['ownPwd','ownConf','ownPin'].forEach(id => document.getElementById(id).type = this.checked ? 'text' : 'password');">
                Tampilkan Kata Sandi &amp; PIN
            </label>

            <button type="submit" name="simpan_kredensial" class="btn-save">💾 Simpan Perubahan Secara Real-Time</button>
        </form>

        <div class="back-row">
            <a href="<?php echo htmlspecialchars($acc['home']); ?>">← Kembali ke Halaman Saya</a>
            <a href="logout_staf.php?role=<?php echo urlencode($role); ?>" style="color:#dc2626;">Keluar (Logout)</a>
        </div>
    </div>
</body>
</html>
