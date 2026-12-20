<?php

namespace Tests\Browser;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Tests\Browser\Support\BasePortalTestCase;

class EditDataPasienTest extends BasePortalTestCase
{
    public function testEditDataPasienDanVerifikasiDatabase(): void
    {
        $this->tcId = 'TC-KLK-003';
        $this->modul = 'Edit Data Pasien (Perbarui Data)';
        $this->pic = 'Nayla';
        $this->skenario = 'Menguji perubahan data kontak dan keluhan pasien melalui modal Perbarui Data lalu memverifikasi perubahan di UI dan database.';
        $this->precondition = 'Pasien uji sudah login dan berada di halaman dashboard_pasien.php.';
        $this->plannedSteps = [
            'Login sebagai pasien uji ke dashboard_pasien.php.',
            'Klik tombol Perbarui Data untuk membuka #modalEdit.',
            'Ubah No. HP, Alamat Domisili, Keluhan Utama, dan Detail Gejala.',
            'Klik Simpan Perubahan Data.',
            'Verifikasi banner sukses muncul dan data tetap bertahan setelah refresh.',
            'Verifikasi nilai baru tersimpan di tabel pasien dan kunjungan di MySQL.',
        ];
        $this->expectedResult = 'Notifikasi sukses tampil, data profil & keluhan di dashboard berubah, tetap tersimpan setelah reload, dan cocok dengan record database MySQL.';
        $this->catatan = 'Positive Case';

        $fixture = $this->createTestPatientFixture();
        $newHp = '089911223344';
        $newAlamat = 'Jl. Perubahan Terverifikasi No. 88, Jakarta';
        $newKeluhan = 'Gigi bungsu nyeri saat mengunyah';
        $newDetail = 'Pembengkakan ringan di gusi kanan bawah sejak tadi pagi.';

        $this->inputData = [
            'no_hp_baru'          => $newHp,
            'alamat_baru'         => $newAlamat,
            'keluhan_baru'        => $newKeluhan,
            'detail_keluhan_baru' => $newDetail,
        ];

        $this->addStep('Login sebagai pasien uji');
        $this->loginViaBrowser($fixture['no_hp'], $fixture['tanggal_lahir'], $fixture['password']);
        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dashboard_pasien.php')
        );

        $this->addStep('Membuka modal Perbarui Data (#modalEdit)');
        $this->driver->findElement(WebDriverBy::xpath("//button[contains(., 'Perbarui Data')]"))->click();
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('modalEdit'))
        );

        $this->addStep('Mengisi data perubahan No. HP, Alamat, Keluhan, dan Detail Keluhan');
        $hpEl = $this->driver->findElement(WebDriverBy::cssSelector('#modalEdit input[name="no_hp"]'));
        $hpEl->clear();
        $hpEl->sendKeys($newHp);

        $alamatEl = $this->driver->findElement(WebDriverBy::cssSelector('#modalEdit textarea[name="alamat"]'));
        $alamatEl->clear();
        $alamatEl->sendKeys($newAlamat);

        $keluhanEl = $this->driver->findElement(WebDriverBy::cssSelector('#modalEdit input[name="keluhan"]'));
        $keluhanEl->clear();
        $keluhanEl->sendKeys($newKeluhan);

        $detailEl = $this->driver->findElement(WebDriverBy::cssSelector('#modalEdit textarea[name="detail_keluhan"]'));
        $detailEl->clear();
        $detailEl->sendKeys($newDetail);
        $this->visualPause(300);

        $this->addStep('Menekan tombol Simpan Perubahan Data');
        $this->driver->findElement(WebDriverBy::cssSelector('button[name="update_profil"]'))->click();

        $banner = $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert-success-banner'))
        );
        $this->assertStringContainsString('Data profil dan keluhan berhasil diperbarui!', $banner->getText());

        $this->addStep('Refresh halaman untuk memastikan data persisten dari database');
        $this->driver->navigate()->refresh();
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.profile-name'))
        );

        $bodyAfterRefresh = $this->driver->findElement(WebDriverBy::tagName('body'))->getText();
        $this->assertStringContainsString($newHp, $bodyAfterRefresh);
        $this->assertStringContainsString($newAlamat, $bodyAfterRefresh);
        $this->assertStringContainsString($newKeluhan, $bodyAfterRefresh);
        $this->assertStringContainsString($newDetail, $bodyAfterRefresh);

        $this->addStep('Verifikasi perubahan langsung ke database MySQL (tabel pasien & kunjungan)');
        $qP = mysqli_query($this->db, "SELECT no_hp, alamat, detail_keluhan FROM pasien WHERE id_pasien = {$fixture['id_pasien']}");
        $dbP = mysqli_fetch_assoc($qP);
        $qK = mysqli_query($this->db, "SELECT keluhan FROM kunjungan WHERE id_pasien = {$fixture['id_pasien']} ORDER BY id_kunjungan DESC LIMIT 1");
        $dbK = mysqli_fetch_assoc($qK);

        $this->assertSame($newHp, $dbP['no_hp']);
        $this->assertSame($newAlamat, $dbP['alamat']);
        $this->assertSame($newDetail, $dbP['detail_keluhan']);
        $this->assertSame($newKeluhan, $dbK['keluhan']);

        $shot = $this->captureScreenshot('TC-KLK-003_passed.png');
        $this->recordOutcome(
            'PASSED',
            "Data pasien ID {$fixture['id_pasien']} berhasil diperbarui di UI dan terkonfirmasi tersimpan di database (no_hp='$newHp', alamat='$newAlamat', keluhan='$newKeluhan').",
            'Pengujian berhasil karena perubahan via modal Perbarui Data tersimpan permanen ke tabel pasien dan kunjungan serta tetap tampil setelah refresh.',
            $shot
        );
    }
}
