<?php
// tests/characterization/sager/SagerBilagWarningsTest.test.php
//
// The error handler of the Sager voucher page runner (tests/characterization/support/sagerBilagWarnings.php): it records
// the diagnostics of the voucher page and of sager/sagerIncludes/bilagRequest.php and shows every other one, so
// SagerBilagRequestTest can fail on them. No database needed.
//
// History:
// 20261208 CL/MMR SST-1076 Created. Keys are read with ifset().

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/sagerBilagWarnings.php';
require_once __DIR__ . '/../../../includes/std_func.php'; // ifset()

final class SagerBilagWarningsTest extends TestCase
{
	public function test_the_page_and_the_request_helper_are_recorded_and_other_diagnostics_are_shown(): void
	{
		$recorded = [];
		$other = fopen('php://memory', 'w+');
		$this->assertNotFalse($other);
		$handler = sagerBilagWarningHandler(['/sager/bilag_sager.php', '/sager/sagerIncludes/bilagRequest.php'], $recorded, $other);
		$level = error_reporting(E_ALL);
		try {
			$this->assertTrue($handler(E_WARNING, 'page warning', '/srv/saldi/sager/bilag_sager.php', 10));
			$this->assertTrue($handler(E_WARNING, 'helper warning', '/srv/saldi/sager/sagerIncludes/bilagRequest.php', 20));
			$this->assertTrue($handler(E_NOTICE, 'include notice', '/srv/saldi/includes/online.php', 30));
		} finally {
			error_reporting($level);
		}

		$this->assertSame(['bilag_sager.php line 10: page warning', 'bilagRequest.php line 20: helper warning'], $recorded);
		rewind($other);
		$this->assertStringContainsString('/srv/saldi/includes/online.php line 30: include notice', (string)stream_get_contents($other));
	}

	public function test_a_real_warning_in_a_watched_file_is_recorded_through_set_error_handler(): void
	{
		$recorded = [];
		$other = fopen('php://memory', 'w+');
		$this->assertNotFalse($other);
		set_error_handler(sagerBilagWarningHandler([basename(__FILE__)], $recorded, $other));
		$level = error_reporting(E_ALL);
		try {
			trigger_error('raised here', E_USER_WARNING);
		} finally {
			error_reporting($level);
			restore_error_handler();
		}

		$this->assertCount(1, $recorded);
		$this->assertStringStartsWith(basename(__FILE__) . ' line ', ifset($recorded, 0));
		$this->assertStringEndsWith(': raised here', ifset($recorded, 0));
	}

	public function test_a_diagnostic_suppressed_with_at_is_left_alone(): void
	{
		$recorded = [];
		$other = fopen('php://memory', 'w+');
		$this->assertNotFalse($other);
		$handler = sagerBilagWarningHandler(['/sager/bilag_sager.php'], $recorded, $other);
		$level = error_reporting(0); // what PHP sets while an @-call runs
		try {
			$handler(E_WARNING, 'suppressed', '/srv/saldi/sager/bilag_sager.php', 1);
		} finally {
			error_reporting($level);
		}

		$this->assertSame([], $recorded);
		rewind($other);
		$this->assertSame('', (string)stream_get_contents($other));
	}
}
