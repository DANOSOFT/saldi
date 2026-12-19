<?php
// tests/includes/SenderNewsletterTest.test.php
//
// includes/senderNewsletter.php signs a user up for / off Saldi's newsletter in Sender.net from
// Personlige indstillinger > Notifikationer. The HTTP calls go through a stub transport, so no
// request leaves the machine and no API token is needed.
//
// History:
// 20261214 CL/PS Created.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/senderNewsletter.php';

final class SenderNewsletterTest extends TestCase
{
	private const CONFIG = array('apiKey' => 'test-token-not-real', 'group' => 'grp1');

	/** @var array<int, array{method: string, url: string, body: array<string, mixed>|null}> */
	private array $calls = array();

	/**
	 * A transport that answers from $responses in order and records each call.
	 *
	 * @param array<int, array{0: int, 1: array<string, mixed>|null}> $responses status and JSON body per call
	 */
	private function transport(array $responses): callable
	{
		$this->calls = array();
		return function (string $method, string $url, ?string $json, array $headers) use (&$responses): array {
			$this->assertContains('Authorization: Bearer test-token-not-real', $headers);
			$this->calls[] = array('method' => $method, 'url' => $url, 'body' => $json === null ? null : json_decode($json, true));
			$next = array_shift($responses);
			$this->assertNotNull($next, 'an unexpected extra call to Sender: ' . $method . ' ' . $url);
			return array('status' => $next[0], 'body' => $next[1] === null ? '' : (string) json_encode($next[1]));
		};
	}

	/** @return array<string, mixed> a GET /subscribers/{email} answer */
	private static function subscriber(string $emailStatus, array $groupIds): array
	{
		$tags = array();
		foreach ($groupIds as $id) {
			$tags[] = array('id' => $id, 'title' => 'Group ' . $id);
		}
		return array('data' => array('id' => 'sub1', 'email' => 'a@example.com', 'status' => array('email' => $emailStatus), 'subscriber_tags' => $tags));
	}

	public function testTheFeatureIsOffWithoutBothEnvironmentVariables(): void
	{
		$oldKey = getenv('SALDI_SENDER_API_KEY');
		$oldGroup = getenv('SALDI_SENDER_NEWSLETTER_GROUP');
		try {
			putenv('SALDI_SENDER_API_KEY');
			putenv('SALDI_SENDER_NEWSLETTER_GROUP=grp1');
			$this->assertNull(sender_newsletter_config());
			putenv('SALDI_SENDER_API_KEY=x');
			putenv('SALDI_SENDER_NEWSLETTER_GROUP');
			$this->assertNull(sender_newsletter_config());
			putenv('SALDI_SENDER_NEWSLETTER_GROUP=../evil');
			$this->assertNull(sender_newsletter_config(), 'the group id goes into the URL path');
			putenv('SALDI_SENDER_NEWSLETTER_GROUP=grp1');
			$this->assertSame(array('apiKey' => 'x', 'group' => 'grp1'), sender_newsletter_config());
		} finally {
			putenv($oldKey === false ? 'SALDI_SENDER_API_KEY' : 'SALDI_SENDER_API_KEY=' . $oldKey);
			putenv($oldGroup === false ? 'SALDI_SENDER_NEWSLETTER_GROUP' : 'SALDI_SENDER_NEWSLETTER_GROUP=' . $oldGroup);
		}
	}

	public function testStatusReadsTheGroupAndTheEmailStatus(): void
	{
		$this->assertSame('subscribed', sender_newsletter_status('a@example.com', self::CONFIG, $this->transport(array(array(200, self::subscriber('active', array('other', 'grp1')))))));
		$this->assertSame('https://api.sender.net/v2/subscribers/a%40example.com', $this->calls[0]['url']);
		$this->assertSame('none', sender_newsletter_status('a@example.com', self::CONFIG, $this->transport(array(array(200, self::subscriber('active', array('other')))))));
		$this->assertSame('unsubscribed', sender_newsletter_status('a@example.com', self::CONFIG, $this->transport(array(array(200, self::subscriber('unsubscribed', array('grp1')))))));
		$this->assertSame('none', sender_newsletter_status('a@example.com', self::CONFIG, $this->transport(array(array(404, null)))));
		$this->assertNull(sender_newsletter_status('a@example.com', self::CONFIG, $this->transport(array(array(0, null)))), 'Sender not reachable');
		$this->assertNull(sender_newsletter_status('a@example.com', self::CONFIG, $this->transport(array(array(401, array('message' => 'Unauthenticated.'))))));
	}

