<?php

namespace Tests\Browser\Support;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;
use Facebook\WebDriver\WebDriverWait;
use PHPUnit\Framework\TestCase;

abstract class BasePortalTestCase extends TestCase
{
    protected ?RemoteWebDriver $driver = null;
    protected ?\mysqli $db = null;
    protected string $baseUrl = 'http://localhost/Capstone-klinik';
    protected string $webDriverUrl = 'http://localhost:9515';

    /** @var int[] */
    protected array $createdPasienIds = [];

    protected string $tcId = '';
    protected string $modul = '';
    protected string $pic = 'Nayla';
    protected string $skenario = '';
    protected string $precondition = '';
    protected string $expectedResult = '';
    protected string $catatan = 'Positive Case';
    protected array $plannedSteps = [];
    protected array $executedSteps = [];
    protected array $inputData = [];
    protected float $startedAt = 0.0;
    protected bool $resultLogged = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startedAt = microtime(true);
        $this->baseUrl = rtrim(getenv('APP_BASE_URL') ?: 'http://localhost/Capstone-klinik', '/');
        $this->webDriverUrl = getenv('WEBDRIVER_URL') ?: 'http://localhost:9515';

        $this->ensureDirectories();
        $this->connectDatabase();
        $this->startBrowser();
    }

    protected function ensureDirectories(): void
    {
        $baseDir = dirname(__DIR__);
        foreach (['logs', 'screenshots', 'reports'] as $sub) {
            $dir = $baseDir . DIRECTORY_SEPARATOR . $sub;
            if (!is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
        }
    }

    protected function connectDatabase(): void
    {
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @mysqli_connect('127.0.0.1', 'root', '', 'rekam_medis');
        if (!$conn) {
            $conn = @mysqli_connect('localhost', 'root', '', 'rekam_medis');
        }
        if (!$conn) {
            $conn = @mysqli_connect('127.0.0.1', 'root', '', 'rekam_medis_tes');
        }
        if (!$conn) {
            $this->fail('Gagal koneksi ke database MySQL XAMPP: ' . mysqli_connect_error());
        }
        $this->db = $conn;
    }

    protected function startBrowser(): void
    {
        $browser = strtolower(getenv('BROWSER_NAME') ?: 'edge');

        if ($browser === 'chrome') {
            $options = new ChromeOptions();
            $options->addArguments([
                '--start-maximized',
                '--window-size=1366,768',
                '--disable-gpu',
                '--no-sandbox',
            ]);
            $caps = DesiredCapabilities::chrome();
            $caps->setCapability(ChromeOptions::CAPABILITY, $options);
        } else {
            $caps = DesiredCapabilities::microsoftEdge();
            $caps->setCapability('ms:edgeOptions', [
                'args' => [
                    '--start-maximized',
                    '--window-size=1366,768',
                    '--disable-gpu',
                    '--no-sandbox',
                ],
            ]);
        }

        $this->driver = RemoteWebDriver::create($this->webDriverUrl, $caps, 30000, 30000);
        $this->driver->manage()->timeouts()->implicitlyWait(5);
    }

    protected function waitUntil(int $seconds = 10): WebDriverWait
    {
        return new WebDriverWait($this->driver, $seconds);
    }

    protected function visualPause(int $milliseconds = 400): void
    {
        usleep($milliseconds * 1000);
    }

    protected function addStep(string $description): void
    {
        $this->executedSteps[] = '[' . date('H:i:s') . '] ' . $description;
    }

    protected function setDateInput(string $cssSelector, string $isoDate): void
    {
        $el = $this->driver->findElement(WebDriverBy::cssSelector($cssSelector));
        $this->driver->executeScript(
            "arguments[0].value = arguments[1]; arguments[0].dispatchEvent(new Event('input', {bubbles:true})); arguments[0].dispatchEvent(new Event('change', {bubbles:true}));",
            [$el, $isoDate]
        );
    }

    protected function createTestPatientFixture(array $overrides = []): array
    {
        $suffix = substr((string)time(), -4) . random_int(10, 99);
        $data = array_merge([
            'no_rm'              => 'RM-TST' . $suffix,
            'nik'                => '3200000000' . str_pad($suffix, 6, '0', STR_PAD_LEFT),
            'nama_lengkap'       => 'Pasien Automated Test ' . $suffix,
            'tanggal_lahir'      => '1995-08-17',
            'gender'             => 'Perempuan',
            'alamat'             => 'Jl. Uji Otomatis No. 10, Bandung',
            'no_hp'              => '089900' . $suffix,
            'password'           => '17081995',
            'riwayat_penyakit'   => 'Tidak Ada Alergi Obat',
            'golongan_darah'     => 'A Rh+',
            'status_bpjs'        => 'BPJS AKTIF • MANDIRI',
            'id_akun'            => 'USR-TST' . $suffix,
            'durasi_gejala'      => '± 3 Hari',
            'kategori_prioritas' => 'Rawat Jalan Reguler',
            'rujukan_poli'       => 'Poli Umum',
            'detail_keluhan'     => 'Nyeri ringan pada gigi geraham kanan sejak 3 hari lalu.',
            'keluhan_kunjungan'  => 'Kontrol Sakit Gigi Uji Otomatis',
            'diagnosa'           => 'Karies Gigi Uji',
            'terapi_penanganan'  => 'Paracetamol 500mg 3x1',
            'status_antrean'     => 'Menunggu',
        ], $overrides);

        $stmt = $this->db->prepare(
            "INSERT INTO pasien (no_rm, nik, nama_lengkap, tanggal_lahir, gender, alamat, no_hp, password, riwayat_penyakit, golongan_darah, status_bpjs, id_akun, durasi_gejala, kategori_prioritas, rujukan_poli, detail_keluhan)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param(
            'ssssssssssssssss',
            $data['no_rm'],
            $data['nik'],
            $data['nama_lengkap'],
            $data['tanggal_lahir'],
            $data['gender'],
            $data['alamat'],
            $data['no_hp'],
            $data['password'],
            $data['riwayat_penyakit'],
            $data['golongan_darah'],
            $data['status_bpjs'],
            $data['id_akun'],
            $data['durasi_gejala'],
            $data['kategori_prioritas'],
            $data['rujukan_poli'],
            $data['detail_keluhan']
        );
        if (!$stmt->execute()) {
            $this->fail('Gagal membuat fixture pasien uji: ' . $stmt->error);
        }
        $pasienId = (int)$this->db->insert_id;
        $stmt->close();
        $this->createdPasienIds[] = $pasienId;
        $data['id_pasien'] = $pasienId;

        $stmtK = $this->db->prepare(
            "INSERT INTO kunjungan (id_pasien, nomor_antrean, poli_tujuan, loket_meja, keluhan, diagnosa, terapi_penanganan, status_antrean, tanggal_kunjungan)
             VALUES (?, ?, 'Ruangan Pemeriksaan', 'Ruangan Pemeriksaan', ?, ?, ?, ?, NOW())"
        );
        $noAntre = 'T-' . substr($suffix, -3);
        $stmtK->bind_param(
            'isssss',
            $pasienId,
            $noAntre,
            $data['keluhan_kunjungan'],
            $data['diagnosa'],
            $data['terapi_penanganan'],
            $data['status_antrean']
        );
        if (!$stmtK->execute()) {
            $this->fail('Gagal membuat fixture kunjungan uji: ' . $stmtK->error);
        }
        $data['id_kunjungan'] = (int)$this->db->insert_id;
        $stmtK->close();

        return $data;
    }

    protected function loginViaBrowser(string $identifier, string $tanggalLahir, string $password, bool $useWaTab = true): void
    {
        $this->driver->get($this->baseUrl . '/login.php');
        $this->waitUntil()->until(
            WebDriverExpectedCondition::visibilityOfElementLocated(WebDriverBy::id('inputIdentifier'))
        );

        if ($useWaTab) {
            $this->driver->findElement(WebDriverBy::id('tabWA'))->click();
            $this->visualPause(250);
        }

        $idInput = $this->driver->findElement(WebDriverBy::id('inputIdentifier'));
        $idInput->clear();
        $idInput->sendKeys($identifier);

        $this->setDateInput('input[name="tanggal_lahir"]', $tanggalLahir);

        $pwdInput = $this->driver->findElement(WebDriverBy::id('inputPassword'));
        $pwdInput->clear();
        $pwdInput->sendKeys($password);
        $this->visualPause(300);

        $this->driver->findElement(WebDriverBy::cssSelector('button[name="login"]'))->click();
    }

    protected function captureScreenshot(string $filename): string
    {
        $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'screenshots' . DIRECTORY_SEPARATOR . $filename;
        if ($this->driver) {
            $this->driver->takeScreenshot($path);
        }
        return '../screenshots/' . $filename;
    }

    protected function recordOutcome(string $status, string $actualResult, string $keterangan, string $screenshotRelPath): void
    {
        $this->resultLogged = true;
        $duration = round(microtime(true) - $this->startedAt, 2);

        $payload = [
            'id'             => $this->tcId,
            'modul'          => $this->modul,
            'pic'            => $this->pic,
            'skenario'       => $this->skenario,
            'precondition'   => $this->precondition,
            'steps'          => $this->plannedSteps,
            'executed_steps' => $this->executedSteps,
            'input'          => $this->inputData,
            'expected'       => $this->expectedResult,
            'actual'         => $actualResult,
            'status'         => $status,
            'keterangan'     => $keterangan,
            'catatan'        => $this->catatan,
            'tanggal_uji'    => date('Y-m-d H:i:s'),
            'duration_sec'   => $duration,
            'screenshot'     => $screenshotRelPath,
        ];

        $logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs';
        file_put_contents(
            $logDir . DIRECTORY_SEPARATOR . $this->tcId . '.json',
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        $line = sprintf(
            "[%s] %s | %s | PIC: %s | %s (%.2fs) - %s\n",
            date('Y-m-d H:i:s'),
            $this->tcId,
            $this->modul,
            $this->pic,
            $status,
            $duration,
            $actualResult
        );
        file_put_contents($logDir . DIRECTORY_SEPARATOR . 'execution.log', $line, FILE_APPEND);
    }

    protected function onNotSuccessfulTest(\Throwable $t): never
    {
        if (!$this->resultLogged && !empty($this->tcId)) {
            $shot = '';
            try {
                if ($this->driver) {
                    $shot = $this->captureScreenshot($this->tcId . '_failed.png');
                }
            } catch (\Throwable $ignore) {
            }
            $this->recordOutcome(
                'FAILED',
                'Pengujian gagal pada assertion/eksekusi: ' . $t->getMessage(),
                'Terdapat ketidaksesuaian antara Expected Result dan Actual Result: ' . $t->getMessage(),
                $shot
            );
        }
        parent::onNotSuccessfulTest($t);
    }

    protected function tearDown(): void
    {
        if ($this->db && !empty($this->createdPasienIds)) {
            foreach ($this->createdPasienIds as $pid) {
                $pid = (int)$pid;
                if ($pid > 0) {
                    @mysqli_query($this->db, "DELETE FROM kunjungan WHERE id_pasien = $pid");
                    @mysqli_query($this->db, "DELETE FROM pasien WHERE id_pasien = $pid");
                }
            }
        }
        if ($this->driver) {
            try {
                $this->driver->quit();
            } catch (\Throwable $ignore) {
            }
            $this->driver = null;
        }
        if ($this->db) {
            @mysqli_close($this->db);
            $this->db = null;
        }
        parent::tearDown();
    }
}
