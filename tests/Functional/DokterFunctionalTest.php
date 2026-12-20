<?php

namespace Tests\Functional;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Tests\Functional\Support\BaseFunctionalTestCase;

class DokterFunctionalTest extends BaseFunctionalTestCase
{
    public function testTc007LoginDanSinkronisasiAntreanDokter(): void
    {
        $fx = $this->createTempPatientAndVisit('Pasien Antrean Dokter Browser', 'Sakit gigi seri', 'Dipanggil');
        $this->loginActorViaPortal('dokter', 'dokter', 'Dokter@2026', '7711');

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dokter.php')
        );
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('dokterQueueWrap'))
        );

        $queueText = $this->driver->findElement(WebDriverBy::id('dokterQueueWrap'))->getText();
        $this->assertStringContainsString('Pasien Antrean Dokter Browser', $queueText);
        $this->assertStringContainsString($fx['nomor_antrean'], $queueText);

        $this->visualPause(500);
        $this->captureShot('TC-007_dokter_antrean.png');
    }

    public function testTc008PeriksaDanSimpanRekamMedisSelesai(): void
    {
        $fx = $this->createTempPatientAndVisit('Pasien Rekam Browser', 'Gigi ngilu', 'Dipanggil');
        $this->loginActorViaPortal('dokter', 'dokter', 'Dokter@2026', '7711');

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dokter.php')
        );

        $periksaHref = "dokter.php?aksi=periksa&id={$fx['id_kunjungan']}";
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector("a[href=\"$periksaHref\"]"))
        );
        $this->driver->findElement(WebDriverBy::cssSelector("a[href=\"$periksaHref\"]"))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('textarea[name="diagnosa"]'))
        );
        $this->driver->findElement(WebDriverBy::cssSelector('textarea[name="diagnosa"]'))->sendKeys('Karies profunda molar kanan');
        $this->driver->findElement(WebDriverBy::cssSelector('textarea[name="terapi_penanganan"]'))->sendKeys('Pembersihan kavitas & tambalan sementara');
        $this->visualPause(400);
        $this->driver->findElement(WebDriverBy::cssSelector('button[name="simpan_rekam_medis"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert'))
        );
        $alertText = $this->driver->findElement(WebDriverBy::cssSelector('.alert'))->getText();
        $this->assertStringContainsString('Rekam medis berhasil disimpan', $alertText);

        $kRow = $this->db->query("SELECT status_antrean FROM kunjungan WHERE id_kunjungan = {$fx['id_kunjungan']}")->fetch_assoc();
        $this->assertSame('Selesai', $kRow['status_antrean'] ?? '');

        $this->visualPause(500);
        $this->captureShot('TC-008_dokter_rekam_medis.png');
    }

    public function testTc009NegativeAksesAdminDanPinSalah(): void
    {
        $this->loginActorViaPortal('dokter', 'dokter', 'Dokter@2026', '7711');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dokter.php')
        );

        // Dokter coba buka Dashboard Admin -> harus ditolak
        $this->driver->get($this->baseUrl . '/dashboard_admin.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('akses=ditolak')
        );
        $this->assertStringContainsString('akses=ditolak', $this->driver->getCurrentURL());

        // Logout lalu coba login Dokter dengan PIN salah
        $this->driver->get($this->baseUrl . '/logout_staf.php?role=dokter');
        $this->loginActorViaPortal('dokter', 'dokter', 'Dokter@2026', '0000');

        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert-error'))
        );
        $errText = $this->driver->findElement(WebDriverBy::cssSelector('.alert-error'))->getText();
        $this->assertStringContainsString('PIN Keamanan Aktor tidak cocok', $errText);

        $this->visualPause(500);
        $this->captureShot('TC-009_dokter_negative.png');
    }
}
