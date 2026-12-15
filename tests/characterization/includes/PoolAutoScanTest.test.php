<?php
// tests/characterization/includes/PoolAutoScanTest.test.php
//
// A document is read by AI scan on the server as soon as it lands in the pool, however it arrived, so Bilagsmatch finds it
// without "Opdatér alle" (Rotary's report: "Bilags-match virker fortsat ikke uden man først går ind i bilag og laver en opdater alle").
//
// The entry points run for real in a child process (support/run_pool_auto_scan.php): the folder sync the pool page, the
// kassekladde and Bilagsmatch call (includes/poolFolderSync.php), fetchbilagsmatch.php, "Flyt til pulje" (moveDoc.php), a browser
// upload with AI scan off (poolUploadIngest()) and extractInvoiceHandler.php. Only the extraction service is stubbed.
//
// The tenant is brought to the state a login leaves it in: the pool columns opdat_5.0.php adds, then (when the code has it)
// pool_scan_schema() from the end of includes/betweenUpdates.php.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261130 CL/LH Created.
// 20261202 CL/LH A company without norm_amount and manually_edited opens and reads; the scan waits while one is missing.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class PoolAutoScanTest extends CharacterizationTestCase
{
    private static string $pool = '';
    private static string $tenantFolder = '';
    private string $calls = '';
    private static int $seq = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // As opdat_5.0.php leaves pool_files and pool_capture_log on PostgreSQL
        foreach ([
            'norm_amount NUMERIC(15,3)', 'manually_edited BOOLEAN NOT NULL DEFAULT false', 'source_sha256 char(64)',
            'vendor_name text', 'vendor_cvr varchar(20)', 'vendor_iban varchar(40)', 'vendor_konto_id integer',
            'vendor_score numeric(4,3)', 'vendor_match varchar(10)', 'archived TIMESTAMP NULL', 'archived_by INTEGER NULL',
            'capture_raw TEXT NULL', 'capture_values TEXT NULL', 'captured TIMESTAMP NULL',
        ] as $column) {
            self::rows("ALTER TABLE pool_files ADD COLUMN IF NOT EXISTS $column");
        }
        self::rows('CREATE UNIQUE INDEX IF NOT EXISTS pool_files_filename_uidx ON pool_files (filename)');
        self::rows("CREATE TABLE IF NOT EXISTS pool_capture_log (id SERIAL PRIMARY KEY, kind VARCHAR(12) NOT NULL, filename VARCHAR(255),
            content_hash VARCHAR(64), source_id INTEGER, field VARCHAR(20), raw_value TEXT, norm_value TEXT, final_value TEXT,
            kreditor_cvr VARCHAR(20), data TEXT, comment TEXT, user_id INTEGER, user_name VARCHAR(80), created TIMESTAMP NOT NULL,
            sent TIMESTAMP NULL, attempts INTEGER NOT NULL DEFAULT 0, next_attempt TIMESTAMP NULL, claim VARCHAR(32), claimed TIMESTAMP NULL, last_error TEXT)");
        // includes/betweenUpdates.php ends with pool_scan_schema() (absent before this change, which is what the RED run shows)
        $schemaFile = dirname(__DIR__, 3) . '/includes/structure/poolScanSchema.php';
        if (is_file($schemaFile)) {
            self::runSchemaStep($schemaFile);
        }
        $repo = dirname(__DIR__, 3);
        // The documents root includes/documents.php and poolFolderSync.php pick
        $root = file_exists("$repo/owncloud") ? "$repo/owncloud" : (file_exists("$repo/documents") && !file_exists("$repo/bilag") ? "$repo/documents" : "$repo/bilag");
        self::$tenantFolder = $root . '/' . CharacterizationEnv::testDb();
        self::$pool = self::$tenantFolder . '/pulje';
        if (!is_dir(self::$pool) && !mkdir(self::$pool, 0777, true)) {
            self::fail('could not create ' . self::$pool);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$tenantFolder !== '' && is_dir(self::$tenantFolder)) {
            exec('rm -rf ' . escapeshellarg(self::$tenantFolder));
        }
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        // Every test starts with an empty pool and a fresh call log
        self::rows('DELETE FROM pool_files');
        self::rows('DELETE FROM documents');
        foreach (glob(self::$pool . '/*') ?: [] as $file) {
            unlink($file);
        }
        $this->calls = tempnam(sys_get_temp_dir(), 'poolscan');
        // The folder sync's full pass is otherwise skipped for 10 minutes after the last one
        self::rows("DELETE FROM settings WHERE var_name = 'skip_sync' AND var_grp = 'docs'");
    }

    protected function tearDown(): void
    {
        if ($this->calls !== '' && is_file($this->calls)) {
            unlink($this->calls);
        }
    }

    /**
     * Runs pool_scan_schema() on the test tenant in a child, as the login does.
     * $capitals: the rows come back with capital keys, as MySQL 8 gives information_schema's. Returns the ALTERs it ran.
     *
     * @return list<string>
     */
    private static function runSchemaStep(string $schemaFile, bool $capitals = false): array
    {
        $script = tempnam(sys_get_temp_dir(), 'poolschema') . '.php';
        $db = CharacterizationEnv::testDb();
        file_put_contents($script, '<?php
            $GLOBALS["db_type"] = "postgresql";
            $c = pg_connect(' . var_export('host=' . CharacterizationEnv::pgHost() . ' user=' . CharacterizationEnv::pgUser() . ' password=' . CharacterizationEnv::pgPass() . ' dbname=' . $db, true) . ');
            function db_select($q, $s = "") { $r = pg_query($GLOBALS["c"], $q); if ($r === false) { throw new RuntimeException(pg_last_error($GLOBALS["c"])); } return $r; }
            function db_modify($q, $s = "") { fwrite(STDERR, $q . "\n"); db_select($q); return "0\tquery accepted"; }
            function db_fetch_array($r) { $row = pg_fetch_assoc($r); return ($row && ' . var_export($capitals, true) . ') ? array_change_key_case($row, CASE_UPPER) : $row; }
            $GLOBALS["c"] = $c;
            require ' . var_export($schemaFile, true) . ';
            pool_scan_schema();
            echo "ok\n";
        ');
        $res = CharacterizationEnv::runChild($script);
        unlink($script);
        if (trim($res['stdout']) !== 'ok') {
            self::fail("pool_scan_schema() failed: {$res['stdout']} {$res['stderr']}");
        }
        return array_values(array_filter(explode("\n", $res['stderr']), fn($line) => str_starts_with($line, 'ALTER')));
    }

    /** A small PDF with unique content (the pool refuses a second copy of the same content). */
    private function pdf(string $name, ?string $dir = null, ?int $mtime = null): string
    {
        $path = ($dir ?? self::$pool) . '/' . $name;
        file_put_contents($path, "%PDF-1.4\n% test document " . $name . ' ' . (++self::$seq) . ' ' . bin2hex(random_bytes(8)) . "\n%%EOF\n");
        touch($path, $mtime ?? strtotime('2026-01-05 08:00:00'));
        return $path;
    }

    /** The stubbed service's answer for an invoice. */
    private static function invoice(string $amount, string $date, string $number): array
    {
        return ['http_code' => 200, 'response' => ['status' => 'success', 'extracted_data' => [
            'total_amount' => $amount, 'invoice_date' => $date, 'invoice_number' => $number,
            'vendor' => 'Testleverandør ApS', 'currency' => 'DKK',
        ]]];
    }

    /**
     * @param array<string,mixed> $options
     * @return array{answer: ?array, output: string, warnings: list<string>, stdout: string}
     */
    private function drive(string $mode, array $options = []): array
    {
        $options += ['calls' => $this->calls, 'answers' => []];
        $res = CharacterizationEnv::runChild(__DIR__ . '/support/run_pool_auto_scan.php', [$mode, CharacterizationEnv::sessionId(), json_encode($options)]);
        if ($res['exit'] === 255 || str_contains($res['stderr'] . $res['stdout'], 'Fatal error')) {
            $this->fail("run_pool_auto_scan.php $mode crashed (exit {$res['exit']}).\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
        }
        $lines = array_values(array_filter(explode("\n", trim($res['stdout'])), 'strlen'));
        if ($mode === 'extract') {
            return ['answer' => json_decode((string)end($lines), true), 'output' => '', 'warnings' => [], 'stdout' => $res['stdout']];
        }
        $last = json_decode((string)end($lines), true);
        $this->assertIsArray($last, "runner gave no result line.\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
        // poolFolderSync.php prints its answer straight to stdout, ahead of the runner's line
        $answer = ($mode === 'sync' && count($lines) > 1) ? json_decode($lines[0], true) : json_decode($last['output'], true);
        return ['answer' => $answer, 'output' => $last['output'], 'warnings' => $last['warnings'], 'stdout' => $res['stdout']];
    }

    /** @return list<string> the documents the service was asked to read */
    private function serviceCalls(): array
    {
        return array_values(array_filter(explode("\n", (string)file_get_contents($this->calls)), 'strlen'));
    }

    private function poolRow(string $filename): ?array
    {
        return self::one('SELECT * FROM pool_files WHERE filename = $1', [$filename]);
    }

    private function assertRead(string $filename, string $amount, float $norm, string $date): void
    {
        $row = $this->poolRow($filename);
        $this->assertNotNull($row, "$filename has a pool row");
        $this->assertSame($amount, $row['amount'], "$filename: amount as read");
        $this->assertEqualsWithDelta($norm, (float)$row['norm_amount'], 0.001, "$filename: norm_amount, what Bilagsmatch scores on");
        $this->assertSame($date, substr((string)$row['file_date'], 0, 10), "$filename: file_date is the invoice date, not the file's");
        $this->assertNotNull($row['captured'], "$filename: the reading's snapshot is stored");
    }

    /** @return list<array<string,mixed>> Bilagsmatch's suggestions for the journal */
    private function suggestions(int $kladdeId): array
    {
        $result = $this->drive('fetch', ['kladde_id' => $kladdeId]);
        $this->assertIsArray($result['answer'], "fetchbilagsmatch.php answers JSON: {$result['stdout']}");
        return $result['answer'];
    }

    public function test_a_mailed_document_is_read_when_the_kassekladde_opens_and_bilagsmatch_finds_it(): void
    {
        $this->pdf('Mail-Faktura.pdf');
        $answers = ['Mail-Faktura' => self::invoice('1.250,00', '2026-11-20', 'F-77')];
        $kladdeId = self::$fx->kladde([['amount' => 1250.00, 'transdate' => '2026-11-21', 'tekst' => 'Husleje november', 'bilag' => 41]]);

        // The kassekladde's background call: no wait, the reading runs after the answer
        $sync = $this->drive('sync', ['answers' => $answers]);

        $this->assertSame([], $sync['warnings']);
        $this->assertRead('Mail-Faktura.pdf', '1.250,00', 1250.0, '2026-11-20');
        $this->assertSame(['Mail-Faktura'], $this->serviceCalls(), 'read once');
        $found = array_values(array_filter($this->suggestions($kladdeId), fn($m) => $m['filename'] === 'Mail-Faktura.pdf'));
        $this->assertCount(1, $found, 'Bilagsmatch suggests the mailed document without "Opdatér alle"');
        $this->assertGreaterThanOrEqual(30, (int)$found[0]['score']);
    }

    public function test_a_document_found_between_full_syncs_is_read(): void
    {
        // Inside the 10-minute window only checkIfAllPoolFilesAreInDatabase() looks at the folder
        $this->drive('sync', ['cookie' => ['autoExtract' => '0']]);
        $this->pdf('Mellem.pdf', null, time() + 5);
        touch(self::$pool, time() + 5);
        self::rows("UPDATE settings SET var_value = $1 WHERE var_name = 'skip_sync' AND var_grp = 'docs'", [(string)time()]);

        $this->drive('sync', ['answers' => ['Mellem' => self::invoice('1.999,95', '2026-11-27', 'M-2')]]);

        $this->assertRead('Mellem.pdf', '1.999,95', 1999.95, '2026-11-27');
    }

    public function test_bilagsmatch_reads_new_documents_before_its_answer(): void
    {
        $this->pdf('Ventende.pdf');
        $answers = ['Ventende' => self::invoice('480,00', '2026-11-18', 'V-1')];

        $sync = $this->drive('sync', ['answers' => $answers, 'post' => ['wait' => '1']]);

        $this->assertSame(1, $sync['answer']['read'] ?? null, 'read before the answer');
        $this->assertSame(0, $sync['answer']['unread'] ?? null);
        $this->assertTrue($sync['answer']['changed'] ?? false);
        $this->assertRead('Ventende.pdf', '480,00', 480.0, '2026-11-18');
    }

    public function test_a_document_moved_back_to_the_pool_is_read(): void
    {
        $kladdeId = self::$fx->kladde([['amount' => 310.00, 'transdate' => '2026-11-10', 'tekst' => 'Kontorartikler', 'bilag' => 7]]);
        $lineId = (int)self::one('SELECT id FROM kassekladde WHERE kladde_id = $1', [$kladdeId])['id'];
        // Where insertDoc.php puts a journal line's document: <root>/<db>/finance/<kladde>/<line>
        $folder = self::$tenantFolder . "/finance/$kladdeId/$lineId";
        if (!is_dir($folder)) {
            mkdir($folder, 0777, true);
        }
        $this->pdf('Flyttet.pdf', $folder);
        self::rows("INSERT INTO documents (filename, filepath, source, source_id, timestamp, user_id) VALUES ('Flyttet.pdf', $1, 'kassekladde', $2, $3, 0)",
            ["/finance/$kladdeId/$lineId", $lineId, (string)time()]);
        // The link listDocs.php gives "Flyt til pulje", relative to includes/
        $relative = '../' . basename(dirname(self::$tenantFolder)) . '/' . CharacterizationEnv::testDb() . "/finance/$kladdeId/$lineId/Flyttet.pdf";

        $this->drive('move', ['moveDoc' => $relative, 'sourceId' => $lineId, 'kladde_id' => $kladdeId]);
        $this->assertFileExists(self::$pool . '/Flyttet.pdf', 'moved to the pool');
        $this->drive('sync', ['answers' => ['Flyttet' => self::invoice('310,00', '2026-11-09', 'K-3')]]);

        $this->assertRead('Flyttet.pdf', '310,00', 310.0, '2026-11-09');
    }

    public function test_an_upload_with_ai_scan_off_is_read_later(): void
    {
        $source = $this->pdf('upload-source.pdf', sys_get_temp_dir());
        $upload = $this->drive('upload', ['source' => $source, 'name' => 'Kvittering.pdf', 'pool' => self::$pool]);
        unlink($source);
        $this->assertTrue($upload['answer']['success'] ?? false, "uploaded: {$upload['stdout']}");
        $name = $upload['answer']['filename'];
        $this->assertSame('', (string)$this->poolRow($name)['amount'], 'not read at upload, AI scan was off');

        $this->drive('sync', ['answers' => [pathinfo($name, PATHINFO_FILENAME) => self::invoice('62,50', '2026-11-25', '')]]);

        $this->assertRead($name, '62,50', 62.5, '2026-11-25');
    }

    public function test_the_folder_sync_keeps_the_date_of_an_info_file(): void
    {
        $this->pdf('Med-info.pdf');
        file_put_contents(self::$pool . '/Med-info.info', "Med info\n\n99,50\n12-11-2026\nI-9\n\n");

        $this->drive('sync', ['cookie' => ['autoExtract' => '0']]);

        $row = $this->poolRow('Med-info.pdf');
        $this->assertSame('2026-11-12', substr((string)$row['file_date'], 0, 10), 'the .info date, not the file mtime');
        $this->assertEqualsWithDelta(99.5, (float)$row['norm_amount'], 0.001);
        $this->assertSame([], $this->serviceCalls(), 'a document with an amount is read already');
    }

    public function test_a_failed_reading_waits_and_stops_after_three_tries(): void
    {
        $this->pdf('Ulaeselig.pdf');
        $failing = ['Ulaeselig' => ['http_code' => 503, 'response' => ['status' => 'error']]];

        $this->drive('sync', ['answers' => $failing]);
        $row = $this->poolRow('Ulaeselig.pdf');
        $this->assertSame('1', (string)$row['scan_attempts']);
        $this->assertNull($row['scan_lease'], 'the lease ends with the try');
        $this->assertNotNull(self::one("SELECT id FROM pool_files WHERE filename = 'Ulaeselig.pdf' AND scan_after > CURRENT_TIMESTAMP + INTERVAL '10 minutes'"), 'next try in about 15 minutes');

        $this->drive('sync', ['answers' => $failing]);
        $this->assertCount(1, $this->serviceCalls(), 'not tried again before its time');

        for ($try = 2; $try <= 4; $try++) {
            self::rows("UPDATE pool_files SET scan_after = CURRENT_TIMESTAMP - INTERVAL '1 minute' WHERE filename = 'Ulaeselig.pdf'");
            $this->drive('sync', ['answers' => $failing]);
        }
        $this->assertCount(3, $this->serviceCalls(), 'three tries in all');
        $this->assertSame('3', (string)$this->poolRow('Ulaeselig.pdf')['scan_attempts']);
    }

    public function test_a_document_is_read_once(): void
    {
        $this->pdf('En-gang.pdf');
        $this->pdf('Optaget.pdf');
        $answers = ['En-gang' => self::invoice('100,00', '2026-11-02', 'E-1'), 'Optaget' => self::invoice('200,00', '2026-11-03', 'O-1')];
        // Another request is reading Optaget.pdf: the full sync gives it its row first, then it is leased
        $this->drive('sync', ['cookie' => ['autoExtract' => '0']]);
        self::rows("UPDATE pool_files SET scan_lease = CURRENT_TIMESTAMP + INTERVAL '4 minutes' WHERE filename = 'Optaget.pdf'");

        $this->drive('sync', ['answers' => $answers]);
        $this->drive('sync', ['answers' => $answers]);

        $this->assertSame(['En-gang'], $this->serviceCalls(), 'read once; the leased document is left to its reader');
        $this->assertSame('', (string)$this->poolRow('Optaget.pdf')['amount']);
    }

    public function test_the_page_reading_its_new_arrivals_is_left_to_it(): void
    {
        $this->pdf('Sidens.pdf');
        $answers = ['Sidens' => self::invoice('75,00', '2026-11-04', 'S-1')];

        $sync = $this->drive('sync', ['answers' => $answers, 'post' => ['arrivalRead' => '1']]);

        // master (SST-930): the answer lists it for the page, which reads it; without SST-930 the list is empty and the server reads it
        if (in_array('Sidens.pdf', $sync['answer']['added'] ?? [], true)) {
            $this->assertSame([], $this->serviceCalls(), 'the server leaves the arrival to the page');
        } else {
            $this->assertSame(['Sidens'], $this->serviceCalls());
        }
    }

    public function test_documents_from_before_the_update_wait_for_aflaes_nu(): void
    {
        $this->pdf('Gammel.pdf');
        $this->drive('sync', ['cookie' => ['autoExtract' => '0']]);
        self::rows("UPDATE pool_files SET scan_queued = NULL WHERE filename = 'Gammel.pdf'");
        $answers = ['Gammel' => self::invoice('900,00', '2026-10-30', 'G-1')];

        $auto = $this->drive('sync', ['answers' => $answers, 'post' => ['wait' => '1']]);
        $this->assertSame([], $this->serviceCalls(), 'not read automatically');
        $this->assertSame(1, $auto['answer']['unread'] ?? null, 'Bilagsmatch says one document is unread');

        $manual = $this->drive('sync', ['answers' => $answers, 'post' => ['wait' => '1', 'manual' => '1'], 'cookie' => ['autoExtract' => '0']]);
        $this->assertSame(1, $manual['answer']['read'] ?? null, '"Aflæs nu" reads it, as "Opdatér alle" would');
        $this->assertSame(0, $manual['answer']['unread'] ?? null);
        $this->assertRead('Gammel.pdf', '900,00', 900.0, '2026-10-30');
    }

    public function test_nothing_is_read_automatically_with_ai_scan_off(): void
    {
        $this->pdf('Slukket.pdf');

        $this->drive('sync', ['answers' => ['Slukket' => self::invoice('10,00', '2026-11-01', 'X')], 'cookie' => ['autoExtract' => '0'], 'post' => ['wait' => '1']]);

        $this->assertSame([], $this->serviceCalls());
        $this->assertSame('0', (string)$this->poolRow('Slukket.pdf')['scan_attempts']);
    }

    public function test_the_scan_icon_does_not_read_a_document_the_server_is_reading(): void
    {
        $this->pdf('Laeses.pdf');
        $this->drive('sync', ['cookie' => ['autoExtract' => '0']]);
        self::rows("UPDATE pool_files SET scan_lease = CURRENT_TIMESTAMP + INTERVAL '4 minutes' WHERE filename = 'Laeses.pdf'");

        $extract = $this->drive('extract', ['file' => 'Laeses.pdf', 'answers' => ['Laeses' => self::invoice('1,00', '2026-11-01', 'L')]]);

        $this->assertFalse($extract['answer']['success'] ?? true, "refused: {$extract['stdout']}");
        $this->assertSame([], $this->serviceCalls());
    }

    public function test_the_scan_icon_reads_and_ends_its_lease(): void
    {
        $this->pdf('Ikon.pdf');
        $this->drive('sync', ['cookie' => ['autoExtract' => '0']]);

        $extract = $this->drive('extract', ['file' => 'Ikon.pdf', 'answers' => ['Ikon' => self::invoice('55,00', '2026-11-06', 'I-1')]]);

        $this->assertTrue($extract['answer']['success'] ?? false, $extract['stdout']);
        $this->assertSame(['Ikon'], $this->serviceCalls());
        $row = $this->poolRow('Ikon.pdf');
        $this->assertNull($row['scan_lease']);
        $this->assertNotNull($row['captured'], 'read: the server will not read it again');
    }

    public function test_a_company_without_the_snapshot_columns_still_reads(): void
    {
        // A company made at 5.1 never ran opdat_5.0.php's capture step: no pool_files.captured, no pool_capture_log
        self::rows('ALTER TABLE pool_files DROP COLUMN capture_raw, DROP COLUMN capture_values, DROP COLUMN captured');
        self::rows('ALTER TABLE pool_capture_log RENAME TO pool_capture_log_hidden');
        try {
            $this->pdf('Ny-virksomhed.pdf');
            $this->drive('sync', ['answers' => ['Ny-virksomhed' => self::invoice('640,00', '2026-11-19', 'N-1')]]);
            $row = $this->poolRow('Ny-virksomhed.pdf');
            $this->assertSame('640,00', $row['amount']);
            $this->assertSame('0', (string)$row['scan_queued'], 'done');
            $this->drive('sync', ['answers' => ['Ny-virksomhed' => self::invoice('640,00', '2026-11-19', 'N-1')]]);
            $this->assertCount(1, $this->serviceCalls(), 'not read again');
        } finally {
            self::rows('ALTER TABLE pool_capture_log_hidden RENAME TO pool_capture_log');
            self::rows('ALTER TABLE pool_files ADD COLUMN capture_raw TEXT NULL, ADD COLUMN capture_values TEXT NULL, ADD COLUMN captured TIMESTAMP NULL');
        }
    }

    public function test_a_document_replaced_while_it_is_read_keeps_its_own_data(): void
    {
        $this->pdf('Erstattet.pdf');

        $this->drive('sync', ['answers' => ['Erstattet' => self::invoice('333,00', '2026-11-11', 'E-9')], 'replaceDuring' => 'Erstattet']);

        $row = $this->poolRow('Erstattet.pdf');
        $this->assertSame('Ny', $row['subject'], 'the new row is the one left');
        $this->assertSame('', (string)$row['amount'], 'the first document\'s amount is not given to the new one');
        $this->assertNull($row['captured']);
        $this->assertSame('1', (string)$row['scan_queued'], 'the new document waits for its own reading');
    }

    public function test_a_reading_the_save_refuses_stays_queued(): void
    {
        $this->pdf('Afvist.pdf');
        $refused = ['Afvist' => ['http_code' => 200, 'response' => ['status' => 'success', 'extracted_data' => ['total_amount' => 'ikke et beløb', 'vendor' => 'X']]]];

        $sync = $this->drive('sync', ['answers' => $refused, 'post' => ['wait' => '1']]);

        $row = $this->poolRow('Afvist.pdf');
        $this->assertSame(0, $sync['answer']['read'] ?? null);
        $this->assertSame('1', (string)$row['scan_queued'], 'not done: tried again later');
        $this->assertNotNull(self::one("SELECT id FROM pool_files WHERE filename = 'Afvist.pdf' AND scan_after > CURRENT_TIMESTAMP"));
        $this->assertSame(1, $sync['answer']['unread'] ?? null, 'still counted as unread, so "Aflæs nu" offers it');
    }

    public function test_opdater_alle_skips_a_document_the_server_read_meanwhile(): void
    {
        $this->pdf('Allerede.pdf');
        $answers = ['Allerede' => self::invoice('20,00', '2026-11-05', 'A-1')];
        $this->drive('sync', ['answers' => $answers]);
        $this->assertCount(1, $this->serviceCalls());

        $extract = $this->drive('extract', ['file' => 'Allerede.pdf', 'answers' => $answers, 'post' => ['auto' => '1']]);

        $this->assertTrue($extract['answer']['alreadyRead'] ?? false, $extract['stdout']);
        $this->assertCount(1, $this->serviceCalls(), 'not read a second time');
    }

    public function test_a_company_without_norm_amount_and_manually_edited_still_opens_and_reads(): void
    {
        // opretfunc.php makes pool_files without norm_amount and manually_edited, and a company made at 5.1 never ran opdat_5.0.php:
        // the folder check's INSERT and the scan use both, so opening the kassekladde adds them first
        self::rows('ALTER TABLE pool_files DROP COLUMN norm_amount, DROP COLUMN manually_edited');
        try {
            $this->pdf('Ny-5-1.pdf');
            $this->drive('sync', ['answers' => ['Ny-5-1' => self::invoice('640,00', '2026-11-19', 'N-2')]]);
            $this->assertRead('Ny-5-1.pdf', '640,00', 640.0, '2026-11-19');
            $have = array_column(self::rows("SELECT column_name FROM information_schema.columns WHERE table_name = 'pool_files'
                AND table_schema = current_schema() AND column_name IN ('norm_amount', 'manually_edited') ORDER BY column_name"), 'column_name');
            $this->assertSame(['manually_edited', 'norm_amount'], $have);
        } finally {
            self::rows('ALTER TABLE pool_files ADD COLUMN IF NOT EXISTS norm_amount NUMERIC(15,3), ADD COLUMN IF NOT EXISTS manually_edited BOOLEAN NOT NULL DEFAULT false');
        }
    }

    public function test_the_scan_waits_while_norm_amount_or_manually_edited_is_missing(): void
    {
        // A company whose login added scan_queued before this fix but not the other two: the scan leaves it alone until its next login
        self::rows('ALTER TABLE pool_files DROP COLUMN manually_edited');
        try {
            $this->pdf('Vent.pdf');
            $this->drive('cron', ['db' => CharacterizationEnv::testDb(), 'answers' => ['Vent' => self::invoice('10,00', '2026-11-19', 'V-1')]]);
            $this->assertCount(0, $this->serviceCalls(), 'not read without manually_edited');
        } finally {
            self::rows('ALTER TABLE pool_files ADD COLUMN IF NOT EXISTS manually_edited BOOLEAN NOT NULL DEFAULT false');
        }
    }

    public function test_a_half_done_migration_is_completed(): void
    {
        self::rows('ALTER TABLE pool_files ALTER COLUMN scan_queued DROP DEFAULT');
        self::runSchemaStep(dirname(__DIR__, 3) . '/includes/structure/poolScanSchema.php');

        self::rows("INSERT INTO pool_files (filename, file_date) VALUES ('Efter.pdf', '2026-11-30')");
        $this->assertSame('1', (string)$this->poolRow('Efter.pdf')['scan_queued']);
    }

    public function test_the_fast_folder_check_keeps_an_info_file(): void
    {
        $this->drive('sync', ['cookie' => ['autoExtract' => '0']]);
        $this->pdf('Hurtig.pdf', null, time() + 5);
        file_put_contents(self::$pool . '/Hurtig.info', "Hurtig leverandør\n\n415,00\n03-11-2026\nH-4\n");
        touch(self::$pool, time() + 5);
        self::rows("UPDATE settings SET var_value = $1 WHERE var_name = 'skip_sync' AND var_grp = 'docs'", [(string)time()]);

        $this->drive('sync', ['answers' => ['Hurtig' => self::invoice('1,00', '2026-01-01', 'X')]]);

        $row = $this->poolRow('Hurtig.pdf');
        $this->assertSame('415,00', $row['amount']);
        $this->assertSame('2026-11-03', substr((string)$row['file_date'], 0, 10));
        $this->assertSame('H-4', $row['invoice_number']);
        $this->assertSame([], $this->serviceCalls(), 'the .info file gave the amount');
    }

    public function test_cron_reads_without_any_page(): void
    {
        $this->pdf('Natlig.pdf');

        $cron = $this->drive('cron', ['db' => CharacterizationEnv::testDb(), 'answers' => ['Natlig' => self::invoice('2.400,00', '2026-11-29', 'C-1')]]);

        $this->assertStringContainsString('1 documents read', $cron['output'], $cron['stdout']);
        $this->assertRead('Natlig.pdf', '2.400,00', 2400.0, '2026-11-29');
    }

    public function test_a_long_invoice_number_is_cut_to_its_column(): void
    {
        $this->pdf('Langt.pdf');

        $this->drive('sync', ['answers' => ['Langt' => self::invoice('12,00', '2026-11-08', str_repeat('9', 150))]]);

        $this->assertRead('Langt.pdf', '12,00', 12.0, '2026-11-08');
        $this->assertSame(100, strlen((string)$this->poolRow('Langt.pdf')['invoice_number']));
    }

    public function test_a_reading_cut_short_by_bilagsmatch_does_not_use_a_try(): void
    {
        $this->pdf('Langsom.pdf');
        $timeout = ['Langsom' => ['http_code' => 0, 'error' => 'Operation timed out', 'errno' => 28]];

        $sync = $this->drive('sync', ['answers' => $timeout, 'post' => ['wait' => '1']]);

        $this->assertSame(0, $sync['answer']['failed'] ?? null, 'not a failed reading in the answer');
        // The background run after the answer then gives it a full try, which (the service still timing out) is the one counted
        $this->assertCount(2, $this->serviceCalls());
        $row = $this->poolRow('Langsom.pdf');
        $this->assertSame('1', (string)$row['scan_attempts'], 'the cut-short try was not counted');
        $this->assertNull($row['scan_lease']);
    }

    public function test_an_account_already_on_the_row_does_not_stop_the_save(): void
    {
        $this->pdf('Med-konto.pdf');
        $this->drive('sync', ['cookie' => ['autoExtract' => '0']]);
        // An account the year's chart has no such number for (a .info file's or an app's suggestion)
        self::rows("UPDATE pool_files SET account = '987654' WHERE filename = 'Med-konto.pdf'");

        $this->drive('cron', ['db' => CharacterizationEnv::testDb(), 'answers' => ['Med-konto' => self::invoice('77,00', '2026-11-12', 'K-7')]]);

        $this->assertRead('Med-konto.pdf', '77,00', 77.0, '2026-11-12');
        $this->assertSame('987654', $this->poolRow('Med-konto.pdf')['account'], 'left as it was');
    }

    public function test_aflaes_nu_hands_a_slow_document_to_the_background_run(): void
    {
        $this->pdf('Gammel-langsom.pdf');
        $this->drive('sync', ['cookie' => ['autoExtract' => '0']]);
        self::rows("UPDATE pool_files SET scan_queued = NULL WHERE filename = 'Gammel-langsom.pdf'");
        $timeout = ['Gammel-langsom' => ['http_code' => 0, 'error' => 'Operation timed out', 'errno' => 28]];

        $this->drive('sync', ['answers' => $timeout, 'post' => ['wait' => '1', 'manual' => '1'], 'cookie' => ['autoExtract' => '0']]);

        // The 20 seconds were too short; the run after the answer tried it with the service's full time
        $this->assertCount(2, $this->serviceCalls());
        $row = $this->poolRow('Gammel-langsom.pdf');
        $this->assertSame('1', (string)$row['scan_queued'], 'queued for the background run although it is from before the update');
        $this->assertSame('1', (string)$row['scan_attempts'], 'only the full try counted');
    }

    public function test_an_impossible_amount_is_not_saved_and_the_batch_goes_on(): void
    {
        $this->pdf('A-for-stort.pdf');
        $this->pdf('B-normal.pdf');
        $answers = [
            'A-for-stort' => self::invoice('1234567890123,45', '2026-11-02', 'S-1'),
            'B-normal' => self::invoice('88,00', '2026-11-03', 'N-1'),
        ];

        $this->drive('sync', ['answers' => $answers]);

        $this->assertSame('', (string)$this->poolRow('A-for-stort.pdf')['amount']);
        $this->assertSame('1', (string)$this->poolRow('A-for-stort.pdf')['scan_queued'], 'tried again later');
        $this->assertRead('B-normal.pdf', '88,00', 88.0, '2026-11-03');
    }

    public function test_the_migration_reads_capital_column_names_as_mysql_8_gives_them(): void
    {
        $altered = self::runSchemaStep(dirname(__DIR__, 3) . '/includes/structure/poolScanSchema.php', true);

        $this->assertSame([], $altered, 'the columns are there: nothing is added again on the next login');
    }

    public function test_a_info_file_beside_both_a_pdf_and_an_xml_of_the_same_name_is_given_to_neither(): void
    {
        $this->pdf('Dobbelt.pdf');
        file_put_contents(self::$pool . '/Dobbelt.xml', '<?xml version="1.0"?><Note>' . bin2hex(random_bytes(8)) . '</Note>');
        file_put_contents(self::$pool . '/Dobbelt.info', "Dobbelt\n\n500,00\n01-11-2026\nD-1\n");

        $this->drive('sync', ['cookie' => ['autoExtract' => '0']]);

        foreach (['Dobbelt.pdf', 'Dobbelt.xml'] as $name) {
            $row = $this->poolRow($name);
            $this->assertSame('', (string)$row['amount'], "$name does not get the other document's amount");
            $this->assertSame('', (string)$row['invoice_number']);
        }
    }

    public function test_a_document_from_before_the_update_stays_in_aflaes_nu_after_a_rejected_reading(): void
    {
        $this->pdf('Gammel-afvist.pdf');
        $this->drive('sync', ['cookie' => ['autoExtract' => '0']]);
        self::rows("UPDATE pool_files SET scan_queued = NULL WHERE filename = 'Gammel-afvist.pdf'");
        $refused = ['Gammel-afvist' => ['http_code' => 200, 'response' => ['status' => 'success', 'extracted_data' => ['total_amount' => '999.999.999.999.999,99', 'vendor' => 'X']]]];

        $manual = $this->drive('sync', ['answers' => $refused, 'post' => ['wait' => '1', 'manual' => '1'], 'cookie' => ['autoExtract' => '0']]);

        $this->assertSame(1, $manual['answer']['unread'] ?? null, 'still offered by "Aflæs nu"');
        $this->assertNull($this->poolRow('Gammel-afvist.pdf')['captured'], 'no snapshot of a reading that was not saved');
    }

    public function test_the_largest_amount_the_column_holds_is_saved(): void
    {
        $this->pdf('Stoerst.pdf');

        $this->drive('sync', ['answers' => ['Stoerst' => self::invoice('999.999.999.999,999', '2026-11-09', 'L-1')]]);

        $this->assertSame('999999999999.999', (string)$this->poolRow('Stoerst.pdf')['norm_amount']);
    }

    public function test_known_limitation_bilagsmatch_still_shows_the_unread_banner_before_the_background_reading_starts(): void
    {
        // Bilagsmatch's 20 seconds were too short: the reading goes to the background run, which starts after this answer.
        // The answer then says nothing is being read, so the dialog stops waiting; it must still say the document is unread
        // ("N bilag er ikke aflæst endnu" with "Aflæs nu").
        $this->pdf('Mellemrum.pdf');
        $timeout = ['Mellemrum' => ['http_code' => 0, 'error' => 'Operation timed out', 'errno' => 28]];

        $sync = $this->drive('sync', ['answers' => $timeout, 'post' => ['wait' => '1']]);

        $this->assertSame(0, $sync['answer']['reading'] ?? null, 'the gap: no lease while the answer is made');
        $this->assertSame(1, $sync['answer']['unread'] ?? null, 'the banner shows the document as unread');
    }
}
