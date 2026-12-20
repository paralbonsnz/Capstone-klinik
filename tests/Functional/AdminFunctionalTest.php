<?php

namespace Tests\Functional;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Tests\Functional\Support\BaseFunctionalTestCase;

class AdminFunctionalTest extends BaseFunctionalTestCase
{
    public function testTc010LoginDashboardMenuDanKeselarasan(): void
    {
        $fx = $this->createTempPatientAndVisit('Pasien Selaras Admin Browser', 'Cek rutin', 'Menunggu');
        $this->loginActorViaPortal('admin', 'admin', 'Admin@2026', '7733');

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dashboard_admin.php')
        );
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('adminAntreanContainer'))
        );

        $bodyText = $this->driver->findElement(WebDriverBy::tagName('body'))->getText();
        $this->assertStringNotContainsString('SISTEM INFORMASI KLINIK', $bodyText);
        $this->assertStringContainsString('Pasien Selaras Admin Browser', $bodyText);
        $this->assertStringContainsString($fx['nomor_antrean'], $bodyText);

        $this->visualPause(500);
        $this->captureShot('TC-010_admin_dashboard.png');
    }

    public function testTc011UbahKredensialRealTimeDanRekapitulasi(): void
    {
        $this->loginActorViaPortal('admin', 'admin', 'Admin@2026', '7733');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('dashboard_admin.php')
        );

        $changed = false;
        try {
            $this->driver->findElement(WebDriverBy::cssSelector('a[href="pengaturan_akun_staf.php"]'))->click();
            $this->waitUntil()->until(
                WebDriverExpectedCondition::urlContains('pengaturan_akun_staf.php')
            );

            $uEl = $this->driver->findElement(WebDriverBy::cssSelector('input[name="new_username"]'));
            $uEl->clear();
            $uEl->sendKeys('admin_uji');
            $this->driver->findElement(WebDriverBy::id('ownPwd'))->sendKeys('AdminUji99');
            $this->driver->findElement(WebDriverBy::id('ownConf'))->sendKeys('AdminUji99');
            $this->driver->findElement(WebDriverBy::id('ownPin'))->sendKeys('9933');
            $this->visualPause(350);
            $this->driver->findElement(WebDriverBy::cssSelector('button[name="simpan_kredensial"]'))->click();

            $this->waitUntil()->until(
                WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert-success'))
            );
            $changed = true;

            // Logout dan login memakai kredensial baru secara real-time
            $this->driver->get($this->baseUrl . '/logout_staf.php?role=admin');
            $this->loginActorViaPortal('admin', 'admin_uji', 'AdminUji99', '9933');
            $this->waitUntil()->until(
                WebDriverExpectedCondition::urlContains('dashboard_admin.php')
            );

            // Buka halaman Rekapitulasi Antrean
            $this->driver->findElement(WebDriverBy::cssSelector('a[href="rekapitulasi_antrean.php"]'))->click();
            $this->waitUntil()->until(
                WebDriverExpectedCondition::urlContains('rekapitulasi_antrean.php')
            );
            $this->assertStringContainsString('Rekapitulasi Antrean', $this->driver->getTitle());
            $this->visualPause(500);
            $this->captureShot('TC-011_admin_realtime_rekap.png');
        } finally {
            if ($changed) {
                $this->driver->get($this->baseUrl . '/pengaturan_akun_staf.php');
                if (strpos($this->driver->getCurrentURL(), 'pengaturan_akun_staf.php') === false) {
                    $this->loginActorViaPortal('admin', 'admin_uji', 'AdminUji99', '9933');
                    $this->driver->get($this->baseUrl . '/pengaturan_akun_staf.php');
                }
                $uEl = $this->driver->findElement(WebDriverBy::cssSelector('input[name="new_username"]'));
                $uEl->clear();
                $uEl->sendKeys('admin');
                $this->driver->findElement(WebDriverBy::id('ownPwd'))->sendKeys('Admin@2026');
                $this->driver->findElement(WebDriverBy::id('ownConf'))->sendKeys('Admin@2026');
                $this->driver->findElement(WebDriverBy::id('ownPin'))->sendKeys('7733');
                $this->driver->findElement(WebDriverBy::cssSelector('button[name="simpan_kredensial"]'))->click();
            }
        }
    }

    public function testTc012NegativeGagalLoginTigaKaliLockout(): void
    {
        for ($i = 1; $i <= 2; $i++) {
            $this->driver->get($this->baseUrl . '/login_utama.php?role=admin');
            $this->waitUntil()->until(
                WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('username'))
            );
            $this->driver->findElement(WebDriverBy::id('username'))->sendKeys('admin');
            $this->driver->findElement(WebDriverBy::id('staffPassword'))->sendKeys('SalahTerus');
            $this->driver->findElement(WebDriverBy::id('staffPin'))->sendKeys('0000');
            $this->visualPause(250);
            $this->driver->findElement(WebDriverBy::cssSelector('button[name="login_aktor"]'))->click();
            $this->waitUntil()->until(
                WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector('.alert-error'))
            );
        }

        // Percobaan ke-3 gagal -> otomatis dialihkan ke halaman Pasien
        $this->driver->findElement(WebDriverBy::id('username'))->sendKeys('admin');
        $this->driver->findElement(WebDriverBy::id('staffPassword'))->sendKeys('SalahTerus');
        $this->driver->findElement(WebDriverBy::id('staffPin'))->sendKeys('0000');
        $this->visualPause(250);
        $this->driver->findElement(WebDriverBy::cssSelector('button[name="login_aktor"]'))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::urlContains('login.php?akses=dialihkan_pasien')
        );
        $this->assertStringContainsString('dialihkan_pasien', $this->driver->getCurrentURL());

        $this->visualPause(500);
        $this->captureShot('TC-012_admin_lockout.png');
    }
}
