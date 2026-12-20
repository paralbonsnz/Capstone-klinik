<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Konfigurasi default akun & hak akses (Role / POV) untuk Staf & Dokter.
 * Disimpan per `role` di tabel `staf_akun` sehingga username, password, dan PIN
 * dapat diubah kapan saja secara real-time.
 */
function default_staf_accounts(): array
{
    return [
        'dokter' => [
            'role'          => 'dokter',
            'username'      => 'dokter',
            'nama'          => 'drg. Azwari',
            'jabatan'       => 'Dokter Pemeriksa',
            'home'          => 'dokter.php',
            'allowed_pages' => ['dokter.php', 'laporan.php', 'pengaturan_akun_staf.php'],
            'password_hash' => '$2y$10$/pgjmyFu0U3KYE/0clEayuutZ.jzdWhONQrih1/Duka.WYOCnX2Za',
            'pin_hash'      => '$2y$10$Hjl8.7VNEKG2SDYPn9ht/uXPzZmiJbakbZQxFPSxDi9N6V6RJRDyK',
        ],
        'petugas' => [
            'role'          => 'petugas',
            'username'      => 'petugas',
            'nama'          => 'Petugas Loket',
            'jabatan'       => 'Petugas Pendaftaran Loket',
            'home'          => 'index.php',
            'allowed_pages' => ['index.php', 'pengumuman_antrean.php', 'pengaturan_akun_staf.php'],
            'password_hash' => '$2y$10$t20jzR5fOpSwYpzEAcW2xumKxovNNNWFrCzLTqa7A7gTx7c30u3a2',
            'pin_hash'      => '$2y$10$sekVYDOhXbS3KndIJldH.eY29/KcESkcEunhbuRwBneGYOMKZnZ5i',
        ],
        'admin' => [
            'role'          => 'admin',
            'username'      => 'admin',
            'nama'          => 'Administrator Klinik',
            'jabatan'       => 'Admin & Pelaporan',
            'home'          => 'dashboard_admin.php',
            'allowed_pages' => ['dashboard_admin.php', 'pengumuman_antrean.php', 'rekapitulasi_antrean.php', 'laporan.php', 'index.php', 'pengaturan_akun_staf.php'],
            'password_hash' => '$2y$10$Wu.QNCsmdO9gr/Duv48un.Y/wE1CXTb0R/XECGAt2IH.8MrI7qam2',
            'pin_hash'      => '$2y$10$7YlRJkvgjAuvFczQmRwqHui9XRrevJy97uYmGUyej/c6eLG.MOSVq',
        ],
    ];
}

function ensure_staf_accounts_table($koneksi): void
{
    if (!$koneksi) {
        return;
    }

    // Buat tabel dengan `role` sebagai PRIMARY KEY agar `username` bebas diganti kapan saja
    $resCheck = @mysqli_query($koneksi, "SHOW TABLES LIKE 'staf_akun'");
    if ($resCheck && mysqli_num_rows($resCheck) === 0) {
        $sqlCreate = "CREATE TABLE IF NOT EXISTS staf_akun (
            role VARCHAR(20) NOT NULL PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            nama VARCHAR(100) NOT NULL,
            jabatan VARCHAR(100) NOT NULL,
            home VARCHAR(100) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            pin_hash VARCHAR(255) NOT NULL,
            diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
        @mysqli_query($koneksi, $sqlCreate);
    } else {
        // Migrasi aman jika versi sebelumnya memakai `username` sebagai PRIMARY KEY
        $pkRes = @mysqli_query($koneksi, "SHOW KEYS FROM staf_akun WHERE Key_name = 'PRIMARY'");
        $pkRow = $pkRes ? mysqli_fetch_assoc($pkRes) : null;
        if ($pkRow && ($pkRow['Column_name'] ?? '') === 'username') {
            @mysqli_query($koneksi, "ALTER TABLE staf_akun DROP PRIMARY KEY, ADD PRIMARY KEY (role), ADD UNIQUE KEY uniq_staf_username (username)");
        }
    }

    // Seed masing-masing role hanya jika role tersebut belum ada di tabel
    foreach (default_staf_accounts() as $role => $acc) {
        $stmtChk = @mysqli_prepare($koneksi, "SELECT role FROM staf_akun WHERE role = ? LIMIT 1");
        $exists = false;
        if ($stmtChk) {
            mysqli_stmt_bind_param($stmtChk, 's', $role);
            mysqli_stmt_execute($stmtChk);
            $r = mysqli_stmt_get_result($stmtChk);
            $exists = ($r && mysqli_num_rows($r) > 0);
            mysqli_stmt_close($stmtChk);
        }
        if (!$exists) {
            $stmtIns = @mysqli_prepare(
                $koneksi,
                "INSERT INTO staf_akun (role, username, nama, jabatan, home, password_hash, pin_hash) VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stmtIns) {
                mysqli_stmt_bind_param(
                    $stmtIns,
                    'sssssss',
                    $acc['role'],
                    $acc['username'],
                    $acc['nama'],
                    $acc['jabatan'],
                    $acc['home'],
                    $acc['password_hash'],
                    $acc['pin_hash']
                );
                @mysqli_stmt_execute($stmtIns);
                mysqli_stmt_close($stmtIns);
            }
        }
    }
}

