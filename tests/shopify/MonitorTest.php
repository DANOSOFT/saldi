<?php
// tests/shopify/MonitorTest.php
//
// The pure parts of the counterpart scan and the 07:00 overview (SD-768): the overview's period and
// its slot across both DST changes, and the scan's query against the 2026-07 schema.
//
// History:
// 20261204 CL/LH SD-768: created.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/shopify/services/monitor.php';
require_once __DIR__ . '/support/GraphqlSchema.php';

final class MonitorTest extends TestCase
{
    /** @return array<string, string> slot type => dedupe key at $utc */
    private static function due(string $utc): array
    {
        $out = [];
        foreach (shopify_schedule_due(new DateTimeImmutable($utc), []) as $slot) {
            $out[$slot['type']] = $slot['dedupe_key'];
        }
        return $out;
    }

    public function testTheOverviewSlotIsAt0700CopenhagenAcrossBothDstChanges(): void
    {
        // 25 Oct 2026 clocks go back (07:00 = 06:00Z); 29 Mar 2026 they go forward (07:00 = 05:00Z)
        $this->assertArrayNotHasKey('monitor.overview', self::due('2026-10-25T05:59:59Z'));
        $this->assertSame('tenant:2026-10-25', self::due('2026-10-25T06:00:00Z')['monitor.overview']);
        $this->assertArrayNotHasKey('monitor.overview', self::due('2026-03-29T04:59:59Z'));
        $this->assertSame('tenant:2026-03-29', self::due('2026-03-29T05:00:00Z')['monitor.overview']);
        $this->assertSame('tenant:2026-10-24', self::due('2026-10-24T05:00:00Z')['monitor.overview'], 'summer time the day before: 07:00 = 05:00Z');
    }

    public function testTheOverviewCoversTheDayBeforeFrom0700To0700(): void
    {
        [$start, $end] = shopify_monitor_overview_window('2026-10-25');
        $this->assertSame(['2026-10-24T07:00:00+02:00', '2026-10-25T07:00:00+01:00'], [$start->format(DATE_ATOM), $end->format(DATE_ATOM)]);
        $this->assertSame(25 * 3600, $end->getTimestamp() - $start->getTimestamp(), 'the night the clocks go back has 25 hours');
        [$start, $end] = shopify_monitor_overview_window('2026-03-29');
        $this->assertSame(['2026-03-28T07:00:00+01:00', '2026-03-29T07:00:00+02:00'], [$start->format(DATE_ATOM), $end->format(DATE_ATOM)]);
        $this->assertSame(23 * 3600, $end->getTimestamp() - $start->getTimestamp());
        [$start, $end] = shopify_monitor_overview_window('2026-12-04');
        $this->assertSame(['2026-12-03T07:00:00+01:00', '2026-12-04T07:00:00+01:00'], [$start->format(DATE_ATOM), $end->format(DATE_ATOM)]);
    }

    public function testAnOverviewDateMustBeADate(): void
    {
        $this->expectException(InvalidArgumentException::class);
        shopify_monitor_overview_window('2026-02-30');
    }

    public function testTheScanQueryMatchesThe2026_07Schema(): void
    {
        $this->assertSame([], GraphqlSchema::load()->validateDocument(SHOPIFY_MONITOR_SCAN));
    }
}
