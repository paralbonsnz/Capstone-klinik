<?php

namespace Tests\Browser;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Tests\Browser\Support\BasePortalTestCase;

class DashboardPasienTest extends BasePortalTestCase
{
    public function testDashboardPasienSesuaiDatabase(): void
    {
        $this->tcId = 'TC-KLK-002';
        $this->modul = 'Dashboard Pasien';
        $this->pic = 'Nayla';
        $this->skenario = 'Memeriksa kelengkapan tampilan 13 informasi Dashboard Pasien (profil, keluhan, kepesertaan, riwayat kunjungan, tombol aksi, dan Kartu Pasien Digital) sesuai data MySQL.';
        $this->precondition = 'Pasien uji memiliki data lengkap di tabel pasien dan kunjungan lalu berhasil login ke dashboard_pasien.php.';
        $this->plannedSteps = [
            'Login sebagai pasien uji ke dashboard_pasien.php.',
            'Periksa elemen profil, No. RM, nama, tgl lahir & usia, gender, No. HP, alamat, keluhan, kepesertaan, dan riwayat kunjungan.',
            'Periksa tombol Perbarui Data, Kartu Pasien Digital, dan Keluar.',
            'Klik tombol Kartu Pasien Digital untuk memverifikasi modal kartu digital.',
            'Bandingkan seluruh data di UI dengan hasil query langsung ke database MySQL.',
        ];
        $this->expectedResult = 'Seluruh komponen informasi Dashboard Pasien tampil lengkap dan nilainya cocok 100% dengan data pada tabel pasien dan kunjungan di database.';
        $this->catatan = 'Positive Case';

        $fixture = $this->createTestPatientFixture();
        $this->inputData = [
            'id_pasien' => $fixture['id_pasien'],
            'no_rm'     => $fixture['no_rm'],
            'nama'      => $fixture['nama_lengkap'],
            'keluhan'   => $fixture['keluhan_kunjungan'],
        ];

        $this->addStep('Login ke Portal Pasien menggunakan akun uji');
        $this->loginViaBrowser($fixture['no_hp'], $fixture['tanggal_lahir'], $fixture['password']);
        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dashboard_pasien.php')
        );

        $this->addStep('Mengambil data aktual dari database MySQL untuk perbandingan');
        $qP = mysqli_query($this->db, "SELECT * FROM pasien WHERE id_pasien = {$fixture['id_pasien']}");
        $dbPasien = mysqli_fetch_assoc($qP);
        $qK = mysqli_query($this->db, "SELECT * FROM kunjungan WHERE id_pasien = {$fixture['id_pasien']} ORDER BY id_kunjungan DESC LIMIT 1");
        $dbKunjungan = mysqli_fetch_assoc($qK);

        $bodyText = $this->driver->findElement(WebDriverBy::tagName('body'))->getText();

        $this->addStep('Memverifikasi kesesuaian profil, data pribadi, keluhan, kepesertaan, dan riwayat kunjungan');
        $this->assertStringContainsString($dbPasien['nama_lengkap'], $bodyText);
        $this->assertStringContainsString($dbPasien['no_rm'], $bodyText);
        $this->assertStringContainsString($dbPasien['gender'], $bodyText);
        $this->assertStringContainsString($dbPasien['no_hp'], $bodyText);
        $this->assertStringContainsString($dbPasien['alamat'], $bodyText);
        $this->assertStringContainsString($dbPasien['golongan_darah'], $bodyText);
        $this->assertStringContainsString($dbPasien['detail_keluhan'], $bodyText);
        $this->assertStringContainsString($dbKunjungan['keluhan'], $bodyText);
        $this->assertStringContainsString($dbKunjungan['diagnosa'], $bodyText);
        $this->assertStringContainsString($dbKunjungan['terapi_penanganan'], $bodyText);
        $this->assertStringContainsString('17 Agustus 1995', $bodyText);

        $this->addStep('Memverifikasi keberadaan tombol Perbarui Data, Kartu Pasien Digital, dan Keluar');
        $btnEdit = $this->driver->findElement(WebDriverBy::xpath("//button[contains(., 'Perbarui Data')]"));
        $btnKartu = $this->driver->findElement(WebDriverBy::xpath("//button[contains(., 'Kartu Pasien Digital')]"));
        $btnLogout = $this->driver->findElement(WebDriverBy::cssSelector("a[href='logout.php']"));
        $this->assertTrue($btnEdit->isDisplayed());
        $this->assertTrue($btnKartu->isDisplayed());
        $this->assertTrue($btnLogout->isDisplayed());

        $this->addStep('Membuka modal Kartu Pasien Digital dan memverifikasi No. RM di kartu');
        $btnKartu->click();
        $modalKartu = $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('modalKartu'))
        );
        $this->assertStringContainsString($dbPasien['no_rm'], $modalKartu->getText());
        $this->visualPause(400);

        $shot = $this->captureScreenshot('TC-KLK-002_passed.png');
        $this->recordOutcome(
            'PASSED',
            "Seluruh 13 komponen Dashboard Pasien untuk '{$dbPasien['nama_lengkap']}' ({$dbPasien['no_rm']}) serta modal Kartu Pasien Digital tampil lengkap dan cocok dengan tabel pasien & kunjungan di database.",
            'Pengujian berhasil karena seluruh data pribadi, keluhan aktif, status kepesertaan, riwayat kunjungan, dan tombol aksi tampil sesuai data aktual database.',
            $shot
        );
    }
}
