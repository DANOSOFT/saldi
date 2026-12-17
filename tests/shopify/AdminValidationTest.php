<?php
// tests/shopify/AdminValidationTest.php
//
// Validation, rights and escaping of the Shopify admin pages (systemdata/shopify/adminValidation.php,
// adminCommon.php), SD-761. Pure functions; no database.
//
// History:
// 20261102 CL/MJ SD-761: created.
// 20261103 CL/MJ SD-761 review: one shop per legacy slot; a display lager belongs to a sellable lager.
// 20261123 CL/MJ SD-865: the lager-to-location mapping.
// 20261123 CL/MJ SD-865: the shipping-rate, payment and brand maps.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../systemdata/shopify/adminCommon.php';
require_once __DIR__ . '/../../systemdata/shopify/adminValidation.php';

final class AdminValidationTest extends TestCase
{
    /** @return list<array<string, string|null>> */
    private function shops(): array
    {
        return [
            ['id' => '1', 'shop_key' => 'hml', 'domain' => 'hml-test.myshopify.com', 'afd' => '1', 'is_primary' => 't', 'legacy_slot' => '4'],
            ['id' => '2', 'shop_key' => 'brand2', 'domain' => 'brand2.myshopify.com', 'afd' => null, 'is_primary' => 'f', 'legacy_slot' => null],
        ];
    }

    private function shop(array $override = []): array
    {
        return $override + ['shop_key' => 'brand3', 'domain' => 'brand3.myshopify.com', 'afd' => '3', 'is_primary' => false, 'legacy_slot' => '', 'web_kasse' => ''];
    }

    public function testANewValidShopHasNoErrors(): void
    {
        $this->assertSame([], shopify_admin_validate_shop($this->shop(), $this->shops(), true));
    }

    public function testDuplicateDepartmentIsRefused(): void
    {
        $errors = shopify_admin_validate_shop($this->shop(['afd' => '1']), $this->shops(), true);
        $this->assertSame(['afd'], array_keys($errors));
        $this->assertStringStartsWith('shopify.admin.error.afd_taken|', $errors['afd']);
    }

    public function testAShopKeepsItsOwnDepartmentAndDomainOnEdit(): void
    {
        $edit = $this->shop(['shop_key' => 'hml', 'domain' => 'HML-test.myshopify.com', 'afd' => '1', 'is_primary' => true, 'legacy_slot' => '4']);
        $this->assertSame([], shopify_admin_validate_shop($edit, $this->shops(), false));
    }

    public function testDuplicateKeyDomainAndSecondPrimaryAreRefused(): void
    {
        $errors = shopify_admin_validate_shop($this->shop(['shop_key' => 'brand2', 'domain' => 'Hml-Test.myshopify.com', 'is_primary' => true]), $this->shops(), true);
        $this->assertStringStartsWith('shopify.admin.error.shop_key_taken|', $errors['shop_key']);
        $this->assertStringStartsWith('shopify.admin.error.domain_taken|', $errors['domain']);
        $this->assertStringStartsWith('shopify.admin.error.primary_taken|', $errors['is_primary']);
    }

    public function testTwoShopsCannotShareALegacySlot(): void
    {
        $errors = shopify_admin_validate_shop($this->shop(['legacy_slot' => '4']), $this->shops(), true);
        $this->assertSame(['legacy_slot'], array_keys($errors));
        $this->assertStringStartsWith('shopify.admin.error.legacy_slot_taken|', $errors['legacy_slot']);
        $this->assertSame([], shopify_admin_validate_shop($this->shop(['legacy_slot' => '5']), $this->shops(), true));
    }

    public function testMalformedValuesAreRefused(): void
    {
        $errors = shopify_admin_validate_shop($this->shop(['shop_key' => 'Big Key', 'domain' => 'shop.example.com', 'afd' => '-1', 'legacy_slot' => '7']), $this->shops(), true);
        $this->assertSame(['shop_key', 'domain', 'afd', 'legacy_slot'], array_keys($errors));
    }

