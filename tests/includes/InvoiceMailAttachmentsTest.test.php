<?php
// 20261206 CDX/ASR Exercise invoice mail attachments without a database, SMTP or FTP connection.
// 20261206 CDX/ASR Verify mixed recipients and recovery after an unacknowledged scheduled SMTP send.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvoiceMailAttachmentsTest extends TestCase
{
    /** @return array<string,array{string,list<string>}> Attachment storage cases and expected filenames. */
    public static function storageCases(): array
    {
        return [
            'no storage settings' => ['absent', ['invoice.pdf']],
            'empty storage rows' => ['empty', ['invoice.pdf']],
            'blank FTP host' => ['blank-host', ['invoice.pdf']],
            'empty local storage' => ['local-empty', ['invoice.pdf']],
            'legacy local attachment' => ['local', ['invoice.pdf', 'bilag_42']],
            'legacy named attachment' => ['local-named', ['invoice.pdf', 'bilag_42_extra.pdf']],
            'documents attachment' => ['documents', ['invoice.pdf', 'extra.pdf']],
            'already prepared attachment' => ['prepared', ['invoice.pdf', 'extra.pdf']],
        ];
    }

    #[DataProvider('storageCases')]
    public function testInvoiceAndExistingAttachmentsSurviveWithoutFtp(string $scenario, array $expected): void
    {
        $process = proc_open([PHP_BINARY, __DIR__ . '/support/run_invoice_mail_attachments.php', $scenario], [
            0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes);
        self::assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $stdout . $stderr);
        self::assertStringNotContainsString('ncftp', $stderr);
        self::assertStringNotContainsString('cannot stat', $stderr);
        $result = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Mail sent to customer@example.com', $result['result']);
        self::assertSame(1, $result['messages']);
        self::assertSame($expected, array_column($result['attachments'], 'name'));
        self::assertSame('invoice contents', $result['attachments'][0]['contents']);
        if (count($expected) > 1) {
            self::assertSame('extra contents', $result['attachments'][1]['contents']);
        }
        self::assertSame([], $result['ftp_files'], 'Unconfigured FTP must not create scripts or logs.');
    }
    #[DataProvider('deliveryCases')]
    public function testScheduledFailureAndMixedRecipientLists(string $scenario, int $messages, array $addresses): void
    {
        $process=proc_open([PHP_BINARY,__DIR__ . '/support/run_invoice_mail_attachments.php',$scenario],
            [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $stdout=stream_get_contents($pipes[1]);
        $stderr=stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0,proc_close($process),$stdout.$stderr);
        $result=json_decode($stdout,true,512,JSON_THROW_ON_ERROR);
        self::assertSame($messages,$result['messages']);
        self::assertSame($addresses,$result['addresses']);
        self::assertStringStartsWith('Mail sent to ',$result['result']);
        self::assertSame($scenario === 'smtp-failure',$result['error'] !== '');
    }

    /** @return array<string,array{string,int,list<string>}> Transport outcomes without network access. */
    public static function deliveryCases(): array
    {
        return [
            'SMTP failure leaves process alive'=>['smtp-failure',2,['customer@example.com','customer@example.com']],
            'mixed recipient separators'=>['mixed-recipients',1,['first@example.com','second@example.com','third@example.com']],
        ];
    }

}
