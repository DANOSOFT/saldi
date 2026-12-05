<?php
// tests/stripe/ReinvoicingAutomationTest.php — 2026.12.05
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Verify recurring copies, atomic failure, delivery states and guarded settings in UUID-owned test tenants.

require_once __DIR__ . '/support/bootstrap.php';
require_once __DIR__ . '/../../includes/reinvoicingActions.php';
require_once __DIR__ . '/../../includes/reinvoicingDelivery.php';
require_once __DIR__ . '/../../includes/opdat_func/reinvoicing.php';

final class ReinvoicingAutomationTest extends StripeDatabaseTestCase
{
    private ReinvoicingAutomation $service;
    private int $source;
    private int $item;
    private int $sent = 0;

    protected function setUp(): void
    {
        parent::setUp();
        reinvoicing_schema_install();
        StripeTestEnvironment::query('DELETE FROM reinvoicing_config');
        StripeTestEnvironment::query('DELETE FROM reinvoicing_jobs');
    }

    private function fixture(): void
    {
        StripeTestEnvironment::query("DELETE FROM grupper WHERE art='RA'");
        StripeFixtures::insert('grupper',['art'=>'RA','kodenr'=>5,'box1'=>'01','box2'=>'2026','box3'=>'12','box4'=>'2026','box5'=>'on','fiscal_year'=>5]);
        StripeTestEnvironment::query("UPDATE grupper SET box4='1000',box7='on',box8='',fiscal_year=5 WHERE art='VG' AND kodenr=1");
        StripeTestEnvironment::query("UPDATE grupper SET box1='S1',box2='56000',box3='DKK',fiscal_year=5 WHERE art='DG' AND kodenr=1");
        StripeTestEnvironment::setting('globals','baseCountry','dk');
        foreach ([['POS',1],['POS',2],['PV',1]] as [$art,$number]) {
            StripeTestEnvironment::query('DELETE FROM grupper WHERE art=$1 AND kodenr=$2',[$art,$number]);
            StripeFixtures::insert('grupper',['art'=>$art,'kodenr'=>$number,'fiscal_year'=>5,'box3'=>'','box5'=>'','box6'=>'','box12'=>'']);
        }
        StripeFixtures::insert('ansatte',['navn'=>'Recurring test','initialer'=>'rt','afd'=>0]);
        $this->item = StripeFixtures::insert('varer',['varenr'=>'RECUR-' . bin2hex(random_bytes(5)),'beskrivelse'=>"Ny tekst ' & æ",'gruppe'=>1,'salgspris'=>125.01,'kostpris'=>50,'lukket'=>'']);
        $this->source = StripeFixtures::invoice(StripeFixtures::debtor(['gruppe'=>1]),['ref'=>'Recurring test','udskriv_til'=>'email','procenttillag'=>0,'momssats'=>0,'moms'=>0,'sum'=>210.02]);
        StripeTestEnvironment::query("UPDATE ordrer SET fakturadate='2026-10-31',nextfakt='2026-11-30' WHERE id=$1",[$this->source]);
        StripeTestEnvironment::query('DELETE FROM ordrelinjer WHERE ordre_id=$1',[$this->source]);
        StripeFixtures::insert('ordrelinjer',['ordre_id'=>$this->source,'vare_id'=>$this->item,'varenr'=>'OLD','beskrivelse'=>"Gammel tekst ' & æ",'enhed'=>"stk's",'antal'=>2,'pris'=>125.01,'kostpris'=>45,'rabat'=>20,'rabatart'=>'amount','omvbet'=>'on','momsfri'=>'on','procent'=>100,'posnr'=>1,'bogf_konto'=>1000]);
        StripeFixtures::insert('ordrelinjer',['ordre_id'=>$this->source,'vare_id'=>$this->item,'beskrivelse'=>'One-time fee','antal'=>1,'pris'=>500,'kdo'=>'on','posnr'=>2]);
        foreach (['ordrer','ordrelinjer','openpost','transaktioner'] as $table) {
            StripeTestEnvironment::query("SELECT setval(pg_get_serial_sequence('$table','id'),coalesce(max(id),0)+1000) FROM $table");
        }
        $this->service = $this->at('2026-11-30 09:00:00');
    }

    private function at(string $time): ReinvoicingAutomation
    {
        return new ReinvoicingAutomation($GLOBALS['connection'],$GLOBALS['db'],dirname(__DIR__,2),new DateTimeImmutable($time,new DateTimeZone('Europe/Copenhagen')));
    }

