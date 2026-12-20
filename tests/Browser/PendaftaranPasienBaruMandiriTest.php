<?php

namespace Tests\Browser;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Tests\Browser\Support\BasePortalTestCase;

/**
 * TC-KLK-004 (Pengganti DeleteDataPasienTest.php)
 * Alasan penggantian: Fitur penghapusan akun/data oleh pasien tidak tersedia pada Portal Pasien Mandiri
 * (login.php, dashboard_pasien.php, logout.php, cek_rm_ajax.php). Pengujian diganti dengan skenario aktual
 * Pendaftaran Pasien Baru secara mandiri via modal #modalDaftar pada halaman login.php.
 */
class PendaftaranPasienBaruMandiriTest extends BasePortalTestCase
{
    public function testPendaftaranPasienBaruMandiri(): void
    {
        $this->tcId = 'TC-KLK-004';
        $this->modul = 'Pendaftaran Pasien Baru Mandiri (Pengganti Delete)';
        $this->pic = 'Nayla';
        $this->skenario = 'Menguji fitur pendaftaran pasien baru secara mandiri melalui modal + Daftar Pasien Baru pada halaman login.php (pengganti Delete karena fitur Delete pasien tidak tersedia di sistem).';
        $this->precondition = 'Berada di halaman login.php tanpa sesi aktif; fitur Delete pasien tidak tersedia sehingga diuji alur CREATE pasien baru mandiri.';
        $this->plannedSteps = [
            'Buka halaman login.php.',
            'Klik tombol + Daftar Pasien Baru untuk membuka #modalDaftar.',
            'Isi seluruh field pendaftaran mandiri (Nama, NIK, Tanggal Lahir, Gender, No. HP, Alamat, Keluhan).',
            'Klik Daftar Sekarang & Dapatkan No. RM.',
            'Verifikasi redirect ke dashboard_pasien.php?register=success dan banner sukses tampil.',
            'Verifikasi record pasien & kunjungan baru tersimpan di database MySQL lalu bersihkan data uji di teardown.',
        ];
        $this->expectedResult = 'Pasien baru otomatis masuk ke dashboard_pasien.php?register=success, tampil notifikasi pendaftaran berhasil, serta data pasien dan kunjungan awal tersimpan di tabel pasien & kunjungan.';
        $this->catatan = 'Positive Case (Pengganti TC Delete yang tidak tersedia)';

        $suffix = substr((string)time(), -4) . random_int(10, 99);
        $regNama = 'Test Mandiri ' . $suffix;
        $regNik = '3200990000' . str_pad($suffix, 6, '0', STR_PAD_LEFT);
        $regTgl = '1997-03-15';
        $regGender = 'Perempuan';
        $regHp = '089811' . $suffix;
        $regAlamat = 'Jl. Pendaftaran Mandiri No. ' . $suffix;
        $regKeluhan = 'Pembersihan karang gigi uji mandiri';

        $this->inputData = [
            'reg_nama'      => $regNama,
            'reg_nik'       => $regNik,
            'reg_tgl_lahir' => $regTgl,
            'reg_gender'    => $regGender,
            'reg_no_hp'     => $regHp,
            'reg_alamat'    => $regAlamat,
            'reg_keluhan'   => $regKeluhan,
        ];

        $this->addStep('Membuka halaman login.php');
        $this->driver->get($this->baseUrl . '/login.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.btn-register-secondary'))
        );

        $this->addStep('Mengklik tombol + Daftar Pasien Baru');
        $this->driver->findElement(WebDriverBy::cssSelector('.btn-register-secondary'))->click();
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('modalDaftar'))
        );

        $this->addStep('Mengisi formulir pendaftaran pasien baru mandiri');
        $this->driver->findElement(WebDriverBy::cssSelector('#modalDaftar input[name="reg_nama"]'))->sendKeys($regNama);
        $this->driver->findElement(WebDriverBy::cssSelector('#modalDaftar input[name="reg_nik"]'))->sendKeys($regNik);
        $this->setDateInput('#modalDaftar input[name="reg_tgl_lahir"]', $regTgl);
        $this->driver->findElement(WebDriverBy::cssSelector('#modalDaftar input[name="reg_no_hp"]'))->sendKeys($regHp);
        $this->driver->findElement(WebDriverBy::cssSelector('#modalDaftar textarea[name="reg_alamat"]'))->sendKeys($regAlamat);
        $this->driver->findElement(WebDriverBy::cssSelector('#modalDaftar input[name="reg_keluhan"]'))->sendKeys($regKeluhan);
        $this->visualPause(300);

        $this->addStep('Menekan tombol Daftar Sekarang & Dapatkan No. RM');
        $this->driver->findElement(WebDriverBy::cssSelector('button[name="daftar_baru"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dashboard_pasien.php?register=success')
        );
        $banner = $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert-success-banner'))
        );

        // Pastikan cleanup tetap berjalan di tearDown()
        $stmt = $this->db->prepare("SELECT id_pasien, nama_lengkap, no_hp FROM pasien WHERE no_hp = ? ORDER BY id_pasien DESC LIMIT 1");
        $stmt->bind_param('s', $regHp);
        $stmt->execute();
        $res = $stmt->get_result();
        $rowPasien = $res->fetch_assoc();
        $stmt->close();

        $this->assertNotEmpty($rowPasien, 'Data pasien baru harus tersimpan di tabel pasien.');
        $newId = (int)$rowPasien['id_pasien'];
        $this->createdPasienIds[] = $newId;

        $qKunj = mysqli_query($this->db, "SELECT keluhan, status_antrean FROM kunjungan WHERE id_pasien = $newId ORDER BY id_kunjungan DESC LIMIT 1");
        $rowKunj = mysqli_fetch_assoc($qKunj);

        $this->assertStringContainsString('Pendaftaran akun baru berhasil', $banner->getText());
        $this->assertSame($regNama, trim($this->driver->findElement(WebDriverBy::cssSelector('.profile-name'))->getText()));
        $this->assertNotEmpty($rowKunj, 'Kunjungan awal pasien baru harus tercatat di tabel kunjungan.');
        $this->assertSame($regKeluhan, $rowKunj['keluhan']);
        $this->assertSame('Menunggu', $rowKunj['status_antrean']);

        $shot = $this->captureScreenshot('TC-KLK-004_passed.png');
        $this->recordOutcome(
            'PASSED',
            "Pendaftaran mandiri berhasil untuk '$regNama' (ID DB: $newId), auto-login ke dashboard_pasien.php?register=success, dan kunjungan berstatus 'Menunggu' tersimpan di database.",
            'Pengujian berhasil menggantikan TC Delete (yang tidak tersedia) dengan memverifikasi alur nyata pendaftaran pasien baru mandiri hingga penyimpanan database.',
            $shot
        );
    }
}