/**
 * Mengembalikan daftar akun staf terbaru dari DB yang diindeks berdasarkan `role` (`dokter`, `petugas`, `admin`).
 */
function staf_accounts($koneksi = null): array
{
    $defaults = default_staf_accounts();
    $accounts = $defaults;

    if ($koneksi) {
        ensure_staf_accounts_table($koneksi);
        $res = @mysqli_query($koneksi, "SELECT role, username, nama, jabatan, home, password_hash, pin_hash FROM staf_akun");
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $r = $row['role'];
                $allowed = $defaults[$r]['allowed_pages'] ?? [$row['home']];
                $accounts[$r] = [
                    'role'          => $r,
                    'username'      => $row['username'],
                    'nama'          => $row['nama'],
                    'jabatan'       => $row['jabatan'],
                    'home'          => $row['home'],
                    'allowed_pages' => $allowed,
                    'password_hash' => $row['password_hash'],
                    'pin_hash'      => $row['pin_hash'],
                ];
            }
        }
    }
    return $accounts;
}

function find_staf_by_username(array $accounts, string $username): ?array
{
    $needle = strtolower(trim($username));
    foreach ($accounts as $acc) {
        if (strtolower($acc['username']) === $needle) {
            return $acc;
        }
    }
    return null;
}

/**
 * Mengubah Username, Nama Tampil, Kata Sandi, dan/atau PIN Aktor secara real-time ke MySQL.
 */
function staf_update_credentials(
    $koneksi,
    string $role,
    string $newUsername,
    string $newPassword,
    string $newPin,
    string $verifierInput = '',
    bool $alreadyAuthenticatedOwner = false,
    string $newNama = ''
): array {
    if (!$koneksi) {
        return ['ok' => false, 'message' => 'Koneksi database tidak tersedia.'];
    }

    $accounts = staf_accounts($koneksi);
    if (!isset($accounts[$role])) {
        return ['ok' => false, 'message' => 'Peran aktor tidak valid.'];
    }
    $currentAcc = $accounts[$role];

    if (!$alreadyAuthenticatedOwner) {
        $verified = password_verify($verifierInput, $currentAcc['password_hash'])
            || password_verify(trim($verifierInput), $currentAcc['pin_hash']);
        if (!$verified) {
            return ['ok' => false, 'message' => 'Verifikasi gagal: Kata Sandi lama atau PIN Aktor saat ini tidak cocok.'];
        }
    }

    $cleanUsername = strtolower(trim($newUsername));
    if ($cleanUsername === '') {
        $cleanUsername = $currentAcc['username'];
    }
    if (strlen($cleanUsername) < 3) {
        return ['ok' => false, 'message' => 'Username minimal 3 karakter.'];
    }
    if (is_patient_account_attempt($koneksi, $cleanUsername)) {
        return ['ok' => false, 'message' => 'Username tidak boleh menggunakan identitas akun Pasien.'];
    }

    foreach ($accounts as $otherRole => $otherAcc) {
        if ($otherRole !== $role && strtolower($otherAcc['username']) === $cleanUsername) {
            return ['ok' => false, 'message' => "Username '$cleanUsername' sudah dipakai oleh peran " . htmlspecialchars($otherAcc['jabatan']) . '.'];
        }
    }

    $pwdHash = $currentAcc['password_hash'];
    if ($newPassword !== '') {
        if (strlen($newPassword) < 4) {
            return ['ok' => false, 'message' => 'Kata sandi baru minimal 4 karakter.'];
        }
        $pwdHash = password_hash($newPassword, PASSWORD_BCRYPT);
    }

    $pinHash = $currentAcc['pin_hash'];
    $cleanPin = trim($newPin);
    if ($cleanPin !== '') {
        if (strlen($cleanPin) < 4 || strlen($cleanPin) > 6) {
            return ['ok' => false, 'message' => 'PIN Keamanan Aktor harus terdiri dari 4 sampai 6 karakter/angka.'];
        }
        $pinHash = password_hash($cleanPin, PASSWORD_BCRYPT);
    }

    $namaFix = trim($newNama) !== '' ? trim($newNama) : $currentAcc['nama'];

    $stmt = mysqli_prepare(
        $koneksi,
        "UPDATE staf_akun SET username = ?, nama = ?, password_hash = ?, pin_hash = ? WHERE role = ?"
    );
    if (!$stmt) {
        return ['ok' => false, 'message' => 'Gagal menyiapkan pembaruan kredensial: ' . mysqli_error($koneksi)];
    }
    mysqli_stmt_bind_param($stmt, 'sssss', $cleanUsername, $namaFix, $pwdHash, $pinHash, $role);
    $exec = mysqli_stmt_execute($stmt);
    $err  = mysqli_error($koneksi);
    mysqli_stmt_close($stmt);

    if (!$exec) {
        return ['ok' => false, 'message' => 'Gagal menyimpan kredensial baru: ' . $err];
    }

    if (isset($_SESSION['staf_role']) && $_SESSION['staf_role'] === $role) {
        $_SESSION['staf_username'] = $cleanUsername;
        $_SESSION['staf_nama']     = $namaFix;
    }

    return [
        'ok'       => true,
        'username' => $cleanUsername,
        'nama'     => $namaFix,
        'message'  => "Kredensial {$currentAcc['jabatan']} berhasil diperbarui secara real-time (Username: $cleanUsername). Langsung siap digunakan!",
    ];
}