    public function testDuplicateSellablePriorityIsRefused(): void
    {
        $errors = shopify_admin_validate_lagre([
            1 => ['rolle' => 'saelgbar', 'prioritet' => '1', 'udstilling_af' => ''],
            2 => ['rolle' => 'saelgbar', 'prioritet' => '1', 'udstilling_af' => ''],
            3 => ['rolle' => 'ingen', 'prioritet' => '1', 'udstilling_af' => ''],
        ]);
        $this->assertSame(['2.prioritet'], array_keys($errors));
        $this->assertStringStartsWith('shopify.admin.error.prioritet_taken|', $errors['2.prioritet']);
    }

    public function testSellableNeedsAPriorityAndDisplayNeedsAnotherKnownLager(): void
    {
        $errors = shopify_admin_validate_lagre([
            1 => ['rolle' => 'saelgbar', 'prioritet' => '', 'udstilling_af' => ''],
            2 => ['rolle' => 'udstilling', 'prioritet' => '', 'udstilling_af' => '2'],
            3 => ['rolle' => 'udstilling', 'prioritet' => '', 'udstilling_af' => '9'],
            4 => ['rolle' => 'sold', 'prioritet' => '', 'udstilling_af' => ''],
        ]);
        $this->assertSame(['1.prioritet', '2.udstilling_af', '3.udstilling_af', '4.rolle'], array_keys($errors));
    }

    public function testADisplayLagerBelongsToASellableLagerSoDisplaysNeverChainOrLoop(): void
    {
        $errors = shopify_admin_validate_lagre([
            1 => ['rolle' => 'udstilling', 'prioritet' => '', 'udstilling_af' => '2'],
            2 => ['rolle' => 'udstilling', 'prioritet' => '', 'udstilling_af' => '1'],
            3 => ['rolle' => 'ingen', 'prioritet' => '', 'udstilling_af' => ''],
            4 => ['rolle' => 'udstilling', 'prioritet' => '', 'udstilling_af' => '3'],
        ]);
        $this->assertSame(['1.udstilling_af', '2.udstilling_af', '4.udstilling_af'], array_keys($errors), 'a loop, and a display of a lager with role none');
    }

    public function testSwappedPrioritiesAndADisplayLagerAreValid(): void
    {
        $this->assertSame([], shopify_admin_validate_lagre([
            1 => ['rolle' => 'saelgbar', 'prioritet' => '2', 'udstilling_af' => ''],
            2 => ['rolle' => 'saelgbar', 'prioritet' => '1', 'udstilling_af' => ''],
            3 => ['rolle' => 'udstilling', 'prioritet' => '', 'udstilling_af' => '1'],
        ]));
    }

    public function testRightsAtOffsetOne(): void
    {
        $this->assertSame('write', shopify_admin_access('11000'));
        $this->assertSame('read', shopify_admin_access('12000'));
        $this->assertSame('none', shopify_admin_access('10000'));
        $this->assertSame('none', shopify_admin_access(''));
    }

    public function testDisplayedValuesAreEscaped(): void
    {
        $this->assertSame('&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt; &amp; &quot;', shopify_admin_h("<script>alert('x')</script> & \""));
        $this->assertSame('', shopify_admin_h(null));
        $this->assertSame('Havemøbelland', shopify_admin_h('Havemøbelland'), 'UTF-8 text is kept, not entity-encoded');
    }

    private const LOC_A = 'gid://shopify/Location/101';
    private const LOC_B = 'gid://shopify/Location/102';
    private const LOC_C = 'gid://shopify/Location/103';

    public function testAnUnmappedLagerGetsAFetchedFreeLocation(): void
    {
        $errors = shopify_admin_validate_locations([1 => self::LOC_A, 2 => self::LOC_B, 3 => ''], [], [self::LOC_A, self::LOC_B, self::LOC_C]);
        $this->assertSame([], $errors);
    }

    public function testAMappedLagerKeepsItsLocationButCannotMoveHere(): void
    {
        $fetched = [self::LOC_A, self::LOC_B];
        $this->assertSame([], shopify_admin_validate_locations([1 => self::LOC_A], [1 => self::LOC_A], $fetched), 'the same location is no change');
        $errors = shopify_admin_validate_locations([1 => self::LOC_B], [1 => self::LOC_A], $fetched);
        $this->assertSame([1], array_keys($errors));
        $this->assertStringStartsWith('shopify.admin.mapping.error.remap|', $errors[1], 'a move goes through remap, which zeroes the old location first');
    }

