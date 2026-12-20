<?php

namespace Tests\Browser;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Tests\Browser\Support\BasePortalTestCase;

class LoginPasienNegativeTest extends BasePortalTestCase
{
    public function testLoginPasienDenganKredensialTidakValid(): void
    {
        $this->tcId = 'TC-KLK-006';
        $this->modul = 'Login Pasien (Negative Case)';
        $this->pic = 'Nayla';
        $this->skenario = 'Menguji penolakan login ketika pasien memasukkan identitas tidak terdaftar dan kombinasi tanggal lahir/kata sandi yang salah.';
        $this->precondition = 'Berada di halaman login.php tanpa sesi login aktif.';
        $this->plannedSteps = [
            'Buka halaman login.php.',
            'Uji A: Masukkan No. HP yang tidak ada di database (089999998888) dan klik Masuk.',
            'Verifikasi muncul pesan error Data pasien tidak ditemukan dan tetap di login.php.',
            'Uji B: Masukkan No. HP pasien uji valid dengan Tanggal Lahir dan Kata Sandi yang salah, lalu klik Masuk.',
            'Verifikasi muncul pesan error Kata Sandi atau Tanggal Lahir tidak cocok! dan tetap di login.php.',
        ];
        $this->expectedResult = 'Sistem menolak kedua percobaan login tidak valid, menampilkan alert error (.alert-error), dan tidak mengarahkan browser ke dashboard_pasien.php.';
        $this->catatan = 'Negative Case';

        $fixture = $this->createTestPatientFixture();
        $invalidIdentifier = '089999998888';
        $wrongDate = '2001-01-01';
        $wrongPassword = '99999999';

        $this->inputData = [
            'uji_A_identifier_tidak_ada' => $invalidIdentifier,
            'uji_B_identifier_valid'     => $fixture['no_hp'],
            'uji_B_tgl_salah'            => $wrongDate,
            'uji_B_password_salah'       => $wrongPassword,
        ];

        $this->addStep('Uji A: Login menggunakan No. HP yang tidak terdaftar (' . $invalidIdentifier . ')');
        $this->loginViaBrowser($invalidIdentifier, $wrongDate, $wrongPassword);
        $errA = $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert-error'))
        );
        $msgA = trim($errA->getText());
        $this->assertStringContainsString('tidak ditemukan', $msgA);
        $this->assertStringContainsString('login.php', $this->driver->getCurrentURL());

        $this->addStep('Uji B: Login menggunakan No. HP valid dengan Tanggal Lahir dan Kata Sandi salah');
        $this->loginViaBrowser($fixture['no_hp'], $wrongDate, $wrongPassword);
        $errB = $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert-error'))
        );
        $msgB = trim($errB->getText());
        $this->assertStringContainsString('Kata Sandi atau Tanggal Lahir tidak cocok!', $msgB);
        $this->assertStringContainsString('login.php', $this->driver->getCurrentURL());
        $this->visualPause(400);

        $shot = $this->captureScreenshot('TC-KLK-006_passed.png');
        $this->recordOutcome(
            'PASSED',
            "Sistem menolak kedua percobaan login invalid dengan pesan error: (A) '$msgA' dan (B) '$msgB', serta tetap berada di login.php.",
            'Pengujian negative case berhasil karena validasi login menolak akun tidak terdaftar maupun kredensial tanggal lahir/kata sandi yang salah.',
            $shot
        );
    }
}
