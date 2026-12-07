<?php
// 20261207 CDX/ASR Verify overdue customer notices against real owned invoice, settlement and role rows without network calls.

require_once __DIR__ . '/support/bootstrap.php';
require_once __DIR__ . '/../../includes/stripeIncludes/stripeBillingNotice.php';
require_once __DIR__ . '/../../includes/billingNotice.php';

final class StripeBillingNoticeTest extends StripeDatabaseTestCase
{
    private function customer(int $id): string
    {
        return (string)StripeFixtures::row('adresser', $id)['kontonr'];
    }

    public function testOnlyOverduePostedInvoiceProducesSignedPaymentLink(): void
    {
        $debtor = StripeFixtures::debtor();
        StripeFixtures::order($debtor);
        $id = StripeFixtures::invoice($debtor);
        $this->assertSame('clear', stripe_billing_notice($this->customer($debtor), '2026-01-16')['status']);
        $notice = stripe_billing_notice($this->customer($debtor), '2026-01-17');
        $this->assertSame('overdue', $notice['status']);
        $this->assertSame(34000, $notice['invoice']['amount_ore']);
        $this->assertTrue($notice['invoice']['enrol']);
        parse_str(parse_url($notice['invoice']['url'], PHP_URL_QUERY), $link);
        $this->assertSame((string)$id, $link['o']);
        $this->assertTrue(stripe_link_verify($id, $link['s'], 'invoice'));
        $this->assertSame([], StripeTestTransport::$requests);
    }

    public function testBankPaymentClearsNoticeEvenWhenOrderPaidFlagIsEmpty(): void
    {
        $debtor = StripeFixtures::debtor();
        $id = StripeFixtures::invoice($debtor);
        StripeTestEnvironment::query('UPDATE openpost SET udlignet=1 WHERE konto_id=$1', [$debtor]);
        $this->assertSame('', StripeFixtures::row('ordrer', $id)['betalt']);
        $this->assertSame('clear', stripe_billing_notice($this->customer($debtor), '2026-01-20')['status']);
    }

    public function testPartialPaymentShowsOnlyOutstandingAmountAndNoCardEnrolmentPromise(): void
    {
        $debtor = StripeFixtures::debtor();
        $id = StripeFixtures::invoice($debtor);
        StripeFixtures::insert('openpost', ['konto_id' => $debtor, 'faktnr' => StripeFixtures::row('ordrer', $id)['fakturanr'],
            'amount' => -100, 'udlignet' => '0', 'valuta' => 'DKK', 'valutakurs' => 100, 'forfaldsdate' => '2026-01-16']);
        $notice = stripe_billing_notice($this->customer($debtor), '2026-01-20');
        $this->assertSame(24000, $notice['invoice']['amount_ore']);
        $this->assertFalse($notice['invoice']['enrol']);
    }

    public function testFullCreditCancelsTheNoticeWithoutSendingAnything(): void
    {
        $debtor = StripeFixtures::debtor();
        $id = StripeFixtures::invoice($debtor);
        StripeFixtures::invoice($debtor, ['art' => 'DK', 'kred_ord_id' => $id, 'sum' => -272, 'moms' => -68]);
        $this->assertSame('clear', stripe_billing_notice($this->customer($debtor), '2026-01-20')['status']);
        $this->assertSame([], StripeTestTransport::$requests);
    }

    public function testAddressIdCannotSelectAnotherCustomersAccountNumber(): void
    {
        $first = StripeFixtures::debtor(['kontonr' => '1299']);
        $second = StripeFixtures::debtor(['kontonr' => (string)$first]);
        StripeFixtures::invoice($first);
        $this->assertSame('clear', stripe_billing_notice((string)$first, '2026-01-20')['status']);
        $this->assertSame('overdue', stripe_billing_notice('1299', '2026-01-20')['status']);
        $this->assertNotSame($first, $second);
        $this->assertSame('not_found', stripe_billing_notice('1299 OR 1=1')['status']);
    }

    public function testOlderArrearsAreFoundEvenWhenNewerInvoicesArePaid(): void
    {
        $debtor = StripeFixtures::debtor();
        $first = StripeFixtures::invoice($debtor);
        $second = StripeFixtures::invoice($debtor);
        StripeTestEnvironment::query('UPDATE openpost SET udlignet=1 WHERE faktnr=$1', [StripeFixtures::row('ordrer', $second)['fakturanr']]);
        $notice = stripe_billing_notice($this->customer($debtor), '2026-01-20');
        $this->assertSame(1, $notice['count']);
        $this->assertSame(StripeFixtures::row('ordrer', $first)['fakturanr'], $notice['invoice']['number']);
    }

    public function testSplitSettlementResidualRemainsVisible(): void
    {
        $debtor = StripeFixtures::debtor();
        $id = StripeFixtures::invoice($debtor);
        StripeTestEnvironment::query('UPDATE openpost SET udlignet=1 WHERE konto_id=$1', [$debtor]);
        StripeFixtures::insert('openpost', ['konto_id' => $debtor, 'faktnr' => '', 'refnr' => $id, 'kladde_id' => 0,
            'amount' => 40, 'udlignet' => '0', 'valuta' => 'DKK', 'valutakurs' => 100, 'forfaldsdate' => '2026-01-16']);
        $notice = stripe_billing_notice($this->customer($debtor), '2026-01-20');
        $this->assertSame(4000, $notice['invoice']['amount_ore']);
    }