    private function configure(array $options = []): void
    {
        $this->service->configure(array_replace(ReinvoicingAutomation::choices(),['enabled'=>'1','start_date'=>'2026-11-01','run_time'=>'08:00'],$options),'test');
    }

    private function runFlow(bool $fail = false): array
    {
        return $this->service->run('test',function ($id) use ($fail) {
            if ($fail) {
                $GLOBALS['db_modify_fejl'] = true;
                throw new RuntimeException('Posting rejected');
            }
            StripeTestEnvironment::query('UPDATE ordrer SET status=4 WHERE id=$1',[$id]);
        },function ($id) {
            $this->sent++;
            $this->assertSame('',reinvoicing_delivery_guard($id));
            return ['state'=>'sent','channel'=>'email'];
        });
    }

    public function testDefaultOffTimeBoundaryAndCopiedInstallationDoNothing(): void
    {
        $this->fixture();
        $this->assertFalse($this->service->config()['enabled']);
        $this->assertSame(0,$this->runFlow()['created']);
        $this->configure();
        $this->assertSame(0,$this->at('2026-11-30 07:59:59')->run('test')['created']);
        $copy = new ReinvoicingAutomation($GLOBALS['connection'],$GLOBALS['db'],__DIR__,new DateTimeImmutable('2026-11-30 10:00:00'));
        $this->assertFalse($copy->config()['armed']);
        $this->assertSame(0,$copy->run('test')['created']);
        $this->assertSame(0,$this->sent);
    }

    public function testDraftUsesAllChoicesAndRetainedSourceCannotDuplicate(): void
    {
        $this->fixture();
        $this->configure(['slet_gfdato'=>0,'opdat_pris'=>0,'opdat_text'=>0]);
        $result = $this->runFlow();
        $this->assertSame([],$result['errors']);
        $this->assertSame(1,$result['created']);
        $job = $this->service->jobs()[0];
        $this->assertSame('draft',$job['state']);
        $copy = StripeFixtures::row('ordrer',(int)$job['order_id']);
        $this->assertSame('2026-12-31',$copy['nextfakt']);
        $this->assertSame('2026-11-30',$copy['fakturadate']);
        $this->assertSame(StripeFixtures::row('ordrer',$this->source)['ordrenr'],$copy['ordrenr']);
        $lines = $this->service->rows('SELECT * FROM ordrelinjer WHERE ordre_id=$1',[$copy['id']]);
        $this->assertCount(1,$lines,'One-time fees are not repeated.');
        $this->assertSame('amount',$lines[0]['rabatart']);
        $this->assertSame('on',$lines[0]['omvbet']);
        $this->assertSame("Gammel tekst ' & æ",$lines[0]['beskrivelse']);
        $this->assertSame("stk's",$lines[0]['enhed']);
        $this->assertSame(0,$this->runFlow()['created']);
        StripeTestEnvironment::query('DELETE FROM ordrer WHERE id=$1',[$copy['id']]);
        $this->assertSame(0,$this->runFlow()['created'],'Deletion must not reissue the same period.');
        $this->assertSame(0,$this->sent);
    }

    public function testPriceTextDateAndNumberChoicesAreApplied(): void
    {
        $this->fixture();
        StripeTestEnvironment::query('UPDATE varer SET salgspris=200 WHERE id=$1',[$this->item]);
        $this->service=$this->at('2026-12-01 09:00:00');
        $this->configure(['org_nr'=>0,'fakt_dato'=>0]);
        $this->assertSame([],$this->runFlow()['errors']);
        $copy=StripeFixtures::row('ordrer',(int)$this->service->jobs()[0]['order_id']);
        $line=$this->service->rows('SELECT * FROM ordrelinjer WHERE ordre_id=$1',[$copy['id']])[0];
        $this->assertSame('2026-12-01',$copy['fakturadate']);
        $this->assertNotSame(StripeFixtures::row('ordrer',$this->source)['ordrenr'],$copy['ordrenr']);
        $this->assertSame("Ny tekst ' & æ",$line['beskrivelse']);
        $this->assertEquals(200,$line['pris']);
        $this->assertEquals(360,$copy['sum']);
        $this->assertNull(StripeFixtures::row('ordrer',$this->source)['nextfakt']);
    }

