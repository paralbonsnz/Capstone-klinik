<?php

namespace Tests\Browser;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Tests\Browser\Support\BasePortalTestCase;

class LogoutPasienTest extends BasePortalTestCase
{
    public function testLogoutMengakhiriSesiPasien(): void
    {
        $this->tcId = 'TC-KLK-005';
        $this->modul = 'Logout Pasien';
        $this->pic = 'Nayla';
        $this->skenario = 'Menguji proses keluar dari akun pasien melalui tombol Keluar (logout.php) dan memastikan sesi login berakhir.';
        $this->precondition = 'Pasien uji berada dalam status login aktif di halaman dashboard_pasien.php.';
        $this->plannedSteps = [
            'Login sebagai pasien uji ke dashboard_pasien.php.',
            'Verifikasi nama pasien uji tampil di dashboard.',
            'Klik tombol Keluar (logout.php).',
            'Verifikasi browser diarahkan ke login.php.',
            'Akses ulang login.php untuk memastikan tidak terjadi auto-redirect ke dashboard (session sudah hancur).',
            'Verifikasi data sesi pasien uji tidak lagi aktif di dashboard_pasien.php.',
        ];
        $this->expectedResult = 'Browser diarahkan ke halaman login.php, sesi PHP $_SESSION[id_pasien] berakhir, akses ulang ke login.php tetap di form login, dan akun pasien uji tidak lagi aktif.';
        $this->catatan = 'Positive Case';

        $fixture = $this->createTestPatientFixture();
        $this->inputData = [
            'akun_login' => $fixture['no_hp'],
            'aksi'       => 'Klik tombol Keluar (logout.php)',
        ];

        $this->addStep('Login sebagai pasien uji');
        $this->loginViaBrowser($fixture['no_hp'], $fixture['tanggal_lahir'], $fixture['password']);
        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dashboard_pasien.php')
        );
        $this->assertSame(
            $fixture['nama_lengkap'],
            trim($this->driver->findElement(WebDriverBy::cssSelector('.profile-name'))->getText())
        );

        $this->addStep('Mengklik tombol Keluar (logout.php)');
        $this->driver->findElement(WebDriverBy::cssSelector('a.btn-logout'))->click();
        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('login.php')
        );
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.login-heading'))
        );

        $this->addStep('Mengakses ulang login.php untuk membuktikan sesi telah hancur (tidak auto-redirect)');
        $this->driver->get($this->baseUrl . '/login.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('button[name="login"]'))
        );
        $this->assertStringContainsString('login.php', $this->driver->getCurrentURL());

        $shot = $this->captureScreenshot('TC-KLK-005_passed.png');

        $this->addStep('Memeriksa bahwa pasien uji tidak lagi aktif pada sesi setelah logout');
        $this->driver->get($this->baseUrl . '/dashboard_pasien.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.profile-name'))
        );
        $profileAfterLogout = trim($this->driver->findElement(WebDriverBy::cssSelector('.profile-name'))->getText());
        $this->assertNotSame($fixture['nama_lengkap'], $profileAfterLogout, 'Setelah logout, akun pasien uji tidak boleh masih aktif di sesi.');

        $this->recordOutcome(
            'PASSED',
            "Setelah klik Keluar, browser diarahkan ke login.php, akses ulang login.php tidak auto-redirect, dan profil '{$fixture['nama_lengkap']}' tidak lagi aktif di sesi.",
            'Pengujian berhasil karena logout.php menghancurkan session login pasien dan mengembalikan pengguna ke halaman login.',
            $shot
        );
    }
}
