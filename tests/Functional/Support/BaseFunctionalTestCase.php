<?php

namespace Tests\Functional\Support;

use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Facebook\WebDriver\WebDriverWait;
use PHPUnit\Framework\TestCase;

abstract class BaseFunctionalTestCase extends TestCase
{
    protected string $baseUrl = 'https://creativity-obtained-nursery-eligible.trycloudflare.com/Capstone-klinik';
    protected string $webDriverUrl = 'http://127.0.0.1:9515';
    protected ?RemoteWebDriver $driver = null;
    protected ?\mysqli $db = null;

    /** @var int[] */
    protected array $createdPasienIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $envUrl = getenv('FUNCTIONAL_BASE_URL') ?: ($_ENV['FUNCTIONAL_BASE_URL'] ?? '');
        if ($envUrl !== '') {
            $this->baseUrl = rtrim($envUrl, '/');
        }
        $wdUrl = getenv('WEBDRIVER_URL') ?: ($_ENV['WEBDRIVER_URL'] ?? '');
        if ($wdUrl !== '') {
            $this->webDriverUrl = $wdUrl;
        }

        $shotDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'screenshots';
        if (!is_dir($shotDir)) {
            mkdir($shotDir, 0777, true);
        }

        $this->connectDatabase();
        $this->ensureWebDriverRunning();
        $this->startBrowser();
    }

    protected function tearDown(): void
    {
        if ($this->driver) {
            try {
                $this->driver->quit();
            } catch (\Throwable $e) {
            }
            $this->driver = null;
        }

        if ($this->db) {
            foreach ($this->createdPasienIds as $pid) {
                $pidInt = (int)$pid;
                if ($pidInt > 0) {
                    @$this->db->query("DELETE FROM kunjungan WHERE id_pasien = $pidInt");
                    @$this->db->query("DELETE FROM pasien WHERE id_pasien = $pidInt");
                }
            }
            $this->db->close();
            $this->db = null;
        }
        parent::tearDown();
    }

    protected function connectDatabase(): void
    {
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @mysqli_connect('127.0.0.1', 'root', '', 'rekam_medis');
        if (!$conn) {
            $conn = @mysqli_connect('localhost', 'root', '', 'rekam_medis');
        }
        $this->assertNotFalse($conn, 'Gagal terhubung ke database MySQL rekam_medis: ' . mysqli_connect_error());
        $this->db = $conn;
    }

    protected function ensureWebDriverRunning(): void
    {
        $fp = @fsockopen('127.0.0.1', 9515, $errno, $errstr, 1);
        if ($fp) {
            fclose($fp);
            return;
        }

        $driverBin = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'msedgedriver.exe';
        $this->assertFileExists($driverBin, "msedgedriver.exe tidak ditemukan di $driverBin");

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $cmd = 'start /B "" "' . $driverBin . '" --port=9515 > NUL 2>&1';
            $proc = @popen($cmd, 'r');
            if (is_resource($proc)) {
                pclose($proc);
            }
        }

        $deadline = microtime(true) + 8.0;
        while (microtime(true) < $deadline) {
            $fp = @fsockopen('127.0.0.1', 9515, $errno, $errstr, 1);
            if ($fp) {
                fclose($fp);
                return;
            }
            usleep(200000);
        }

        $this->fail('Gagal menjalankan msedgedriver.exe di port 9515.');
    }

    protected function startBrowser(): void
    {
        $caps = DesiredCapabilities::microsoftEdge();
        $caps->setCapability('ms:edgeOptions', [
            'args' => [
                '--start-maximized',
                '--window-size=1366,768',
                '--disable-gpu',
                '--no-sandbox',
            ],
        ]);
        $this->driver = RemoteWebDriver::create($this->webDriverUrl, $caps, 30000, 30000);
        $this->driver->manage()->timeouts()->implicitlyWait(5);
    }

    protected function waitUntil(int $seconds = 15): WebDriverWait
    {
        return new WebDriverWait($this->driver, $seconds);
    }

    protected function visualPause(int $ms = 450): void
    {
        usleep($ms * 1000);
    }

    protected function setDateInput(string $cssSelector, string $isoDate): void
    {
        $el = $this->driver->findElement(WebDriverBy::cssSelector($cssSelector));
        $this->driver->executeScript(
            "arguments[0].value = arguments[1]; arguments[0].dispatchEvent(new Event('input', {bubbles:true})); arguments[0].dispatchEvent(new Event('change', {bubbles:true}));",
            [$el, $isoDate]
        );
    }

    protected function captureShot(string $filename): void
    {
        $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'screenshots' . DIRECTORY_SEPARATOR . $filename;
        if ($this->driver) {
            $this->driver->takeScreenshot($path);
        }
    }

    protected function loginActorViaPortal(string $role, string $username, string $password, string $pin): void
    {
        $this->driver->get($this->baseUrl . '/login_utama.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::cssSelector("a[href=\"login_utama.php?role=$role\"]"))
        );
        $this->visualPause(350);
        $this->driver->findElement(WebDriverBy::cssSelector("a[href=\"login_utama.php?role=$role\"]"))->click();

        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('username'))
        );

        $u = $this->driver->findElement(WebDriverBy::id('username'));
        $u->clear();
        $u->sendKeys($username);

        $p = $this->driver->findElement(WebDriverBy::id('staffPassword'));
        $p->clear();
        $p->sendKeys($password);

        $pinEl = $this->driver->findElement(WebDriverBy::id('staffPin'));
        $pinEl->clear();
        $pinEl->sendKeys($pin);

        $this->visualPause(400);
        $this->driver->findElement(WebDriverBy::cssSelector('button[name="login_aktor"]'))->click();
    }

    protected function createTempPatientAndVisit(string $nama, string $keluhan = 'Kontrol Gigi Uji', string $status = 'Menunggu'): array
    {
        $noRm = 'RM-FT-' . rand(1000, 9999);
        $nik = '32018888' . rand(10000000, 99999999);
        $hash = password_hash('PasienUji123', PASSWORD_BCRYPT);

        $stmt = $this->db->prepare("INSERT INTO pasien (no_rm, nik, nama_lengkap, tanggal_lahir, gender, no_hp, alamat, riwayat_penyakit, status_bpjs, password) VALUES (?, ?, ?, '1994-04-12', 'Perempuan', '081234500001', 'Jl. Uji Browser No. 1', '-', 'UMUM', ?)");
        $stmt->bind_param('ssss', $noRm, $nik, $nama, $hash);
        $this->assertTrue($stmt->execute(), 'Gagal membuat pasien uji: ' . $this->db->error);
        $idPasien = (int)$this->db->insert_id;
        $stmt->close();
        $this->createdPasienIds[] = $idPasien;

        $noAntrean = 'A-' . rand(800, 999);
        $stmtK = $this->db->prepare("INSERT INTO kunjungan (id_pasien, nomor_antrean, poli_tujuan, loket_meja, tanggal_kunjungan, keluhan, status_antrean) VALUES (?, ?, 'Ruangan Pemeriksaan', 'Ruangan Pemeriksaan', NOW(), ?, ?)");
        $stmtK->bind_param('isss', $idPasien, $noAntrean, $keluhan, $status);
        $this->assertTrue($stmtK->execute(), 'Gagal membuat kunjungan uji: ' . $this->db->error);
        $idKunjungan = (int)$this->db->insert_id;
        $stmtK->close();

        return [
            'id_pasien' => $idPasien,
            'no_rm' => $noRm,
            'nik' => $nik,
            'id_kunjungan' => $idKunjungan,
            'nomor_antrean' => $noAntrean,
        ];
    }
}