    public function testALocationServesOneLagerOnly(): void
    {
        $fetched = [self::LOC_A, self::LOC_B];
        $taken = shopify_admin_validate_locations([2 => self::LOC_A], [1 => self::LOC_A], $fetched);
        $this->assertStringStartsWith('shopify.admin.mapping.error.taken|', $taken[2], 'taken by a mapped lager');
        $twice = shopify_admin_validate_locations([1 => self::LOC_B, 2 => self::LOC_B], [], $fetched);
        $this->assertSame([2], array_keys($twice), 'two lagre picking the same location in one save');
    }

    public function testOnlyAFetchedLocationIsAccepted(): void
    {
        $errors = shopify_admin_validate_locations([1 => 'gid://shopify/Location/999', 2 => '<script>'], [], [self::LOC_A]);
        $this->assertSame([1, 2], array_keys($errors));
        $this->assertStringStartsWith('shopify.admin.mapping.error.unknown|', $errors[1]);
    }

    /** @return array{rate_name: string, varenr: string, vare_id: int|null, pickup_lager: string, slet: bool} */
    private function rate(string $name, ?int $vareId = 7, string $lager = '', bool $slet = false, string $varenr = 'FRAGT'): array
    {
        return ['rate_name' => $name, 'varenr' => $varenr, 'vare_id' => $vareId, 'pickup_lager' => $lager, 'slet' => $slet];
    }

    public function testAShippingRateNeedsItsNameAndAnExistingFreightItem(): void
    {
        $this->assertSame([], shopify_admin_validate_shipping(['5' => $this->rate('GLS'), 'new' => $this->rate('Afhentning', 7, '2')], [1, 2]));
        $errors = shopify_admin_validate_shipping(['5' => $this->rate('', null, '', false, ''), 'new' => $this->rate('PostNord', null, '9', false, 'NOPE')], [1, 2]);
        $this->assertSame(['5.rate_name', '5.varenr', 'new.varenr', 'new.pickup_lager'], array_keys($errors));
        $this->assertStringStartsWith('shopify.admin.mapping.error.vare|', $errors['5.varenr'], 'no item typed');
        $this->assertStringStartsWith('shopify.admin.error.freight|', $errors['new.varenr'], 'an item number that does not exist');
    }

    public function testABlankNewRateAndADeletedRateAreSkippedAndARateNameIsListedOnce(): void
    {
        $blank = $this->rate('', null, '', false, '');
        $this->assertSame([], shopify_admin_validate_shipping(['new' => $blank, '5' => $this->rate('', null, '', true, '')], [1]));
        $twice = shopify_admin_validate_shipping(['5' => $this->rate('GLS'), 'new' => $this->rate('GLS')], [1]);
        $this->assertSame(['new.rate_name'], array_keys($twice));
    }

    public function testAPaymentNeedsGatewayAndTypeAndOneRowPerGatewayAndCard(): void
    {
        $row = fn(string $g, string $c, string $t, bool $slet = false): array => ['gateway' => $g, 'card_brand' => $c, 'betalingstype' => $t, 'slet' => $slet];
        $this->assertSame([], shopify_admin_validate_payment(['1' => $row('shopify_payments', '', 'Kort'), '2' => $row('shopify_payments', 'visa', 'Visa'), 'new' => $row('', '', '')]));
        $errors = shopify_admin_validate_payment(['1' => $row('shopify_payments', '', 'Kort'), '2' => $row('shopify_payments', '', 'Kort'), 'new' => $row('', 'visa', '')]);
        $this->assertSame(['2.gateway', 'new.gateway', 'new.betalingstype'], array_keys($errors));
        $this->assertSame([], shopify_admin_validate_payment(['2' => $row('', '', '', true)]), 'a deleted row needs nothing');
    }

    public function testABrandBelongsToOneShop(): void
    {
        $owners = ['havemoebelland' => 1, 'dansk' => 2];
        $this->assertSame([], shopify_admin_validate_brands(['Havemoebelland', 'English'], $owners, 1), 'its own brand, compared lower-cased, and a free one');
        $this->assertSame(['Dansk'], shopify_admin_validate_brands(['Dansk', 'English'], $owners, 1));
    }
}
