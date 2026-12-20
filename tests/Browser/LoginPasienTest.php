<?php

namespace Tests\Browser;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Tests\Browser\Support\BasePortalTestCase;

class LoginPasienTest extends BasePortalTestCase
{
    public function testLoginPasienValid(): void
    {
        $this->tcId = 'TC-KLK-001';
        $this->modul = 'Login Pasien Mandiri';
        $this->pic = 'Nayla';
        $this->skenario = 'Menguji proses login pasien menggunakan kredensial No. HP, Tanggal Lahir, dan Kata Sandi yang valid.';
        $this->precondition = 'Apache & MySQL aktif; akun pasien uji terdaftar di database; belum ada sesi login aktif.';
        $this->plannedSteps = [
            'Buka halaman login.php di browser.',
            'Klik tab WhatsApp / No. HP.',
            'Masukkan No. HP, Tanggal Lahir, dan Kata Sandi pasien uji.',
            'Uji tombol toggle tampil/sembunyikan kata sandi.',
            'Klik tombol Masuk ke Portal Pasien.',
            'Verifikasi redirect ke dashboard_pasien.php dan data profil tampil.',
        ];
        $this->expectedResult = 'Sistem menerima kredensial valid dan mengarahkan pengguna ke halaman dashboard_pasien.php dengan nama lengkap serta No. RM pasien uji tampil.';
        $this->catatan = 'Positive Case';

        $fixture = $this->createTestPatientFixture();
        $this->inputData = [
            'identifier (No. HP)' => $fixture['no_hp'],
            'tanggal_lahir'       => $fixture['tanggal_lahir'],
            'password'            => $fixture['password'],
        ];

        $this->addStep('Membuka halaman login pasien (' . $this->baseUrl . '/login.php)');
        $this->driver->get($this->baseUrl . '/login.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('inputIdentifier'))
        );

        $this->addStep('Mengklik tab WhatsApp / No. HP dan mengisi kredensial valid pasien uji');
        $this->driver->findElement(WebDriverBy::id('tabWA'))->click();
        $idInput = $this->driver->findElement(WebDriverBy::id('inputIdentifier'));
        $idInput->clear();
        $idInput->sendKeys($fixture['no_hp']);
        $this->setDateInput('input[name="tanggal_lahir"]', $fixture['tanggal_lahir']);

        $pwdInput = $this->driver->findElement(WebDriverBy::id('inputPassword'));
        $pwdInput->clear();
        $pwdInput->sendKeys($fixture['password']);

        $this->addStep('Menguji tombol tampilkan/sembunyikan kata sandi (#eyeToggle)');
        $this->driver->findElement(WebDriverBy::id('eyeToggle'))->click();
        $this->assertSame('text', $pwdInput->getAttribute('type'), 'Toggle password harus mengubah tipe input menjadi text.');
        $this->visualPause(300);

        $this->addStep('Mengklik tombol Masuk ke Portal Pasien');
        $this->driver->findElement(WebDriverBy::cssSelector('button[name="login"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dashboard_pasien.php')
        );
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.profile-name'))
        );

        $currentUrl = $this->driver->getCurrentURL();
        $profileName = trim($this->driver->findElement(WebDriverBy::cssSelector('.profile-name'))->getText());
        $bodyText = $this->driver->findElement(WebDriverBy::tagName('body'))->getText();

        $this->assertStringContainsString('dashboard_pasien.php', $currentUrl);
        $this->assertSame($fixture['nama_lengkap'], $profileName);
        $this->assertStringContainsString($fixture['no_rm'], $bodyText);

        $this->addStep('Verifikasi berhasil: URL berada di dashboard_pasien.php dan profil pasien uji tampil.');
        $shot = $this->captureScreenshot('TC-KLK-001_passed.png');

        $this->recordOutcome(
            'PASSED',
            "Browser berhasil diarahkan ke $currentUrl dan menampilkan nama pasien '$profileName' beserta No. RM '{$fixture['no_rm']}'.",
            'Pengujian berhasil karena sistem menerima kredensial yang valid dan menampilkan halaman Dashboard Pasien sesuai Expected Result.',
            $shot
        );
    }
}