    public function testPaymentBeingProcessedDoesNotAskForAnotherPayment(): void
    {
        $debtor = StripeFixtures::debtor();
        $id = StripeFixtures::invoice($debtor);
        StripeFixtures::insert('stripe_payments', ['ordre_id' => $id, 'payment_intent_id' => 'pi_notice_fixture',
            'amount_ore' => 34000, 'currency' => 'dkk', 'status' => 'processing', 'created_at' => date('Y-m-d H:i:s')]);
        $this->assertSame('clear', stripe_billing_notice($this->customer($debtor), '2026-01-20')['status']);
    }

    public function testCapturedPaymentHidesNoticeBeforeJournalSettlement(): void
    {
        $debtor = StripeFixtures::debtor();
        $id = StripeFixtures::invoice($debtor);
        StripeFixtures::insert('stripe_payments', ['ordre_id' => $id, 'payment_intent_id' => 'pi_notice_captured',
            'amount_ore' => 34000, 'currency' => 'dkk', 'status' => 'succeeded', 'created_at' => date('Y-m-d H:i:s')]);
        $this->assertSame('clear', stripe_billing_notice($this->customer($debtor), '2026-01-20')['status']);
    }

    public function testPaymentRequiringReconciliationNeverBecomesAnAutomaticWarning(): void
    {
        $debtor = StripeFixtures::debtor();
        $id = StripeFixtures::invoice($debtor);
        $payment = StripeFixtures::insert('stripe_payments', ['ordre_id' => $id, 'payment_intent_id' => 'pi_notice_disputed',
            'amount_ore' => 34000, 'currency' => 'dkk', 'status' => 'disputed', 'created_at' => date('Y-m-d H:i:s')]);
        foreach (['disputed', 'refunded', 'duplicate_paid', 'unmapped'] as $status) {
            StripeTestEnvironment::query('UPDATE stripe_payments SET status=$1 WHERE id=$2', [$status, $payment]);
            $this->assertSame('unavailable', stripe_billing_notice($this->customer($debtor), '2026-01-20')['status']);
        }
    }

    public function testUnallocatedBankPaymentPreventsAnUnverifiedDebtWarning(): void
    {
        $debtor = StripeFixtures::debtor();
        StripeFixtures::invoice($debtor);
        StripeFixtures::insert('openpost', ['konto_id' => $debtor, 'faktnr' => '', 'amount' => -340,
            'udlignet' => '0', 'valuta' => 'DKK', 'valutakurs' => 100]);
        $this->assertSame('unavailable', stripe_billing_notice($this->customer($debtor), '2026-01-20')['status']);
    }

    public function testInstallmentDueTodayIsNotIncludedInTheOverdueAmount(): void
    {
        $debtor = StripeFixtures::debtor();
        $id = StripeFixtures::invoice($debtor);
        StripeTestEnvironment::query('UPDATE openpost SET amount=100 WHERE konto_id=$1', [$debtor]);
        StripeFixtures::insert('openpost', ['konto_id' => $debtor, 'faktnr' => StripeFixtures::row('ordrer', $id)['fakturanr'],
            'amount' => 240, 'udlignet' => '0', 'valuta' => 'DKK', 'valutakurs' => 100, 'forfaldsdate' => '2026-01-20']);
        $notice = stripe_billing_notice($this->customer($debtor), '2026-01-20');
        $this->assertSame('overdue', $notice['status']);
        $this->assertSame(10000, $notice['invoice']['amount_ore']);
    }

    public function testOnlyActiveAdministratorRoleReceivesBillingDetails(): void
    {
        StripeTestEnvironment::query('CREATE TEMPORARY TABLE roles (id integer primary key, role_key text, navn text)');
        StripeTestEnvironment::query('CREATE TEMPORARY TABLE brugere (id integer primary key, brugernavn text, role_id integer, rettigheder text, status boolean)');
        $admin = StripeFixtures::insert('roles', ['role_key' => 'administrator', 'navn' => 'Billing fixture admin']);
        $custom = StripeFixtures::insert('roles', ['role_key' => 'billing_fixture_custom', 'navn' => 'Billing fixture employee']);
        $adminUser = StripeFixtures::insert('brugere', ['brugernavn' => 'billing_fixture_admin', 'role_id' => $admin, 'status' => true]);
        $employee = StripeFixtures::insert('brugere', ['brugernavn' => 'billing_fixture_employee', 'role_id' => $custom, 'rettigheder' => '1111111111111111', 'status' => true]);
        $this->assertTrue(billing_notice_is_admin($adminUser, false));
        $this->assertFalse(billing_notice_is_admin($employee, false));
        $this->assertFalse(billing_notice_is_admin($adminUser, true));
        $this->assertFalse(billing_notice_is_admin(-1, false));
        $legacy = StripeFixtures::insert('brugere', ['brugernavn' => 'billing_fixture_legacy', 'rettigheder' => '1111111111111111']);
        $this->assertTrue(billing_notice_is_admin($legacy, false));
        StripeTestEnvironment::query('UPDATE brugere SET status=false WHERE id=$1', [$adminUser]);
        $this->assertFalse(billing_notice_is_admin($adminUser, false));
    }
}
