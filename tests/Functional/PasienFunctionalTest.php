<?php

namespace Tests\Functional;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Tests\Functional\Support\BaseFunctionalTestCase;

class PasienFunctionalTest extends BaseFunctionalTestCase
{
    public function testTc001PendaftaranPasienBaruMandiri(): void
    {
        $nik = '32019999' . rand(10000000, 99999999);
        $nama = 'Uji Browser Pasien ' . rand(100, 999);

        $this->driver->get($this->baseUrl . '/login_utama.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('a[href="login.php"]'))
        );
        $this->visualPause(400);
        $this->driver->findElement(WebDriverBy::cssSelector('a[href="login.php"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('button.btn-register-secondary'))
        );
        $this->visualPause(300);
        $this->driver->findElement(WebDriverBy::cssSelector('button.btn-register-secondary'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('#modalDaftar input[name="reg_nama"]'))
        );
        $this->driver->findElement(WebDriverBy::cssSelector('#modalDaftar input[name="reg_nama"]'))->sendKeys($nama);
        $this->driver->findElement(WebDriverBy::cssSelector('#modalDaftar input[name="reg_nik"]'))->sendKeys($nik);
        $this->setDateInput('#modalDaftar input[name="reg_tgl_lahir"]', '1996-08-17');
        $this->driver->findElement(WebDriverBy::cssSelector('#modalDaftar input[name="reg_no_hp"]'))->sendKeys('081234567899');
        $this->driver->findElement(WebDriverBy::cssSelector('#modalDaftar textarea[name="reg_alamat"]'))->sendKeys('Jl. Merdeka Uji No. 10');
        $this->driver->findElement(WebDriverBy::id('regPassword'))->sendKeys('PasienUji123');

        $this->visualPause(400);
        $this->driver->findElement(WebDriverBy::cssSelector('#modalDaftar button[name="daftar_baru"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dashboard_pasien.php')
        );
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.profile-name'))
        );

        $row = $this->db->query("SELECT id_pasien, no_rm FROM pasien WHERE nik = '$nik' ORDER BY id_pasien DESC LIMIT 1")->fetch_assoc();
        $this->assertNotNull($row);
        $this->createdPasienIds[] = (int)$row['id_pasien'];

        $profileName = trim($this->driver->findElement(WebDriverBy::cssSelector('.profile-name'))->getText());
        $this->assertSame($nama, $profileName);
        $this->visualPause(500);
        $this->captureShot('TC-001_pasien_daftar.png');
    }

    public function testTc002UpdateProfilSandiDanAmbilAntrean(): void
    {
        $fx = $this->createTempPatientAndVisit('Uji Update Browser Pasien', 'Kontrol Awal', 'Selesai');

        $this->driver->get($this->baseUrl . '/login.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('inputIdentifier'))
        );
        $idEl = $this->driver->findElement(WebDriverBy::id('inputIdentifier'));
        $idEl->clear();
        $idEl->sendKeys($fx['no_rm']);
        $this->setDateInput('input[name="tanggal_lahir"]', '1994-04-12');
        $pwdEl = $this->driver->findElement(WebDriverBy::id('inputPassword'));
        $pwdEl->clear();
        $pwdEl->sendKeys('PasienUji123');
        $this->visualPause(300);
        $this->driver->findElement(WebDriverBy::cssSelector('button[name="login"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dashboard_pasien.php')
        );
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.profile-name'))
        );

        // Klik Perbarui Data -> ganti No HP & password_baru
        $this->driver->executeScript('openModalEdit();');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('editPatientPwd'))
        );
        $hpEl = $this->driver->findElement(WebDriverBy::cssSelector('#modalEdit input[name="no_hp"]'));
        $hpEl->clear();
        $hpEl->sendKeys('081299990011');
        $this->driver->findElement(WebDriverBy::id('editPatientPwd'))->sendKeys('SandiBaru99');
        $this->visualPause(350);
        $this->driver->findElement(WebDriverBy::cssSelector('#modalEdit button[name="update_profil"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert-success-banner'))
        );

        // Ambil antrean baru
        $this->driver->executeScript('openModalAntrean();');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('#modalAntrean input[name="keluhan_antre"]'))
        );
        $this->driver->findElement(WebDriverBy::cssSelector('#modalAntrean input[name="keluhan_antre"]'))->sendKeys('Sakit gigi geraham kanan');
        $this->visualPause(350);
        $this->driver->findElement(WebDriverBy::cssSelector('#modalAntrean button[name="daftar_antrean_baru"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert-success-banner'))
        );

        // Keluar lalu login ulang pakai sandi baru
        $this->driver->findElement(WebDriverBy::cssSelector('a.btn-logout'))->click();
        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('login.php')
        );
        $idEl2 = $this->driver->findElement(WebDriverBy::id('inputIdentifier'));
        $idEl2->clear();
        $idEl2->sendKeys($fx['no_rm']);
        $this->setDateInput('input[name="tanggal_lahir"]', '1994-04-12');
        $pwdEl2 = $this->driver->findElement(WebDriverBy::id('inputPassword'));
        $pwdEl2->clear();
        $pwdEl2->sendKeys('SandiBaru99');
        $this->visualPause(300);
        $this->driver->findElement(WebDriverBy::cssSelector('button[name="login"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dashboard_pasien.php')
        );
        $this->assertStringContainsString('dashboard_pasien.php', $this->driver->getCurrentURL());
        $this->visualPause(500);
        $this->captureShot('TC-002_pasien_update_relogin.png');
    }

    public function testTc003NegativeAksesDokterDanSandiSalah(): void
    {
        $fx = $this->createTempPatientAndVisit('Uji Negative Browser Pasien');

        $this->driver->get($this->baseUrl . '/login.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('inputIdentifier'))
        );
        $idEl = $this->driver->findElement(WebDriverBy::id('inputIdentifier'));
        $idEl->clear();
        $idEl->sendKeys($fx['no_rm']);
        $this->setDateInput('input[name="tanggal_lahir"]', '1994-04-12');
        $pwdEl = $this->driver->findElement(WebDriverBy::id('inputPassword'));
        $pwdEl->clear();
        $pwdEl->sendKeys('PasienUji123');
        $this->driver->findElement(WebDriverBy::cssSelector('button[name="login"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dashboard_pasien.php')
        );

        // Pasien coba buka Ruang Dokter -> harus dikembalikan dengan peringatan
        $this->driver->get($this->baseUrl . '/dokter.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('peringatan=akses_terbatas')
        );
        $this->assertStringContainsString('akses_terbatas', $this->driver->getCurrentURL());
        $this->visualPause(400);

        // Keluar lalu uji login dengan sandi salah
        $this->driver->findElement(WebDriverBy::cssSelector('a.btn-logout'))->click();
        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('login.php')
        );
        $idEl2 = $this->driver->findElement(WebDriverBy::id('inputIdentifier'));
        $idEl2->clear();
        $idEl2->sendKeys($fx['no_rm']);
        $this->setDateInput('input[name="tanggal_lahir"]', '1994-04-12');
        $pwdEl2 = $this->driver->findElement(WebDriverBy::id('inputPassword'));
        $pwdEl2->clear();
        $pwdEl2->sendKeys('SandiSalah999');
        $this->driver->findElement(WebDriverBy::cssSelector('button[name="login"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert-error'))
        );
        $errText = $this->driver->findElement(WebDriverBy::cssSelector('.alert-error'))->getText();
        $this->assertStringContainsString('tidak cocok', $errText);
        $this->visualPause(500);
        $this->captureShot('TC-003_pasien_negative.png');
    }
}
