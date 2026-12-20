<?php
// Mengarahkan semua akses login_staf.php ke gerbang login 4 aktor (login_utama.php)
$qs = $_SERVER['QUERY_STRING'] ?? '';
header('Location: login_utama.php' . ($qs !== '' ? '?' . $qs : ''));
exit;
