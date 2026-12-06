<?php
// 20261206 CDX/ASR Require failed recurring-invoice DDL to fail signup, roll back the tenant and compensate the master row.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TenantCreationRollbackTest extends TestCase
{
    /** @return array<string,array{string}> Successful and failed DDL. */
    public static function modes(): array { return ['failure'=>['failure'],'success'=>['success']]; }

    #[DataProvider('modes')]
    public function testCreationReportsAndCleansUpSchemaFailure(string $mode): void
    {
        $process=proc_open([PHP_BINARY,__DIR__.'/support/run_tenant_creation_failure.php',$mode],
            [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $stdout=stream_get_contents($pipes[1]);
        $stderr=stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0,proc_close($process),$stdout.$stderr);
        $result=json_decode($stdout,true,512,JSON_THROW_ON_ERROR);
        self::assertSame('creation_fixture',$result['connection']);
        self::assertSame($mode==='success',$result['result']['ok']);
        if ($mode==='failure') {
            self::assertSame('build_failed',$result['result']['error']);
            self::assertContains(['creation_fixture_41','rollback'],$result['calls']);
            self::assertContains(['creation_fixture','DROP DATABASE IF EXISTS creation_fixture_41'],$result['calls']);
            self::assertContains(['creation_fixture','delete from regnskab where id=41'],$result['calls']);
            self::assertNotContains(['creation_fixture_41','commit'],$result['calls']);
        } else {
            self::assertContains(['creation_fixture_41','commit'],$result['calls']);
            self::assertNotContains(['creation_fixture','DROP DATABASE IF EXISTS creation_fixture_41'],$result['calls']);
        }
    }
}