function staf_role_meta(string $role): array
{
    $meta = [
        'dokter' => [
            'title'       => 'Dokter (Ruang Dokter)',
            'subtitle'    => 'Khusus drg. Azwari untuk pemeriksaan pasien, diagnosa, dan pengisian rekam medis.',
            'badge'       => 'POV Dokter',
            'icon'        => '🩺',
            'accent'      => '#0d9488',
            'accent_dark' => '#0f766e',
            'accent_bg'   => '#ccfbf1',
            'home'        => 'dokter.php',
        ],
        'petugas' => [
            'title'       => 'Petugas Pendaftaran Loket',
            'subtitle'    => 'Khusus petugas loket untuk pendaftaran pasien datang langsung dan kontrol panggilan antrean.',
            'badge'       => 'POV Petugas Loket',
            'icon'        => '📋',
            'accent'      => '#0284c7',
            'accent_dark' => '#0369a1',
            'accent_bg'   => '#e0f2fe',
            'home'        => 'index.php',
        ],
        'admin' => [
            'title'       => 'Admin Klinik',
            'subtitle'    => 'Khusus admin untuk memantau dashboard statistik, rekapitulasi, dan ekspor laporan.',
            'badge'       => 'POV Admin',
            'icon'        => '🛡️',
            'accent'      => '#2563eb',
            'accent_dark' => '#1d4ed8',
            'accent_bg'   => '#dbeafe',
            'home'        => 'dashboard_admin.php',
        ],
    ];

    return $meta[$role] ?? $meta['petugas'];
}

function get_app_base_path(): string
{
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $base = rtrim($dir, '/') . '/';
    return $base === '//' ? '/' : $base;
}

/**
 * Mengunci sesi pasien: jika sudah login sebagai pasien, tidak boleh iseng membuka halaman staf/dokter/admin.
 */
function guard_patient_cannot_switch_to_staff(): void
{
    if (isset($_SESSION['id_pasien']) && empty($_SESSION['staf_role'])) {
        $base = get_app_base_path();
        header('Location: ' . $base . 'dashboard_pasien.php?peringatan=akses_terbatas');
        exit;
    }
}

/**
 * Cek apakah input username di form staf sebenarnya adalah identitas akun Pasien (No. RM / NIK / No. HP / Nama).
 */
function is_patient_account_attempt($koneksi, string $identifier): bool
{
    if (!$koneksi || trim($identifier) === '' || trim($identifier) === '-') {
        return false;
    }
    $clean = trim($identifier);
    $stmt = @mysqli_prepare(
        $koneksi,
        "SELECT id_pasien FROM pasien WHERE no_rm = ? OR nik = ? OR no_hp = ? OR LOWER(nama_lengkap) = LOWER(?) LIMIT 1"
    );
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'ssss', $clean, $clean, $clean, $clean);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $found = ($res && mysqli_num_rows($res) > 0);
    mysqli_stmt_close($stmt);
    return $found;
}

function require_staf_role(array $allowedRoles, string $targetRole = 'petugas'): void
{
    $base = get_app_base_path();

    guard_patient_cannot_switch_to_staff();

    if (empty($_SESSION['staf_role'])) {
        header('Location: ' . $base . 'login_utama.php?role=' . urlencode($targetRole) . '&akses=wajib_login');
        exit;
    }

    if (!in_array($_SESSION['staf_role'], $allowedRoles, true)) {
        header('Location: ' . $base . 'login_utama.php?role=' . urlencode($targetRole) . '&akses=ditolak');
        exit;
    }
}