    public function testBookingFailureRollsBackCopyClaimAndSourceChange(): void
    {
        $this->fixture();
        $this->configure(['komplet'=>1]);
        $result=$this->runFlow(true);
        $this->assertFalse($GLOBALS['db_modify_fejl'],'A rolled-back candidate must not poison the next candidate.');
        $this->assertSame(0,$result['created']);
        $this->assertCount(1,$result['errors']);
        $this->assertSame([],$this->service->jobs());
        $this->assertSame('2026-11-30',StripeFixtures::row('ordrer',$this->source)['nextfakt']);
        $this->assertSame(0,$this->sent);
        $this->assertSame(1,$this->runFlow()['created']);
        $this->assertSame(1,$this->sent);
        $this->assertSame(0,$this->runFlow()['created']);
    }

    public function testUncertainDeliveryNeverRetriesWithoutExplicitCheckedRecovery(): void
    {
        $this->fixture();
        $this->configure(['komplet'=>1]);
        $result=$this->service->run('test',static function ($id) {
            StripeTestEnvironment::query('UPDATE ordrer SET status=4 WHERE id=$1',[$id]);
        },static function () { throw new RuntimeException('SMTP timeout'); });
        $this->assertCount(1,$result['errors']);
        $job=$this->service->jobs()[0];
        $id=(int)$job['order_id'];
        $this->assertSame('uncertain',$job['state']);
        $this->assertNotSame('',reinvoicing_delivery_guard($id));
        $this->assertSame(0,$this->runFlow()['delivered']);
        try {
            $this->service->resolve($id,'retry',false,'test');
            $this->fail('Unchecked retry accepted');
        } catch (RuntimeException $error) {
            $this->assertSame('uncertain',$this->service->job($id)['state']);
        }
        $this->service->resolve($id,'retry',true,'test');
        $this->assertSame(1,$this->runFlow()['delivered']);
        $this->assertSame('sent',$this->service->job($id)['state']);
        $this->assertSame(1,$this->sent);
    }

    public function testSettingsRequirePermissionsCsrfAndSameLedger(): void
    {
        $this->fixture();
        $csrf=bin2hex(random_bytes(16));
        $request=ReinvoicingAutomation::choices()+['action'=>'configure','enabled'=>'1','start_date'=>'2026-11-01','run_time'=>'08:00','ledger'=>$GLOBALS['db'],'csrf_token'=>$csrf];
        foreach ([[$request,false,true],[$request,true,false],[array_replace($request,['csrf_token'=>'wrong']),true,true],[array_replace($request,['ledger'=>'other']),true,true]] as [$input,$write,$configure]) {
            try {
                reinvoicing_action($this->service,$input,$csrf,$GLOBALS['db'],'test',$write,$configure);
                $this->fail('Invalid request accepted');
            } catch (RuntimeException $error) {
                $this->assertFalse($this->service->config()['enabled']);
            }
        }
        reinvoicing_action($this->service,$request,$csrf,$GLOBALS['db'],'test',true,true);
        $this->assertTrue($this->service->config()['armed']);
        $this->assertSame([],$this->service->jobs(),'Saving does not create invoices.');
    }

