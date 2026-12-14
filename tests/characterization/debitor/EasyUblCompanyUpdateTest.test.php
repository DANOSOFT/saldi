<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// tests/characterization/debitor/EasyUblCompanyUpdateTest.test.php
//
// SST-865: before an invoice is sent, debitor/api.php getInvoicesOrder() updates the company at
// EasyUBL once (until settings easyUBL/updatedCompany is set). When EasyUBL refused the update with
// hasEndpointPeppol false ("CVR is already registered in Semantics elsewhere"), the send stopped with
// die() and no log was written, so every later send stopped the same way.
//
// getInvoicesOrder() and updateCompany() live in a page script that talks to EasyUBL, so the two
// blocks are lifted out of the source and run here: the database calls and updateCompany() are
// swapped for a fake, and die() becomes an exception the test can see. No database, no network.
//
// History:
// 20261110 CL/MJ SST-865 Created.
// 20261111 CL/MJ SST-865 The refusal log leaves out the contact and bank details (CodeRabbit).
// 20261118 CL/MMR SST-1003 The other error logs (failed call, NemHandel creation) leave out the contact and bank details too.
// 20261118 CL/MMR SST-1007 An answer that is not 2xx counts as a failed update.
// 20261118 CL/MMR SST-1003 Nested contact and bank details and a bare text answer are kept out of the logs too (Codex).
// 20261118 CL/MMR SST-1003 No text from EasyUBL's answer is logged, only checkable values and the kind and size of the rest (Codex).
// 20261118 CL/MMR SST-1003 Unknown keys are only counted, and codes must be 0-99999 (Codex).
// 20261118 CL/MMR SST-1003 A private number is not kept as a code in another numeric form (Codex).
// 20261118 CL/MMR SST-1003 Digits in an e-mail address do not hide a provider code (Codex).
// 20261118 CL/MMR SST-1038 The success log keeps id and hasEndpointPeppol, not the contact and bank details.
// 20261203 CL/MMR SST-1003 A LATIN9 regnskab's texts are logged readable and masked without PHP warnings, and a failed pattern writes no text (CodeRabbit, PR #1163).
//                 The NemHandel refusal log keeps the HTTP status code (CodeRabbit, PR #1163).
// 20261203 CL/SZ SST-987 (master merge): the refusal log also has the webhook key replaced (easyubl_webhook_redact(), faked here).
// 20261207 CL/SZ SST-987 (master merge): the webhook-key fake is defined in setUp(), as SST-1003's tests run the same log lines, which now call easyubl_webhook_redact().
final class EasyUblCompanyUpdateTest extends TestCase
{
    private const API = __DIR__ . '/../../../debitor/api.php';

    /** The account's webhook key in the fake settings (SST-987); the page's log files must not contain it. */
    private const WEBHOOK_KEY = 'k3y0123456789abcdef';

    private string $dir = '';

