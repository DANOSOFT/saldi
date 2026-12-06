<?php
// tests/stripe/ReinvoicingAutomationTest.php — 2026.12.06
// Copyright (c) 2026 Danosoft ApS. GNU GPL version 2 or later.
// 20261205 CDX/ASR Verify recurring copies, atomic failure, delivery states and guarded settings in UUID-owned test tenants.
// 20261206 CDX/ASR Cover reviewed copy, calendar, locking, delivery-recovery and installation regressions.
// 20261206 CDX/ASR Verify unavailable purchase batches roll back one invoice and leave later deliveries running.
// 20261206 CDX/ASR Cover variant stock allocation, Danish GLN preflight and observed PBS lock waiting.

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

    public function testClearedOrAbsentSourceDateStillClaimsTheEffectivePeriod(): void
    {
        $this->fixture();
        require_once __DIR__ . '/../../includes/ordrefunc.php';
        require_once __DIR__ . '/../../includes/reinvoiceCopy.php';
        $first = (int)genfakt($this->source,1,1,0,0,1,5,true,'2026-11-30');
        $this->assertNull(StripeFixtures::row('ordrer',$this->source)['nextfakt']);
        try {
            genfakt($this->source,1,1,0,0,1,5,true,'2026-11-30');
            $this->fail('Clearing the date allowed a second invoice for the same period.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString((string)$first,$error->getMessage());
        }
        StripeTestEnvironment::query('DELETE FROM reinvoicing_jobs');
        $copy = (int)genfakt($this->source,1,1,0,0,1,5,true,'2026-11-30');
        $this->assertSame('2026-11-30',$this->service->job($copy)['due_date']);
    }

    public function testMonthEndCrossesDecemberAndShortIntervalsReturnIsoDates(): void
    {
        require_once __DIR__ . '/../../includes/ordrefunc.php';
        $this->assertSame('2027-01-31',find_nextfakt('2026-05-31','2026-09-30'));
        $this->assertSame('2026-10-07',find_nextfakt('2026-10-01','2026-10-04'));
        $this->assertSame('2028-02-29',find_nextfakt('2027-12-31','2028-01-31'));
    }

    public function testCopyRejectsNextDateBeforeActualInvoiceDate(): void
    {
        $this->fixture();
        StripeTestEnvironment::query("UPDATE ordrer SET fakturadate='2026-10-01',nextfakt='2026-10-04' WHERE id=$1",[$this->source]);
        $this->service=$this->at('2026-10-10 09:00:00');
        $this->configure(['start_date'=>'2026-10-01','fakt_dato'=>0]);
        $result=$this->runFlow();
        $this->assertSame(0,$result['created']);
        $this->assertCount(1,$result['errors']);
        $this->assertSame([],$this->service->jobs());
        $this->service=$this->at('2026-10-04 09:00:00');
        $this->assertSame(1,$this->runFlow()['created']);
    }

    public function testCopyRetainsVariantAndClearsMalformedCvr(): void
    {
        $this->fixture();
        $variant=StripeFixtures::insert('variant_varer',['vare_id'=>$this->item]);
        StripeTestEnvironment::query('UPDATE ordrelinjer SET variant_id=$1 WHERE ordre_id=$2',[$variant,$this->source]);
        StripeTestEnvironment::query("UPDATE ordrer SET cvrnr='DK1234X678' WHERE id=$1",[$this->source]);
        $this->configure();
        $this->assertSame(1,$this->runFlow()['created']);
        $id=(int)$this->service->jobs()[0]['order_id'];
        $this->assertSame('',StripeFixtures::row('ordrer',$id)['cvrnr']);
        $this->assertSame((string)$variant,$this->service->rows('SELECT variant_id FROM ordrelinjer WHERE ordre_id=$1',[$id])[0]['variant_id']);
    }

    public function testDeliveryOfPostedInvoiceSurvivesFiscalYearClosure(): void
    {
        $this->fixture();
        $this->configure(['komplet'=>1]);
        $this->runFlow();
        $id=(int)$this->service->jobs()[0]['order_id'];
        StripeTestEnvironment::query("UPDATE reinvoicing_jobs SET state='queued' WHERE order_id=$1",[$id]);
        StripeTestEnvironment::query("UPDATE grupper SET box5='' WHERE art='RA'");
        $this->assertSame('sent',$this->service->dispatch($id,'test',function () {
            $this->assertSame(5,$GLOBALS['regnaar']);
            return ['state'=>'sent','channel'=>'email'];
        }));
        $this->expectException(RuntimeException::class);
        $this->service->fiscalYear('2026-11-30');
    }

    public function testOldUnresolvedJobsRemainReachableBeyondRecentHistoryLimit(): void
    {
        $this->fixture();
        StripeTestEnvironment::query("INSERT INTO reinvoicing_jobs(source_id,order_id,due_date,state,created_at)
            SELECT -n,-n,'2026-11-01','sent',current_timestamp FROM generate_series(1,105) n");
        StripeTestEnvironment::query("INSERT INTO reinvoicing_jobs(source_id,order_id,due_date,state,created_at)
            VALUES(-200,-200,'2026-10-01','uncertain','2026-10-01'),(-201,-201,'2026-10-01','held','2026-10-01')");
        $jobs=$this->service->jobs();
        $this->assertCount(102,$jobs);
        $this->assertContains('-200',array_column($jobs,'order_id'));
        $this->assertContains('-201',array_column($jobs,'order_id'));
    }

    public function testManualDeliveryReservesWorkerLockAndRecordsSuccessOrUncertainty(): void
    {
        $this->fixture();
        $this->configure(['komplet'=>1]);
        $this->runFlow();
        $id=(int)$this->service->jobs()[0]['order_id'];
        $other=TestDatabase::connect($GLOBALS['db']);
        try {
            foreach ([true,false] as $confirmed) {
                StripeTestEnvironment::query("UPDATE reinvoicing_jobs SET state='manual_delivery' WHERE order_id=$1",[$id]);
                $this->assertSame('',reinvoicing_delivery_guard($id));
                $this->assertSame('sending',$this->service->job($id)['state']);
                $lock=TestDatabase::query($other,"SELECT pg_try_advisory_lock(hashtext(current_database()),hashtext('reinvoicing')) AS ok");
                $this->assertSame('f',pg_fetch_result($lock,0,'ok'),'A concurrent worker/recovery must not acquire the manual send lock.');
                reinvoicing_manual_complete($id,$confirmed,'sent','email');
                $this->assertSame($confirmed ? 'sent':'uncertain',$this->service->job($id)['state']);
                $lock=TestDatabase::query($other,"SELECT pg_try_advisory_lock(hashtext(current_database()),hashtext('reinvoicing')) AS ok");
                $this->assertSame('t',pg_fetch_result($lock,0,'ok'));
                TestDatabase::query($other,"SELECT pg_advisory_unlock(hashtext(current_database()),hashtext('reinvoicing'))");
            }
            $this->assertCount(2,$this->service->rows("SELECT * FROM reinvoicing_events WHERE order_id=$1 AND action LIKE 'manual_%'",[$id]));
        } finally {
            reinvoicing_manual_complete($id,false,'','');
            pg_close($other);
        }
    }

    public function testRepeatedSchemaInstallDoesNotExclusivelyLockPbsQueue(): void
    {
        reinvoicing_schema_install();
        $exclusive=$this->serviceRows("SELECT mode FROM pg_locks WHERE relation='pbs_ordrer'::regclass AND pid=pg_backend_pid() AND mode='AccessExclusiveLock'");
        $this->assertSame([],$exclusive);
    }

    /** @return array<int,array<string,mixed>> Checked fixture rows before a scheduler is needed. */
    private function serviceRows(string $query): array
    {
        return pg_fetch_all(StripeTestEnvironment::query($query)) ?: [];
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testEasyUblCallbackUsesConfiguredBaseAndRejectsMissingPublicUrl(): void
    {
        define('SALDI_EASYUBL_LIBRARY',true);
        require_once __DIR__ . '/../../debitor/api.php';
        unset($_SERVER['SERVER_NAME']);
        $_SERVER['REQUEST_URI']='/cli/tools/reinvoice_due.php';
        StripeTestEnvironment::query("UPDATE adresser SET cvrnr='DK12345678',addr1='Testvej 1',addr2='' WHERE art='S'");
        StripeTestEnvironment::setting('easyUBL','public_base_url','https://billing.example.invalid/redesign');
        $this->assertSame('https://billing.example.invalid/redesign/debitor/easyUBL.php',createCompany('')['webhookUrl']);
        $this->assertSame('https://billing.example.invalid/redesign/debitor/easyUBL.php',reinvoicing_easyubl_webhook());
        StripeTestEnvironment::setting('easyUBL','public_base_url',null);
        $this->assertSame('https://stripe-tests.invalid/master/debitor/easyUBL.php',reinvoicing_easyubl_webhook());
        StripeTestEnvironment::setting('stripe','public_base_url',null);
        $this->expectException(RuntimeException::class);
        reinvoicing_easyubl_webhook();
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testDigitalInvoiceWithoutAnyReceiverIdentifierThrowsInsteadOfExiting(): void
    {
        $this->fixture();
        StripeTestEnvironment::query("UPDATE ordrer SET cvrnr='',ean='' WHERE id=$1",[$this->source]);
        StripeTestEnvironment::query("UPDATE adresser SET cvrnr='',ean='' WHERE id=(SELECT konto_id FROM ordrer WHERE id=$1)",[$this->source]);
        define('SALDI_EASYUBL_LIBRARY',true);
        require_once __DIR__ . '/../../debitor/api.php';
        $cwd=getcwd();
        chdir(dirname(__DIR__,2).'/debitor');
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Kunden mangler både CVR-nummer og EAN/GLN-nummer');
            sendInvoice($this->source,'invoice');
        } finally {
            chdir($cwd);
        }
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testMissingVariantRollsBackItsCandidateAndContinuesWithTheNextInvoice(): void
    {
        $this->fixture();
        $bad=$this->source;
        StripeFixtures::insert('variant_varer',['vare_id'=>$this->item]);
        $this->fixture();
        $variant=StripeFixtures::insert('variant_varer',['vare_id'=>$this->item]);
        StripeTestEnvironment::query('UPDATE ordrelinjer SET variant_id=$1 WHERE ordre_id=$2',[$variant,$this->source]);
        $this->configure(['komplet'=>1]);
        $result=$this->service->run('test',static function ($id) {
            levering($id,'on','on',true);
            StripeTestEnvironment::query('UPDATE ordrer SET status=4 WHERE id=$1',[$id]);
        },static fn()=>['state'=>'sent','channel'=>'email']);
        $this->assertSame(1,$result['created']);
        $this->assertSame(1,$result['delivered']);
        $this->assertCount(1,$result['errors']);
        $this->assertStringContainsString('Ingen variantinformation',$result['errors'][0]);
        $this->assertSame('2026-11-30',StripeFixtures::row('ordrer',$bad)['nextfakt']);
        $this->assertCount(1,$this->service->jobs());
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function testMissingPurchaseBatchRollsBackItsCandidateAndContinues(bool $missingReservedBatch): void
    {
        $this->fixture();
        $bad=$this->source;
        $item=$this->item;
        $group=$this->service->rows("SELECT * FROM grupper WHERE art='VG' AND kodenr=1 AND fiscal_year=5")[0];
        unset($group['id']);
        StripeFixtures::insert('grupper',array_replace($group,['kodenr'=>905,'box8'=>'on','box9'=>'on']));
        StripeTestEnvironment::query('UPDATE varer SET gruppe=905,beholdning=0 WHERE id=$1',[$item]);
        StripeFixtures::insert('lagerstatus',['vare_id'=>$item,'variant_id'=>0,'lager'=>1,'beholdning'=>0]);
        $this->fixture();
        $good=$this->source;
        $ordersBefore=(int)$this->service->rows('SELECT count(*) AS count FROM ordrer')[0]['count'];
        $copies=[];
        $delivered=[];
        $this->configure(['komplet'=>1]);
        $result=$this->service->run('test',static function ($id) use ($item,$missingReservedBatch,&$copies) {
            $copies[]=$id;
            if ($missingReservedBatch) {
                $line=pg_fetch_assoc(StripeTestEnvironment::query('SELECT id,antal FROM ordrelinjer WHERE ordre_id=$1 AND vare_id=$2',[$id,$item]));
                if ($line) {
                    $missing=(int)pg_fetch_result(StripeTestEnvironment::query('SELECT coalesce(max(id),0)+1000000 FROM batch_kob'),0,0);
                    StripeTestEnvironment::query(
                        'INSERT INTO reservation(linje_id,vare_id,batch_kob_id,antal,lager) VALUES ($1,$2,$3,$4,1)',
                        [$line['id'],$item,$missing,$line['antal']]
                    );
                }
            }
            levering($id,'on','on',true);
            StripeTestEnvironment::query('UPDATE ordrer SET status=4 WHERE id=$1',[$id]);
        },static function ($id) use (&$delivered) {
            $delivered[]=$id;
            return ['state'=>'sent','channel'=>'email'];
        });
        $this->assertSame(1,$result['created']);
        $this->assertSame(1,$result['delivered']);
        $this->assertCount(1,$result['errors']);
        $this->assertStringContainsString($missingReservedBatch ? 'Indkøbsordre kan ikke findes' : 'Reserveret antal stemmer ikke',$result['errors'][0]);
        $this->assertCount(2,$copies);
        $this->assertSame([$copies[1]],$delivered);
        $this->assertSame([],$this->service->rows('SELECT id FROM ordrer WHERE id=$1',[$copies[0]]));
        $this->assertSame($ordersBefore+1,(int)$this->service->rows('SELECT count(*) AS count FROM ordrer')[0]['count']);
        $this->assertSame('2026-11-30',StripeFixtures::row('ordrer',$bad)['nextfakt']);
        $this->assertSame(0.0,(float)$this->service->rows('SELECT beholdning FROM varer WHERE id=$1',[$item])[0]['beholdning']);
        $this->assertSame(0.0,(float)$this->service->rows('SELECT beholdning FROM lagerstatus WHERE vare_id=$1',[$item])[0]['beholdning']);
        $this->assertSame([],$this->service->rows('SELECT linje_id FROM reservation WHERE vare_id=$1',[$item]));
        $jobs=$this->service->jobs();
        $this->assertCount(1,$jobs);
        $this->assertSame($good,(int)$jobs[0]['source_id']);
        $this->assertSame('sent',$jobs[0]['state']);
        $this->assertArrayNotHasKey('reinvoicing_posting_id',$GLOBALS);
    }


    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    #[\PHPUnit\Framework\Attributes\TestWith(['matching'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['split'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['return'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['other'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['reserved'])]
    public function testVariantPurchaseBatchesCannotBeMixed(string $scenario): void
    {
        $this->fixture();
        $group=$this->service->rows("SELECT * FROM grupper WHERE art='VG' AND kodenr=1 AND fiscal_year=5")[0];
        unset($group['id']);
        StripeFixtures::insert('grupper',array_replace($group,['kodenr'=>905,'box8'=>'on','box9'=>'on']));
        StripeTestEnvironment::query('UPDATE varer SET gruppe=905,beholdning=10 WHERE id=$1',[$this->item]);
        $wanted=StripeFixtures::insert('variant_varer',['vare_id'=>$this->item,'variant_beholdning'=>5]);
        $other=StripeFixtures::insert('variant_varer',['vare_id'=>$this->item,'variant_beholdning'=>5]);
        StripeTestEnvironment::query('UPDATE ordrelinjer SET variant_id=$1 WHERE ordre_id=$2',[$wanted,$this->source]);
        foreach ([$wanted,$other] as $variant) {
            StripeFixtures::insert('lagerstatus',['vare_id'=>$this->item,'variant_id'=>$variant,'lager'=>1,'beholdning'=>5]);
        }
        $wrongBatch=StripeFixtures::insert('batch_kob',['vare_id'=>$this->item,'variant_id'=>$other,'ordre_id'=>$this->source,'antal'=>5,'rest'=>5,'lager'=>1,'kobsdate'=>'2026-01-01','pris'=>50]);
        $rightBatch=$scenario==='other' ? null : StripeFixtures::insert('batch_kob',['vare_id'=>$this->item,'variant_id'=>$wanted,'ordre_id'=>$this->source,'antal'=>5,'rest'=>5,'lager'=>1,'kobsdate'=>'2026-02-01','pris'=>50]);
        $secondBatch=null;
        if ($scenario==='split') {
            StripeTestEnvironment::query('UPDATE batch_kob SET antal=1,rest=1 WHERE id=$1',[$rightBatch]);
            StripeTestEnvironment::query('UPDATE lagerstatus SET beholdning=1 WHERE vare_id=$1 AND variant_id=$2',[$this->item,$wanted]);
            StripeFixtures::insert('lagerstatus',['vare_id'=>$this->item,'variant_id'=>$wanted,'lager'=>2,'beholdning'=>4]);
            $secondBatch=StripeFixtures::insert('batch_kob',['vare_id'=>$this->item,'variant_id'=>$wanted,'ordre_id'=>$this->source,'antal'=>4,'rest'=>4,'lager'=>2,'kobsdate'=>'2026-03-01','pris'=>50]);
        }
        $this->configure(['komplet'=>1]);
        $result=$this->service->run('test',function ($id) use ($scenario,$wrongBatch) {
            if ($scenario==='reserved') {
                $line=$this->service->rows('SELECT id FROM ordrelinjer WHERE ordre_id=$1',[$id])[0];
                StripeTestEnvironment::query('INSERT INTO reservation(linje_id,vare_id,batch_kob_id,antal,lager) VALUES ($1,$2,$3,2,1)',[$line['id'],$this->item,$wrongBatch]);
            }
            $this->assertSame('OK',levering($id,'on','on',true));
            StripeTestEnvironment::query('UPDATE ordrer SET status=4 WHERE id=$1',[$id]);
        },static fn()=>['state'=>'sent','channel'=>'email']);
        $this->assertSame(5.0,(float)$this->service->rows('SELECT rest FROM batch_kob WHERE id=$1',[$wrongBatch])[0]['rest']);
        if (in_array($scenario,['matching','split','return'],true)) {
            $this->assertSame([],$result['errors']);
            $this->assertSame(1,$result['created']);
            $this->assertSame($scenario==='split' ? 0.0:3.0,(float)$this->service->rows('SELECT rest FROM batch_kob WHERE id=$1',[$rightBatch])[0]['rest']);
            $copy=(int)$this->service->jobs()[0]['order_id'];
            $sales=$this->service->rows('SELECT batch_kob_id,variant_id,antal FROM batch_salg WHERE ordre_id=$1 ORDER BY id',[$copy]);
            $this->assertCount($scenario==='split' ? 2:1,$sales);
            $this->assertSame($rightBatch,(int)$sales[0]['batch_kob_id']);
            $this->assertSame($wanted,(int)$sales[0]['variant_id']);
            $this->assertSame($scenario==='split' ? 1.0:2.0,(float)$sales[0]['antal']);
            $this->assertSame($scenario==='split' ? 0.0:3.0,(float)$this->service->rows('SELECT beholdning FROM lagerstatus WHERE vare_id=$1 AND variant_id=$2 AND lager=1',[$this->item,$wanted])[0]['beholdning']);
            if ($scenario==='split') {
                $this->assertSame($secondBatch,(int)$sales[1]['batch_kob_id']);
                $this->assertSame($wanted,(int)$sales[1]['variant_id']);
                $this->assertSame(1.0,(float)$sales[1]['antal']);
                $this->assertSame(3.0,(float)$this->service->rows('SELECT beholdning FROM lagerstatus WHERE vare_id=$1 AND variant_id=$2 AND lager=2',[$this->item,$wanted])[0]['beholdning']);
            }
            $this->assertSame(3.0,(float)$this->service->rows('SELECT variant_beholdning FROM variant_varer WHERE id=$1',[$wanted])[0]['variant_beholdning']);
            $this->assertSame(8.0,(float)$this->service->rows('SELECT beholdning FROM varer WHERE id=$1',[$this->item])[0]['beholdning']);
            if ($scenario==='return') {
                $saleLine=$this->service->rows('SELECT id FROM ordrelinjer WHERE ordre_id=$1',[$copy])[0]['id'];
                $customer=(int)StripeFixtures::row('ordrer',$copy)['konto_id'];
                $note=StripeFixtures::order($customer,['art'=>'DK','ref'=>'Recurring test','fakturadate'=>'2026-11-30','levdate'=>'2026-11-30','ordredate'=>'2026-11-30']);
                StripeTestEnvironment::query('DELETE FROM ordrelinjer WHERE ordre_id=$1',[$note]);
                StripeFixtures::insert('ordrelinjer',['ordre_id'=>$note,'vare_id'=>$this->item,'variant_id'=>$wanted,'varenr'=>'RETURN','antal'=>-2,'leveres'=>-2,'pris'=>125.01,'kostpris'=>50,'kred_linje_id'=>$saleLine,'posnr'=>1,'lager'=>1]);
                $this->assertSame('OK',levering($note,'on','on',true));
                $this->assertSame(5.0,(float)$this->service->rows('SELECT rest FROM batch_kob WHERE id=$1',[$rightBatch])[0]['rest']);
                $this->assertSame(5.0,(float)$this->service->rows('SELECT beholdning FROM lagerstatus WHERE vare_id=$1 AND variant_id=$2 AND lager=1',[$this->item,$wanted])[0]['beholdning']);
                $this->assertSame(5.0,(float)$this->service->rows('SELECT variant_beholdning FROM variant_varer WHERE id=$1',[$wanted])[0]['variant_beholdning']);
                $this->assertSame(10.0,(float)$this->service->rows('SELECT beholdning FROM varer WHERE id=$1',[$this->item])[0]['beholdning']);
            }
        } else {
            $this->assertSame(0,$result['created']);
            $this->assertCount(1,$result['errors']);
            $this->assertStringContainsString($scenario==='other' ? 'Reserveret antal' : 'Reservationen passer ikke',$result['errors'][0]);
            $this->assertSame([],$this->service->jobs());
            $this->assertSame('2026-11-30',StripeFixtures::row('ordrer',$this->source)['nextfakt']);
            $this->assertSame(10.0,(float)$this->service->rows('SELECT beholdning FROM varer WHERE id=$1',[$this->item])[0]['beholdning']);
            $this->assertSame(5.0,(float)$this->service->rows('SELECT variant_beholdning FROM variant_varer WHERE id=$1',[$wanted])[0]['variant_beholdning']);
            $this->assertSame([],$this->service->rows('SELECT linje_id FROM reservation WHERE vare_id=$1',[$this->item]));
        }
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['', '', 'Danmark', false])]
    #[\PHPUnit\Framework\Attributes\TestWith(['5798000000000', 'N/A', 'DK', false])]
    #[\PHPUnit\Framework\Attributes\TestWith(['N/A', 'DK12345678', 'DK', true])]
    #[\PHPUnit\Framework\Attributes\TestWith(['', '', 'Sverige', true])]
    public function testDigitalGlnPreflightStopsMissingCvrBeforeCopy(string $orderCvr, string $cardCvr, string $country, bool $allowed): void
    {
        $this->fixture();
        StripeTestEnvironment::setting('easyUBL','apiKey',TestCredentials::password('preflight_api'));
        StripeTestEnvironment::setting('easyUBL','companyID','fixture-company');
        StripeTestEnvironment::setting('easyUBL','updatedCompany','1');
        StripeTestEnvironment::query("UPDATE ordrer SET udskriv_til='Digitalt',ean='',cvrnr=$1,land=$2 WHERE id=$3",[$orderCvr,$country,$this->source]);
        StripeTestEnvironment::query("UPDATE adresser SET ean='0088:5798000000000',cvrnr=$1 WHERE id=(SELECT konto_id FROM ordrer WHERE id=$2)",[$cardCvr,$this->source]);
        $this->configure(['komplet'=>1]);
        $reason=reinvoicing_delivery_reason(StripeFixtures::row('ordrer',$this->source));
        if ($allowed) {
            $this->assertSame('',$reason);
        } else {
            $this->assertStringContainsString('mangler CVR-nummer',$reason);
            $result=$this->runFlow();
            $this->assertSame(0,$result['created']);
            $this->assertSame(0,$this->sent);
            $this->assertSame([],$this->service->jobs());
            $this->assertSame('2026-11-30',StripeFixtures::row('ordrer',$this->source)['nextfakt']);
        }
    }

    public function testQueueWriterWaitsUntilExportClosesItsBatchThenUsesANewBatch(): void
    {
        $owned=TestDatabase::create(__METHOD__);
        $beforeConnection=$GLOBALS['connection'];
        $beforeDb=$GLOBALS['db'];
        $GLOBALS['db']=$owned->name();
        $GLOBALS['connection']=TestDatabase::connect($owned->name());
        $cwd=getcwd();
        chdir(dirname(__DIR__,2).'/debitor');
        $process=null;
        try {
            $this->service=$this->at('2026-11-30 09:00:00');
            $customer=StripeFixtures::insert('adresser',['art'=>'D','kontonr'=>'123']);
            $this->source=StripeFixtures::insert('ordrer',['art'=>'DO','konto_id'=>$customer,'status'=>4,'fakturanr'=>1,'sum'=>100,'moms'=>25]);
            $second=StripeFixtures::insert('ordrer',['art'=>'DO','konto_id'=>$customer,'status'=>4,'fakturanr'=>2,'sum'=>100,'moms'=>25]);
            require_once __DIR__ . '/../../includes/pbsfunc.php';
            $this->assertSame('i_koe',reinvoicing_queue_pbs($this->source)['status']);
            $batch=(int)$this->service->rows('SELECT liste_id FROM pbs_ordrer WHERE ordre_id=$1',[$this->source])[0]['liste_id'];
            $this->assertTrue(pbs_laas());
            try {
                // The exporter snapshots while holding this same session lock, then closes that batch.
                $snapshot=$this->service->rows('SELECT ordre_id FROM pbs_ordrer WHERE liste_id=$1',[$batch]);
                $process=proc_open([PHP_BINARY,__DIR__.'/support/reinvoicePbsQueue.php',$owned->name(),(string)$second],
                    [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                stream_set_timeout($pipes[1],10);
                $pid=(int)trim(fgets($pipes[1]));
                $this->assertGreaterThan(0,$pid);
                $deadline=microtime(true)+10;
                do {
                    $waiting=$this->service->rows("SELECT pid FROM pg_locks WHERE pid=$1 AND locktype='advisory' AND NOT granted",[$pid]);
                    if ($waiting) {
                        break;
                    }
                    usleep(10000);
                } while (microtime(true)<$deadline);
                $this->assertCount(1,$waiting,'The queue writer must actually wait on the exporter lock.');
                $this->assertCount(1,$snapshot);
                StripeTestEnvironment::query("UPDATE pbs_liste SET afsendt='on' WHERE id=$1",[$batch]);
            } finally {
                pbs_frigiv();
            }
            $stdout=stream_get_contents($pipes[1]);
            $stderr=stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit=proc_close($process);
            $process=null;
            $this->assertSame(0,$exit,$stdout.$stderr);
            $result=json_decode($stdout,true,512,JSON_THROW_ON_ERROR);
            $this->assertSame('i_koe',$result['status']);
            $this->assertNotSame($batch,$result['batch']);
            $this->assertCount(1,$this->service->rows('SELECT ordre_id FROM pbs_ordrer WHERE liste_id=$1',[$batch]));
        } finally {
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
            pg_close($GLOBALS['connection']);
            $GLOBALS['connection']=$beforeConnection;
            $GLOBALS['db']=$beforeDb;
            chdir($cwd);
            $owned->release();
        }
    }

}
