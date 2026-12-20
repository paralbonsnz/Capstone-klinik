<?php

namespace Tests\Functional;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Tests\Functional\Support\BaseFunctionalTestCase;

class PetugasFunctionalTest extends BaseFunctionalTestCase
{
    public function testTc004LoginDanPendaftaranPasienLoket(): void
    {
        $this->loginActorViaPortal('petugas', 'petugas', 'Petugas@2026', '7722');

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('index.php')
        );
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('input[name="nama_lengkap"]'))
        );

        $nama = 'Pasien Loket Browser ' . rand(100, 999);
        $this->driver->findElement(WebDriverBy::cssSelector('input[name="nama_lengkap"]'))->sendKeys($nama);
        $this->setDateInput('input[name="tanggal_lahir"]', '1992-03-10');
        $this->driver->findElement(WebDriverBy::cssSelector('input[name="alamat"]'))->sendKeys('Jl. Loket Uji 5');
        $this->driver->findElement(WebDriverBy::cssSelector('input[name="keluhan"]'))->sendKeys('Kontrol tambal gigi');
        $this->visualPause(400);
        $this->driver->findElement(WebDriverBy::cssSelector('button[name="tambah_pasien_baru"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert'))
        );
        $bodyText = $this->driver->findElement(WebDriverBy::tagName('body'))->getText();
        $this->assertStringContainsString($nama, $bodyText);

        $namaEsc = $this->db->real_escape_string($nama);
        $pRow = $this->db->query("SELECT id_pasien FROM pasien WHERE nama_lengkap = '$namaEsc' ORDER BY id_pasien DESC LIMIT 1")->fetch_assoc();
        $this->assertNotNull($pRow);
        $this->createdPasienIds[] = (int)$pRow['id_pasien'];

        $this->visualPause(500);
        $this->captureShot('TC-004_petugas_loket.png');
    }

    public function testTc005PanggilAntreanDanSinkronMonitorTv(): void
    {
        $fx = $this->createTempPatientAndVisit('Pasien Panggil TV Browser', 'Pembersihan karang', 'Menunggu');
        $this->loginActorViaPortal('petugas', 'petugas', 'Petugas@2026', '7722');

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('index.php')
        );
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('loketQueueWrap'))
        );

        // Klik tombol Panggil di Loket Petugas
        $btnCss = "button[onclick*=\"panggilDariLoket({$fx['id_kunjungan']},\"]";
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector($btnCss))
        );
        $this->driver->findElement(WebDriverBy::cssSelector($btnCss))->click();
        $this->visualPause(1200);

        // Buka Monitor Antrean TV untuk melihat langsung nomor pasien yang dipanggil
        $this->driver->get($this->baseUrl . '/monitor_antrean.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::textToBePresentInElement(WebDriverBy::id('callingNumber'), $fx['nomor_antrean'])
        );
        $callingText = trim($this->driver->findElement(WebDriverBy::id('callingNumber'))->getText());
        $this->assertSame($fx['nomor_antrean'], $callingText);

        $this->visualPause(500);
        $this->captureShot('TC-005_petugas_panggil_tv.png');
    }

    public function testTc006NegativeAntiIsengIdentitasPasien(): void
    {
        $this->loginActorViaPortal('petugas', 'RM-0891', 'tes123', '0000');

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('login.php?akses=terdeteksi_pasien')
        );
        $this->assertStringContainsString('akses=terdeteksi_pasien', $this->driver->getCurrentURL());

        $this->visualPause(500);
        $this->captureShot('TC-006_petugas_negative.png');
    }
}