    /**
     * The log helpers (easyUblLogSafe() and friends) are defined once from api.php, as the page does.
     * easyubl_webhook_redact() is faked: the real one (includes/stdFunc/easyUblWebhookKey.php) reads the key
     * from the settings table, and there is no database here.
     */
    protected function setUp(): void
    {
        if (!function_exists('easyubl_webhook_redact')) {
            eval('function easyubl_webhook_redact($text) { return str_replace(\'' . self::WEBHOOK_KEY . '\', \'REDACTED\', (string)$text); }');
        }
        if (!function_exists('easyUblLogSafe')) {
            eval($this->lift('function createCompany(', '    /**' . "\n" . '     * The contact and bank values', '    // Update company data at EasyUBL'));
        }
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '' && is_dir($this->dir)) {
            foreach (glob($this->dir . '/temp/sst865/*') ?: array() as $file) {
                unlink($file);
            }
            @rmdir($this->dir . '/temp/sst865');
            @rmdir($this->dir . '/temp');
            @rmdir($this->dir . '/work');
            @rmdir($this->dir);
        }
    }

    /** The source between two code anchors, the first searched from $after on. */
    private function lift(string $after, string $from, string $to): string
    {
        $src = file_get_contents(self::API);
        self::assertNotFalse($src, 'could not read debitor/api.php');
        $start = strpos($src, $after);
        self::assertNotFalse($start, "anchor is gone from api.php: $after");
        $a = strpos($src, $from, $start);
        self::assertNotFalse($a, "anchor is gone from api.php: $from");
        $b = strpos($src, $to, $a);
        self::assertNotFalse($b, "end anchor is gone from api.php: $to");
        return substr($src, $a, $b - $a);
    }

    /**
     * Runs getInvoicesOrder()'s company update for a tenant with a companyID and without
     * updatedCompany, with updateCompany() answering $update.
     *
     * @return array{sent: bool, stopped: string|null, inserts: list<string>, updates: int}
     */
    private function sendWithUpdate(array $update): array
    {
        $block = $this->lift(
            'function getInvoicesOrder(',
            '$query = db_select("SELECT var_value FROM settings WHERE var_name = \'updatedCompany\'',
            '$companyID = getCompanyID();'
        );
        $code = strtr($block, array(
            'db_select(' => '$fake->select(',
            'db_num_rows(' => '$fake->numRows(',
            'db_modify(' => '$fake->modify(',
            'updateCompany()' => '$fake->updateCompany()',
            'die(' => 'throw new RuntimeException(',
        ));
        $fake = new class ($update) {
            public array $inserts = array();
            public int $updates = 0;

            public function __construct(private array $update)
            {
            }

            public function select(string $sql, string $where): string
            {
                return $sql;
            }

            /** No updatedCompany yet, a companyID already. */
            public function numRows(string $sql): int
            {
                return str_contains($sql, "'companyID'") ? 1 : 0;
            }

            public function modify(string $sql, string $where): bool
            {
                $this->inserts[] = $sql;
                return true;
            }

            public function updateCompany(): array
            {
                $this->updates++;
                return $this->update;
            }
        };
        $stopped = null;
        try {
            eval($code);
        } catch (RuntimeException $e) {
            $stopped = $e->getMessage();
        }
        return array('sent' => $stopped === null, 'stopped' => $stopped, 'inserts' => $fake->inserts, 'updates' => $fake->updates);
    }

    public function testARefusedCompanyUpdateNoLongerStopsTheInvoice(): void
    {
        $out = $this->sendWithUpdate(array(
            'success' => false,
            'message' => 'CVR is already registered in Semantics elsewhere, you have to cancel that first.',
            'response' => array('hasEndpointPeppol' => false),
        ));

        self::assertTrue($out['sent'], 'the send stopped with: ' . (string)$out['stopped']);
        self::assertSame(1, $out['updates']);
        self::assertSame(array(), $out['inserts'], 'updatedCompany stays unset, so the update is tried again next time');
    }

    public function testAFailedUpdateCallDoesNotStopTheInvoiceEither(): void
    {
        $out = $this->sendWithUpdate(array('success' => false, 'message' => 'Error updating company: Operation timed out'));

        self::assertTrue($out['sent'], 'the send stopped with: ' . (string)$out['stopped']);
        self::assertSame(array(), $out['inserts']);
    }

    public function testASuccessfulUpdateIsRecordedAsBefore(): void
    {
        $out = $this->sendWithUpdate(array('success' => true, 'companyId' => 'c-1', 'response' => array('hasEndpointPeppol' => true)));

        self::assertTrue($out['sent']);
        self::assertCount(1, $out['inserts']);
        self::assertStringContainsString("'updatedCompany', 'easyUBL', 'true'", $out['inserts'][0]);
    }

    /** The hasEndpointPeppol false branch of updateCompany() keeps EasyUBL's answer in temp/<db>/. */
    public function testARefusedUpdateLeavesEasyUblsAnswerInTemp(): void
    {
        $branch = $this->lift(
            'function updateCompany()',
            '$timestamp = date("Y-m-d-H-i-s");',
            '// Save successful response in temp folder for debugging'
        );
        $this->dir = sys_get_temp_dir() . '/sst865_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/temp/sst865', 0777, true);
        mkdir($this->dir . '/work');
        $cwd = getcwd();
        chdir($this->dir . '/work'); # the page writes to ../temp/$db
        try {
            $db = 'sst865';
            $ch = curl_init();
            $httpCode = 200;
            $data = array('name' => 'Testfirma ApS', 'cvr' => 'DK12345674', 'registerAsRecipient' => true,
                'webhookUrl' => 'https://example.test/sz/debitor/easyUBL.php?key=' . self::WEBHOOK_KEY,
                'defaultContact' => array('email' => 'bogholder@testfirma.example', 'sms' => '+4512345678'),
                'payment' => array('bankAccount' => '1234-0012345678'));
            $response = array('hasEndpointPeppol' => false, 'id' => 'c-1', 'defaultContact' => array('email' => 'bogholder@testfirma.example'));
            $result = (function () use ($branch, $db, $ch, $httpCode, $data, $response) {
                return eval($branch);
            })();
        } finally {
            chdir((string)$cwd);
        }

        self::assertFalse($result['success']);
        $logs = glob($this->dir . '/temp/sst865/Update-company-error-*.json') ?: array();
        self::assertCount(1, $logs, 'no Update-company-error file was written');
        $log = (string)file_get_contents($logs[0]);
        self::assertStringContainsString('"hasEndpointPeppol":false', $log, "EasyUBL's answer is in the file");
        self::assertStringContainsString('"registerAsRecipient":true', $log, 'and what was sent');
        self::assertStringNotContainsString('bogholder@testfirma.example', $log, 'no contact e-mail: temp/ is under the web root');
        self::assertStringNotContainsString('+4512345678', $log, 'no phone number');
        self::assertStringNotContainsString('1234-0012345678', $log, 'no bank account');
        self::assertStringNotContainsString(self::WEBHOOK_KEY, $log, 'no webhook key (SST-987)');
    }

    /** Sent data and an answer that both carry the contact and bank details. */
    private const DATA = array('name' => 'Testfirma ApS', 'cvr' => 'DK12345674', 'registerAsRecipient' => true,
        'defaultContact' => array('email' => 'bogholder@testfirma.example', 'sms' => '+4512345678'),
        'payment' => array('bankAccount' => '1234-0012345678', 'bankRegNo' => '12'));

    private function assertNoPrivateDetails(string $log): void
    {
        self::assertStringNotContainsString('bogholder@testfirma.example', $log, 'no contact e-mail: temp/ is under the web root');
        self::assertStringNotContainsString('+4512345678', $log, 'no phone number');
        self::assertStringNotContainsString('1234-0012345678', $log, 'no bank account');
        self::assertStringNotContainsString('12340012345678', $log, 'no bank account as a number');
        self::assertStringContainsString('"registerAsRecipient":true', $log, 'what was sent is still there');
    }

    /** A temp dir with temp/sst865 and a work dir the page code runs in (it writes to ../temp/$db). */
    private function tempDir(): string
    {
        $this->dir = sys_get_temp_dir() . '/sst865_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/temp/sst865', 0777, true);
        mkdir($this->dir . '/work');
        return $this->dir;
    }

    /**
     * Runs updateCompany() from the EasyUBL answer on: its error branches, or null when it gets past them
     * (the success path). Returns the result and the Update-company-error files written.
     *
     * @return array{result: mixed, logs: list<string>}
     */
    private function runUpdateBranches(int $httpCode, mixed $response, array $data = self::DATA): array
    {
        $branch = $this->lift(
            'function updateCompany()',
            '$timestamp = date("Y-m-d-H-i-s");',
            '// Save successful response in temp folder for debugging'
        );
        $this->tempDir();
        $cwd = getcwd();
        chdir($this->dir . '/work');
        try {
            $db = 'sst865';
            $ch = curl_init();
            $result = (function () use ($branch, $db, $ch, $httpCode, $data, $response) {
                return eval($branch);
            })();
        } finally {
            chdir((string)$cwd);
        }
        $logs = array_map(fn (string $f): string => (string)file_get_contents($f), glob($this->dir . '/temp/sst865/Update-company-error-*.json') ?: array());
        return array('result' => $result, 'logs' => $logs);
    }

    public function testAFailedUpdateCallLogsWithoutContactOrBankDetails(): void
    {
        $out = $this->runUpdateBranches(500, array('errorNumber' => 7, 'error' => 'boom', 'defaultContact' => array('email' => 'bogholder@testfirma.example')));

        self::assertFalse($out['result']['success']);
        self::assertCount(1, $out['logs']);
        self::assertStringContainsString('"errorNumber":7', $out['logs'][0], "EasyUBL's answer is in the file");
        $this->assertNoPrivateDetails($out['logs'][0]);
    }

    public function testAnHttpErrorWithoutErrorFieldsCountsAsAFailedUpdate(): void
    {
        foreach (array(401, 500, 503) as $code) {
            $out = $this->runUpdateBranches($code, array('title' => 'Unauthorized', 'payment' => array('bankAccount' => '1234-0012345678')));

            self::assertIsArray($out['result'], "HTTP $code is not treated as success");
            self::assertFalse($out['result']['success'], "HTTP $code");
            self::assertStringContainsString((string)$code, $out['result']['message']);
            self::assertCount(1, $out['logs'], "HTTP $code is logged like the other failures");
            self::assertStringContainsString('"status code":' . $code, $out['logs'][0]);
            self::assertStringContainsString('"title":"[text, 12 characters]"', $out['logs'][0], 'the field is there, its text is not');
            $this->assertNoPrivateDetails($out['logs'][0]);
            $this->tearDown();
        }
    }

    public function testA2xxAnswerWithoutErrorFieldsStillSucceeds(): void
    {
        $out = $this->runUpdateBranches(200, array('id' => 'c-1', 'hasEndpointPeppol' => true));

        self::assertNull($out['result'], 'no error branch is taken: updateCompany() goes on to the success path');
        self::assertSame(array(), $out['logs']);
    }

    /**
     * Runs the two error branches of the NemHandel creation (getCompanyID() without a companyID). Their
     * exit becomes a return, the alert is caught.
     *
     * @return list<string> the Create-in-nemhandel-error files written
     */
    private function runNemHandelBranches(int $httpCode, mixed $response): array
    {
        $branch = $this->lift(
            '"https://easyubl.net/api/Company/Update/$guid"',
            '$timestamp = date("Y-m-d-H-i-s");',
            '}else{'
        );
        $code = str_replace('exit;', 'return "exit";', $branch) . '}';
        $this->tempDir();
        $cwd = getcwd();
        chdir($this->dir . '/work');
        ob_start();
        try {
            $db = 'sst865';
            $ch = curl_init();
            $data = self::DATA;
            (function () use ($code, $db, $ch, $httpCode, $data, $response) {
                return eval($code);
            })();
        } finally {
            ob_end_clean();
            chdir((string)$cwd);
        }
        return array_map(fn (string $f): string => (string)file_get_contents($f), glob($this->dir . '/temp/sst865/Create-in-nemhandel-error-*.json') ?: array());
    }

    public function testAFailedNemHandelCreationLogsWithoutContactOrBankDetails(): void
    {
        $logs = $this->runNemHandelBranches(0, null);

        self::assertCount(1, $logs);
        $this->assertNoPrivateDetails($logs[0]);
    }

    public function testARefusedNemHandelCreationLogsEasyUblsAnswerWithoutContactOrBankDetails(): void
    {
        $logs = $this->runNemHandelBranches(400, array('companyID' => '00000000-0000-0000-0000-000000000000', 'title' => 'Bad Request',
            'defaultContact' => array('email' => 'bogholder@testfirma.example'), 'payment' => array('bankAccount' => '1234-0012345678')));

        self::assertCount(1, $logs);
        self::assertStringContainsString('"title":"[text, 11 characters]"', $logs[0], "EasyUBL's answer is described in the file");
        self::assertStringContainsString('"status code":400', $logs[0], 'the locally observed HTTP status is kept');
        $this->assertNoPrivateDetails($logs[0]);
    }

    public function testANemHandelCreationFailureKeepsTheHttpStatus(): void
    {
        $logs = $this->runNemHandelBranches(503, array('companyID' => '00000000-0000-0000-0000-000000000000', 'title' => 'Service Unavailable'));
        $log = json_decode((string)strtok($logs[0], "\n"), true);

        self::assertCount(1, $logs);
        self::assertSame(503, $log['status code'], 'a 503 can be told from a 400 refusal');
        self::assertSame('00000000-0000-0000-0000-000000000000', $log['response']['companyID']);
        self::assertSame('[text, 19 characters]', $log['response']['title']);
        $this->assertNoPrivateDetails($logs[0]);
    }

    /** A company object nested in the answer, as EasyUBL returns it, with the same contact and bank details. */
    private const NESTED = array('company' => array('id' => 'c-1', 'name' => 'Testfirma ApS',
        'defaultContact' => array('email' => 'bogholder@testfirma.example', 'sms' => '+4512345678'),
        'payment' => array('bankAccount' => '1234-0012345678')));

    public function testNestedDetailsInA401AnswerAreKeptOutOfTheLog(): void
    {
        $out = $this->runUpdateBranches(401, self::NESTED);

        self::assertFalse($out['result']['success']);
        self::assertCount(1, $out['logs']);
        self::assertStringContainsString('"status code":401', $out['logs'][0]);
        self::assertStringContainsString('"otherFields":1', $out['logs'][0], 'the company object is left out, only counted');
        $this->assertNoPrivateDetails($out['logs'][0]);
    }

    public function testNestedDetailsInAnErrorAnswerAreKeptOutOfTheLog(): void
    {
        $out = $this->runUpdateBranches(500, array('error' => 'Internal error', 'echo' => self::NESTED));

        self::assertFalse($out['result']['success']);
        self::assertStringContainsString('"error":"[text, 14 characters]"', $out['logs'][0]);
        $this->assertNoPrivateDetails($out['logs'][0]);
    }

    public function testATextAnswerThatEchoesTheDetailsIsMaskedInTheLog(): void
    {
        $out = $this->runUpdateBranches(401, 'Unauthorized for bogholder@testfirma.example (+4512345678), account 1234-0012345678, other@example.org');

        self::assertFalse($out['result']['success']);
        self::assertStringContainsString('"response":"[text, 102 characters]"', $out['logs'][0], 'a text answer is logged by its length');
        self::assertStringNotContainsString('other@example.org', $out['logs'][0], 'no e-mail address at all');
        $this->assertNoPrivateDetails($out['logs'][0]);
    }

    public function testNestedDetailsInARefusedNemHandelCreationAreKeptOutOfTheLog(): void
    {
        $logs = $this->runNemHandelBranches(400, array('companyID' => '00000000-0000-0000-0000-000000000000') + self::NESTED);

        self::assertCount(1, $logs);
        self::assertStringContainsString('"companyID":"00000000-0000-0000-0000-000000000000"', $logs[0], 'the error field is kept');
        $this->assertNoPrivateDetails($logs[0]);
    }

    public function testANumericEchoOfTheBankAccountIsKeptOutOfTheLog(): void
    {
        $data = self::DATA;
        $data['payment']['bankAccount'] = '12340012345678';
        $logs = array();
        foreach (array(array('accountNumber' => 12340012345678, 'title' => 'Bad'), array('code' => 12340012345678, 'title' => 'Bad')) as $answer) {
            $out = $this->runUpdateBranches(400, $answer, $data);
            $logs[] = $out['logs'][0];
            $this->tearDown();
        }

        foreach ($logs as $log) {
            self::assertStringContainsString('"title":"[text, 3 characters]"', $log);
            self::assertStringNotContainsString('12340012345678', $log, 'neither in an unknown field nor in a kept one');
        }
    }

    public function testAnEMailUsedAsAKeyIsKeptOutOfTheLog(): void
    {
        $out = $this->runUpdateBranches(422, array('title' => 'Validation', 'errors' => array('bogholder@testfirma.example' => array('already used'))));

        self::assertStringContainsString('"errors":"[1 entries]"', $out['logs'][0], 'a map in an error field is logged by its size');
        $this->assertNoPrivateDetails($out['logs'][0]);
    }

    public function testNoTextFromTheAnswerReachesTheLog(): void
    {
        // Codex round 3: a prefixed account, a short bank value inside a message and a phone number without +45.
        $out = $this->runUpdateBranches(400, array('code' => '12', 'errorNumber' => 7, 'hasEndpointPeppol' => false,
            'message' => 'Reg. 12 konto DK1234-0012345678 refused, ring 12345678',
            'detail' => 'acct:12340012345678', 'id' => 'c1d2e3f4-0000-4000-8000-000000000001'));
        $log = $out['logs'][0];

        self::assertStringContainsString('"errorNumber":7', $log, 'a short numeric code is kept');
        self::assertStringContainsString('"hasEndpointPeppol":false', $log, 'the refusal flag is kept');
        self::assertStringContainsString('"id":"c1d2e3f4-0000-4000-8000-000000000001"', $log, 'a GUID id is kept');
        self::assertStringContainsString('"code":"[text, 2 characters]"', $log, 'the private bank value 12 is not kept as a code');
        self::assertStringContainsString('"message":"[text, ', $log);
        foreach (array('DK1234-0012345678', '0012345678', '12345678', 'Reg. 12', 'acct') as $text) {
            self::assertStringNotContainsString($text, $log, "no text from the answer: $text");
        }
    }

    public function testUnknownKeysAreCountedNotWrittenAndCannotOverwriteTheCount(): void
    {
        foreach (array(
            array('otherFields' => 'bogholder@testfirma.example', 'title' => 'Bad', 'bogholder@testfirma.example' => 1),
            array('bogholder@testfirma.example' => 1, 'title' => 'Bad', 'otherFields' => 'bogholder@testfirma.example'),
        ) as $answer) {
            $out = $this->runUpdateBranches(400, $answer);

            self::assertFalse($out['result']['success']);
            self::assertCount(1, $out['logs']);
            self::assertStringContainsString('"otherFields":2', $out['logs'][0], 'both unknown keys counted, whatever the order');
            self::assertStringContainsString('"title":"[text, 3 characters]"', $out['logs'][0]);
            $this->assertNoPrivateDetails($out['logs'][0]);
            $this->tearDown();
        }
    }

    public function testACodeOutsideTheCodeRangeIsNotWritten(): void
    {
        $out = $this->runUpdateBranches(400, array('errorNumber' => 12340012345678, 'status' => -5, 'code' => 404));

        self::assertStringContainsString('"errorNumber":"[number]"', $out['logs'][0], 'an out-of-range integer is summarized');
        self::assertStringContainsString('"status":"[number]"', $out['logs'][0]);
        self::assertStringContainsString('"code":404', $out['logs'][0], 'a code in range is kept');
        self::assertStringContainsString('"status code":400', $out['logs'][0], 'the locally observed HTTP status is kept');
        self::assertStringNotContainsString('12340012345678', $out['logs'][0]);
    }

    public function testAPrivateNumberIsNotKeptInAnotherNumericForm(): void
    {
        $data = self::DATA;
        $data['payment']['bankRegNo'] = '0042';
        foreach (array('0042', '042', 42, '42') as $echo) {
            $out = $this->runUpdateBranches(400, array('code' => $echo, 'errorNumber' => 404), $data);
            $log = json_decode(strtok($out['logs'][0], "\n"), true);

            self::assertFalse($out['result']['success']);
            self::assertNotSame(42, $log['response']['code'], 'code ' . var_export($echo, true) . ' is the private 0042');
            self::assertIsString($log['response']['code'], 'it is summarized');
            self::assertSame(404, $log['response']['errorNumber'], 'an ordinary code is still kept');
            self::assertSame(400, $log['status code']);
            $this->tearDown();
        }
    }

    public function testDigitsInAnEMailAddressDoNotHideAProviderCode(): void
    {
        $data = self::DATA;
        $data['defaultContact']['email'] = 'regnskab404@testfirma.example';
        $data['payment']['bankRegNo'] = '0042';
        $out = $this->runUpdateBranches(400, array('code' => 404, 'errorNumber' => 42), $data);
        $log = json_decode(strtok($out['logs'][0], "\n"), true);

        self::assertSame(404, $log['response']['code'], 'the e-mail address is not a number, so code 404 is kept');
        self::assertIsString($log['response']['errorNumber'], 'the bank reg. no. 0042 is still not kept as 42');
        self::assertSame(400, $log['status code']);
        self::assertStringNotContainsString('regnskab404@testfirma.example', $out['logs'][0]);
    }

    public function testTheSuccessLogHasNoContactOrBankDetails(): void
    {
        $branch = $this->lift(
            'function updateCompany()',
            '$timestamp = date("Y-m-d-H-i-s");',
            '    // Getting the company id from the database'
        );
        $branch = substr($branch, 0, (int)strrpos($branch, '}')); # up to the end of updateCompany()
        $this->tempDir();
        $cwd = getcwd();
        chdir($this->dir . '/work');
        try {
            $db = 'sst865';
            $ch = curl_init();
            $httpCode = 200;
            $data = self::DATA;
            $companyId = 'c1d2e3f4-0000-4000-8000-000000000001';
            $response = array('id' => $companyId, 'hasEndpointPeppol' => true, 'name' => 'Testfirma ApS',
                'defaultContact' => array('email' => 'bogholder@testfirma.example', 'sms' => '+4512345678'),
                'payment' => array('bankAccount' => '1234-0012345678'), 'note' => 'ring +4512345678');
            $result = (function () use ($branch, $db, $ch, $httpCode, $data, $response, $companyId) {
                return eval($branch);
            })();
        } finally {
            chdir((string)$cwd);
        }

        self::assertTrue($result['success']);
        self::assertSame($response, $result['response'], 'the caller still gets the whole answer');
        $logs = glob($this->dir . '/temp/sst865/Update-company-success-*.json') ?: array();
        self::assertCount(1, $logs);
        $log = (string)file_get_contents($logs[0]);
        self::assertStringContainsString('"id":"' . $companyId . '"', $log);
        self::assertStringContainsString('"hasEndpointPeppol":true', $log);
        self::assertStringNotContainsString('bogholder@testfirma.example', $log);
        self::assertStringNotContainsString('4512345678', $log);
        self::assertStringNotContainsString('1234-0012345678', $log);
        self::assertSame(array(), glob($this->dir . '/temp/sst865/Update-company-error-*.json') ?: array());
    }

    /** What a LATIN9 regnskab sends: its database texts are ISO-8859-15 bytes (ø = \xf8), not UTF-8. */
    private const LATIN9 = array('name' => 'Testfirma ApS', 'cvr' => 'DK12345674', 'registerAsRecipient' => true,
        'defaultAddress' => array('cityName' => "S\xf8nderborg", 'streetName' => "Ved \xc5en"),
        'note' => "Konto i Testbanken S\xf8nderjylland, ring +4512345678",
        'defaultContact' => array('email' => 'bogholder@testfirma.example', 'sms' => '+4512345678'),
        'payment' => array('bankName' => "Testbanken S\xf8nderjylland", 'bankAccount' => '1234-0012345678', 'bankRegNo' => '12'));

    public function testALatin9RegnskabIsLoggedReadableAndMasked(): void
    {
        $notices = array();
        set_error_handler(function (int $no, string $text) use (&$notices): bool {
            $notices[] = $text;
            return true;
        });
        try {
            $out = $this->runUpdateBranches(401, array('title' => 'Unauthorized'), self::LATIN9);
        } finally {
            restore_error_handler();
        }

        self::assertSame(array(), $notices, 'no preg_replace() warnings or null deprecations');
        self::assertFalse($out['result']['success']);
        self::assertCount(1, $out['logs']);
        $sent = json_decode((string)substr($out['logs'][0], strpos($out['logs'][0], "\n") + 1), true);
        self::assertIsArray($sent, 'the sent data is written as JSON, not lost');
        self::assertSame('Testfirma ApS', $sent['name'], 'texts are not logged empty');
        self::assertSame('Sønderborg', $sent['defaultAddress']['cityName'], 'converted to UTF-8, nothing lost');
        self::assertSame('Ved Åen', $sent['defaultAddress']['streetName']);
        self::assertSame('Konto i [removed], ring [removed]', $sent['note'], 'the LATIN9 bank name is masked inside a text too');
        self::assertStringNotContainsString('Testbanken', $out['logs'][0], 'no bank name, in either encoding');
        $this->assertNoPrivateDetails($out['logs'][0]);
    }

    public function testAFailedMaskingPatternWritesNoText(): void
    {
        $jit = ini_get('pcre.jit');
        $limit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1'); # preg_replace() gives up and returns null
        try {
            $masked = @easyUblMaskValue('Konto 1234-0012345678 hos bogholder@testfirma.example', array('1234-0012345678'));
        } finally {
            ini_set('pcre.jit', (string)$jit);
            ini_set('pcre.backtrack_limit', (string)$limit);
        }

        self::assertSame('[text, 53 characters]', $masked, 'only the size, never the unmasked text or null');
    }
}
