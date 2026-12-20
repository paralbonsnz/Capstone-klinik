<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$role = $_GET['role'] ?? ($_SESSION['staf_role'] ?? '');
$validRoles = ['dokter', 'petugas', 'admin'];
unset($_SESSION['staf_username'], $_SESSION['staf_role'], $_SESSION['staf_nama'], $_SESSION['staf_jabatan']);

if (in_array($role, $validRoles, true)) {
    header('Location: login_utama.php?role=' . urlencode($role) . '&akses=logout');
} else {
    header('Location: login_utama.php');
}
exit;