    public function testChannelsDoNotRequireStripeAndMissingElectronicSetupHoldsBeforeCopy(): void
    {
        $this->fixture();
        StripeTestEnvironment::setting('stripe','enabled','off');
        $order=StripeFixtures::row('ordrer',$this->source);
        $this->assertSame('',reinvoicing_delivery_reason($order));
        foreach (['email','Link','Stripe','Digitalt','oioubl','PBS','PDF'] as $channel) {
            $this->assertSame($channel,reinvoicing_channel(array_replace($order,['udskriv_til'=>$channel])));
        }
        StripeTestEnvironment::query("DELETE FROM settings WHERE var_grp='easyUBL'");
        StripeTestEnvironment::query("UPDATE ordrer SET udskriv_til='Digitalt' WHERE id=$1",[$this->source]);
        $this->configure(['komplet'=>1]);
        $result=$this->runFlow();
        $this->assertSame(0,$result['created']);
        $this->assertSame(1,$result['held']);
        $this->assertSame(0,$this->sent);
    }
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testRealPostingBalancesAndCreatesOneOpenItem(): void
    {
        $this->fixture();
        StripeTestEnvironment::query('CREATE TEMP TABLE kontoplan (LIKE public.kontoplan INCLUDING ALL)');
        foreach ([1000,56000] as $account) {
            StripeTestEnvironment::query("INSERT INTO kontoplan(id,kontonr,regnskabsaar,kontotype,lukket) VALUES($1::int,$1::int,5,'D','')",[$account]);
        }
        StripeTestEnvironment::query("UPDATE grupper SET box5='' WHERE art='DIV' AND kodenr=3");
        $this->configure(['komplet'=>1]);
        $cwd=getcwd();
        chdir(dirname(__DIR__,2).'/debitor');
        try {
            $rolledBack=$this->service->run('test',static function ($id) {
                reinvoicing_book($id);
                throw new RuntimeException('Failure after posting');
            },static fn()=>['state'=>'sent','channel'=>'email']);
            $this->assertSame(0,$rolledBack['created']);
            $this->assertCount(1,$rolledBack['errors']);
            $this->assertSame([],$this->service->jobs());
            $this->assertSame('2026-11-30',StripeFixtures::row('ordrer',$this->source)['nextfakt']);
            $this->assertSame('0',pg_fetch_result(StripeTestEnvironment::query('SELECT count(*) FROM transaktioner'),0,0));
            $result=$this->service->run('test',null,static fn()=>['state'=>'sent','channel'=>'email']);
        } finally {
            chdir($cwd);
        }
        $this->assertSame([],$result['errors']);
        $this->assertSame(1,$result['created']);
        $id=(int)$this->service->jobs()[0]['order_id'];
        $posted=$this->service->rows('SELECT sum(debet) AS debit,sum(debet-kredit) AS balance FROM transaktioner WHERE ordre_id=$1',[$id])[0];
        $this->assertEqualsWithDelta(210.02,(float)$posted['debit'],0.001);
        $this->assertEqualsWithDelta(0,(float)$posted['balance'],0.001);
        $invoice=StripeFixtures::row('ordrer',$id);
        $this->assertSame('4',$invoice['status']);
        $this->assertCount(1,$this->service->rows('SELECT id FROM openpost WHERE konto_id=$1 AND faktnr=$2',[$invoice['konto_id'],$invoice['fakturanr']]));
        $this->assertSame(0,$this->runFlow()['created']);
    }

