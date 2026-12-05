<?php
// tests/characterization/systemdata/ReinvoicingSettingsTest.test.php — 2026.12.05
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Render and save recurring settings through authenticated page requests in a fresh test tenant.
// 20261205 CDX/ASR Keep boolean choices on the shared switches and verify that saving switched-off choices persists zero.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class ReinvoicingSettingsTest extends CharacterizationTestCase
{
    private function page(array $post = []): array
    {
        $result=$this->runChildJson('run_debitor_order_page.php',['',CharacterizationEnv::sessionId(),$post ? http_build_query($post) : '', 'systemdata/reinvoicingAutomation.php']);
        $newWarnings=array_values(array_filter($result['warnings'],static fn($warning)=>str_contains($warning,'reinvoic')));
        $this->assertSame([],$newWarnings);
        $this->assertStringNotContainsString('Uforudset hændelse',$result['html']);
        return $result;
    }

    public function testSettingsPageDrawsSixChoicesAndSavesWithoutCreatingInvoices(): void
    {
        $page=$this->page();
        $this->assertStringContainsString('Automatisk genfakturering',$page['html']);
        $this->assertStringContainsString('Digitalt/NemHandel',$page['html']);
        $this->assertSame(7,substr_count($page['html'],'role="switch"'));
        $this->assertStringContainsString('javascript/settingsSection.js',$page['html']);
        foreach (['org_nr','komplet','fakt_dato','opdat_pris','opdat_text','slet_gfdato'] as $name) {
            $this->assertStringContainsString('name="'.$name.'"',$page['html']);
        }
        $this->assertSame(1,preg_match('/name="csrf_token" value="([^"]+)"/',$page['html'],$token));
        $before=self::one('SELECT count(*) AS n FROM ordrer')['n'];
        $request=['csrf_token'=>$token[1],'ledger'=>CharacterizationEnv::testDb(),'action'=>'configure','enabled'=>'1','start_date'=>date('Y-m-d'),'run_time'=>'09:15','org_nr'=>'1','komplet'=>'0','fakt_dato'=>'1','opdat_pris'=>'0','opdat_text'=>'0','slet_gfdato'=>'1'];
        $this->assertSame(303,$this->page($request)['status']);
        $config=self::one('SELECT * FROM reinvoicing_config');
        $this->assertSame('t',$config['enabled']);
        $this->assertSame('09:15',$config['run_time']);
        $this->assertSame($before,self::one('SELECT count(*) AS n FROM ordrer')['n']);
        $request['csrf_token']='wrong';
        $request['enabled']='0';
        $this->page($request);
        $this->assertSame('t',self::one('SELECT enabled FROM reinvoicing_config')['enabled']);
        $request['csrf_token']=$token[1];
        foreach (['org_nr','komplet','fakt_dato','opdat_pris','opdat_text','slet_gfdato'] as $name) {
            $request[$name]='0';
        }
        $this->assertSame(303,$this->page($request)['status']);
        $off=self::one('SELECT enabled,choices FROM reinvoicing_config');
        $this->assertSame('f',$off['enabled']);
        $this->assertSame([0],array_values(array_unique(array_values(json_decode($off['choices'],true)))));
        $reloaded=$this->page()['html'];
        $this->assertSame(7,substr_count($reloaded,'aria-checked="false"'));
        $this->assertSame($before,self::one('SELECT count(*) AS n FROM ordrer')['n']);
    }
    public function testCommandLineDryRunReadsTheOwnedTenantWithoutMutation(): void
    {
        $before=self::one('SELECT count(*) AS n FROM ordrer')['n'];
        $command=[PHP_BINARY,dirname(__DIR__,3).'/tools/reinvoice_due.php','--db='.CharacterizationEnv::testDb(),'--host=mail.saldi-tests.invalid','--dry-run'];
        $pipes=[];
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,3));
        $this->assertIsResource($process);
        fclose($pipes[0]);
        $stdout=stream_get_contents($pipes[1]);
        $stderr=stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0,proc_close($process),$stderr.' '.$stdout);
        $this->assertStringContainsString('"dry_run":true',$stdout);
        $this->assertSame($before,self::one('SELECT count(*) AS n FROM ordrer')['n']);
        $this->assertSame('0',self::one('SELECT count(*) AS n FROM reinvoicing_jobs')['n']);
    }

    public function testScheduledWorkerBooksOneInvoiceAndLeavesPdfForManualDelivery(): void
    {
        $debtor=self::$fx->debtor();
        $item=self::$fx->item(['salgspris'=>100,'kostpris'=>20]);
        $order=self::$fx->order($debtor,[['item'=>$item,'antal'=>2]]);
        $today=date('Y-m-d');
        $previous=(new DateTimeImmutable($today))->modify('-1 month')->format('Y-m-d');
        self::rows("UPDATE ordrer SET ordredate=$1,nextfakt=$2,procenttillag=0,udskriv_til='PDF' WHERE id=$3",[$previous,$today,$order['id']]);
        $original=$this->runChildJson('run_order_invoice.php',['invoice',$order['id'],CharacterizationEnv::testDb()]);
        $this->assertSame('OK',$original['bogfor']);
        $page=$this->page();
        preg_match('/name="csrf_token" value="([^"]+)"/',$page['html'],$token);
        $this->page(['csrf_token'=>$token[1],'ledger'=>CharacterizationEnv::testDb(),'action'=>'configure','enabled'=>'1','start_date'=>$today,'run_time'=>'00:00','org_nr'=>'1','komplet'=>'1','fakt_dato'=>'1','opdat_pris'=>'1','opdat_text'=>'1','slet_gfdato'=>'1']);
        for ($run=0;$run<2;$run++) {
            $pipes=[];
            $process=proc_open([PHP_BINARY,dirname(__DIR__,3).'/tools/reinvoice_due.php','--db='.CharacterizationEnv::testDb(),'--host=mail.saldi-tests.invalid'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,3));
            $this->assertIsResource($process);
            fclose($pipes[0]);
            $stdout=stream_get_contents($pipes[1]);
            $stderr=stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0,proc_close($process),$stderr.' '.$stdout);
            $this->assertStringContainsString('"created":'.($run===0 ? '1':'0'),$stdout);
        }
        $job=self::one('SELECT * FROM reinvoicing_jobs WHERE source_id=$1',[$order['id']]);
        $this->assertSame('manual_delivery',$job['state']);
        $this->assertSame('4',self::one('SELECT status FROM ordrer WHERE id=$1',[$job['order_id']])['status']);
        $this->assertSame('0.000',self::one('SELECT sum(debet-kredit) AS balance FROM transaktioner WHERE ordre_id=$1',[$job['order_id']])['balance']);
        $this->assertNull(self::one('SELECT nextfakt FROM ordrer WHERE id=$1',[$order['id']])['nextfakt']);
    }

}