	public function testANewAddressIsCreatedInTheGroup(): void
	{
		$ok = sender_newsletter_subscribe('a@example.com', self::CONFIG, $this->transport(array(
			array(404, null),
			array(200, array('success' => true, 'message' => array('subscribers_added_to_group' => array(), 'non_existing_subscribers' => array('a@example.com')))),
			array(200, array('success' => true, 'data' => array('id' => 'sub1'))),
		)));
		$this->assertTrue($ok);
		$this->assertSame('POST', $this->calls[2]['method']);
		$this->assertSame('https://api.sender.net/v2/subscribers', $this->calls[2]['url']);
		$this->assertSame(array('email' => 'a@example.com', 'groups' => array('grp1')), $this->calls[2]['body']);
	}

	public function testAKnownAddressIsAddedToTheGroupWithoutBeingCreatedAgain(): void
	{
		$ok = sender_newsletter_subscribe('a@example.com', self::CONFIG, $this->transport(array(
			array(200, self::subscriber('active', array('other'))),
			array(200, array('success' => true, 'message' => array('subscribers_added_to_group' => array('a@example.com'), 'non_existing_subscribers' => array()))),
		)));
		$this->assertTrue($ok);
		$this->assertCount(2, $this->calls);
		$this->assertSame('https://api.sender.net/v2/subscribers/groups/grp1', $this->calls[1]['url']);
		$this->assertSame(array('subscribers' => array('a@example.com')), $this->calls[1]['body']);
	}

	public function testAnAddressAlreadyOnTheListIsLeftAlone(): void
	{
		$this->assertTrue(sender_newsletter_subscribe('a@example.com', self::CONFIG, $this->transport(array(array(200, self::subscriber('active', array('grp1')))))));
		$this->assertCount(1, $this->calls);
	}

	public function testSigningUpAgainAfterTheMailLinkMakesTheSubscriberActive(): void
	{
		$ok = sender_newsletter_subscribe('a@example.com', self::CONFIG, $this->transport(array(
			array(200, self::subscriber('unsubscribed', array('grp1'))),
			array(200, array('success' => true, 'message' => 'Success', 'data' => array())),
			array(200, array('success' => true, 'message' => array('subscribers_added_to_group' => array('a@example.com')))),
		)));
		$this->assertTrue($ok);
		$this->assertSame('PATCH', $this->calls[1]['method']);
		$this->assertSame(array('subscriber_status' => 'ACTIVE'), $this->calls[1]['body']);
	}

	public function testASenderErrorIsReportedAsAFailedSignUp(): void
	{
		$this->assertFalse(sender_newsletter_subscribe('a@example.com', self::CONFIG, $this->transport(array(array(500, null)))));
		$this->assertFalse(sender_newsletter_subscribe('a@example.com', self::CONFIG, $this->transport(array(
			array(404, null),
			array(200, array('success' => true, 'message' => array('subscribers_added_to_group' => array()))),
			array(422, array('message' => 'The given data was invalid.', 'errors' => array('email' => array('Required value, email')))),
		))));
	}

	public function testSigningOffOnlyLeavesTheNewsletterGroup(): void
	{
		$this->assertTrue(sender_newsletter_unsubscribe('a@example.com', self::CONFIG, $this->transport(array(array(200, array('success' => true, 'message' => 'Removed tag'))))));
		$this->assertSame('DELETE', $this->calls[0]['method']);
		$this->assertSame('https://api.sender.net/v2/subscribers/groups/grp1', $this->calls[0]['url']);
		$this->assertSame(array('subscribers' => array('a@example.com'), 'trigger_automation' => false), $this->calls[0]['body']);
		$this->assertTrue(sender_newsletter_unsubscribe('a@example.com', self::CONFIG, $this->transport(array(array(404, null)))), 'not in Sender at all is off the list');
		$this->assertFalse(sender_newsletter_unsubscribe('a@example.com', self::CONFIG, $this->transport(array(array(0, null)))));
	}
}