    public function testManualCopyAndAutomaticRunShareThePeriodClaim(): void
    {
        $this->fixture();
        $this->configure(['slet_gfdato'=>0]);
        require_once __DIR__ . '/../../includes/ordrefunc.php';
        require_once __DIR__ . '/../../includes/reinvoiceCopy.php';
        $copy=genfakt($this->source,1,1,0,0,0,5,true,'2026-11-30');
        $this->assertGreaterThan(0,(int)$copy);
        $this->assertSame(0,$this->runFlow()['created']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('allerede genfaktureret');
        genfakt($this->source,1,1,0,0,0,5,true,'2026-11-30');
    }

    public function testProviderAcceptanceAndPrintAreNotReportedAsDeliveredMail(): void
    {
        $this->fixture();
        $this->configure(['komplet'=>1]);
        $result=$this->service->run('test',static function ($id) {
            StripeTestEnvironment::query('UPDATE ordrer SET status=4 WHERE id=$1',[$id]);
        },static fn()=>['state'=>'accepted','channel'=>'Digitalt']);
        $this->assertSame([],$result['errors']);
        $this->assertSame('accepted',$this->service->jobs()[0]['state']);
        StripeTestEnvironment::query("UPDATE ordrer SET udskriv_til='PDF' WHERE id=$1",[$this->source]);
        $delivery=reinvoicing_deliver($this->source);
        $this->assertSame('manual_delivery',$delivery['state']);
    }

    public function testPausePreservesInvoiceAndConfirmationDoesNotResend(): void
    {
        $this->fixture();
        $this->configure(['komplet'=>1]);
        $this->service->run('test',static function ($id) {
            StripeTestEnvironment::query('UPDATE ordrer SET status=4 WHERE id=$1',[$id]);
        },static function () { throw new RuntimeException('Timeout'); });
        $id=(int)$this->service->jobs()[0]['order_id'];
        $this->service->resolve($id,'retry',true,'test');
        $this->configure(['enabled'=>0,'komplet'=>1]);
        $this->assertSame('held',$this->service->job($id)['state']);
        $this->service->resolve($id,'confirm_sent',true,'test');
        $this->assertSame('sent',$this->service->job($id)['state']);
        $this->assertSame(0,$this->sent);
        $this->assertNotNull($this->service->job($id)['completed_at']);
    }

    public function testPreviewAndConfigurationRejectInvalidDates(): void
    {
        $this->fixture();
        $this->configure(['start_date'=>'2026-12-01']);
        $this->assertSame([],$this->service->preview());
        $this->configure();
        StripeTestEnvironment::query("UPDATE grupper SET box5='' WHERE art='RA'");
        $this->assertNotSame('',$this->service->preview()[0]['reason']);
        $this->assertSame(0,$this->runFlow()['created']);
        foreach (['2026-02-29','2026-13-01','broken'] as $date) {
            try {
                $this->configure(['start_date'=>$date]);
                $this->fail('Invalid date accepted');
            } catch (InvalidArgumentException $error) {
                $this->assertSame('2026-11-01',$this->service->config()['start_date']);
            }
        }
    }

    public function testReadOnlyPreviewDoesNotInstallOrWrite(): void
    {
        $this->fixture();
        StripeTestEnvironment::query('SET TRANSACTION READ ONLY');
        $this->assertFalse($this->service->config()['enabled']);
        $this->assertIsArray($this->service->preview());
        $this->assertSame(0,$this->service->run('test')['created']);
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testRealInvoicePdfReachesOrdinaryMailWithoutStripe(): void
    {
        $this->fixture();
        $this->assertFalse(function_exists('send_mails'));
        function send_mails(...$args) {
            $GLOBALS['reinvoicing_test_mail'][]=['id'=>(int)$args[0],'pdf'=>file_get_contents($args[1]),'recipient'=>$args[2]];
            return 'Mail sent to fixture';
        }
        StripeTestEnvironment::setting('email_settings','invoice_format','pdf');
        StripeTestEnvironment::setting('stripe','invoice_payments','off');
        $GLOBALS['ps2pdf']='/usr/bin/ps2pdf';
        $GLOBALS['pdftk']='/usr/bin/pdftk';
        $GLOBALS['weasyprint']='/usr/bin/weasyprint';
        $GLOBALS['exec_path']='';
        $GLOBALS['formularsprog']='dansk';
        $GLOBALS['db_id']=1;
        $GLOBALS['reinvoicing_test_mail']=[];
        $GLOBALS['reinvoicing_dispatch_id']=$this->source;
        try {
            $delivery=reinvoicing_deliver($this->source);
        } finally {
            unset($GLOBALS['reinvoicing_dispatch_id']);
        }
        $this->assertSame('sent',$delivery['state']);
        $this->assertCount(1,$GLOBALS['reinvoicing_test_mail']);
        $mail=$GLOBALS['reinvoicing_test_mail'][0];
        $this->assertSame($this->source,$mail['id']);
        $this->assertStringStartsWith('%PDF-',$mail['pdf']);
        $this->assertSame('debtor@stripe-tests.invalid',$mail['recipient']);
        $this->assertSame([],StripeTestTransport::$mails);
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testDigitalInvoiceUsesExistingValidationWithoutOpeningBrowserSession(): void
    {
        $this->fixture();
        define('SALDI_EASYUBL_LIBRARY',true);
        require_once __DIR__ . '/../../debitor/api.php';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('CVR-nummer');
        easyUblCvrMissing('5790000000000',$this->source,$GLOBALS['db'],'UTF8',1);
    }

    public function testConcurrentWorkerHoldsTheLedgerLock(): void
    {
        $this->fixture();
        $this->configure(['komplet'=>1]);
        $other=pg_connect('host=' . $GLOBALS['sqhost'] . ' dbname=' . $GLOBALS['db'] . ' user=' . $GLOBALS['squser'] . ' password=' . $GLOBALS['sqpass'],PGSQL_CONNECT_FORCE_NEW);
        $this->assertNotFalse($other);
        try {
            pg_query($other,"SELECT pg_advisory_lock(hashtext(current_database()),hashtext('reinvoicing'))");
            $this->assertSame('already_running',$this->runFlow()['skipped']);
            $this->assertSame([],$this->service->jobs());
            $this->assertSame(0,$this->sent);
        } finally {
            pg_query($other,"SELECT pg_advisory_unlock(hashtext(current_database()),hashtext('reinvoicing'))");
            pg_close($other);
        }
    }

    public function testPbsIsQueuedOnceWithoutClaimingCustomerDelivery(): void
    {
        $this->fixture();
        StripeTestEnvironment::query("UPDATE ordrer SET udskriv_til='PBS',pbs='BS' WHERE id=$1",[$this->source]);
        $first=reinvoicing_deliver($this->source);
        $this->assertSame('pbs',$first['state']);
        $second=reinvoicing_deliver($this->source);
        $this->assertSame('pbs',$second['state']);
        $this->assertSame('1',pg_fetch_result(StripeTestEnvironment::query('SELECT count(*) FROM pbs_ordrer WHERE ordre_id=$1',[$this->source]),0,0));
    }

}
