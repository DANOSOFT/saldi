<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- includes/senderNewsletter.php --- ver 5.1.1 --- 2026.12.14 ---
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261214 CL/PS Created: sign a user up for / off Saldi's newsletter in Sender.net (Personlige indstillinger > Notifikationer).
//                The API token and the group come from the web server environment (SALDI_SENDER_API_KEY, SALDI_SENDER_NEWSLETTER_GROUP); without both the feature is off and nothing is sent.
//                Sender API v2: https://api.sender.net/

if (!function_exists('sender_newsletter_config')) {

/**
 * The Sender.net settings from the web server environment, or null when the newsletter sign-up is
 * not configured on this installation (self-hosted installs, test servers).
 *
 * @return array{apiKey: string, group: string}|null
 */
function sender_newsletter_config(): ?array
{
	$apiKey = trim((string) getenv('SALDI_SENDER_API_KEY'));
	$group = trim((string) getenv('SALDI_SENDER_NEWSLETTER_GROUP'));
	if ($apiKey === '' || $group === '' || !preg_match('/^[A-Za-z0-9]{1,32}$/', $group)) {
		return null;
	}
	return array('apiKey' => $apiKey, 'group' => $group);
}

/**
 * One call to the Sender API. A transport can be passed in tests instead of curl.
 *
 * @param array<string, mixed>|null $body JSON body, or null for none.
 * @param callable|null $transport function (string $method, string $url, ?string $json, array $headers): array{status: int, body: string}
 * @return array{status: int, json: array<string, mixed>|null} status 0 when the server could not be reached.
 */
function sender_newsletter_request(string $method, string $path, ?array $body, string $apiKey, ?callable $transport = null): array
{
	$url = 'https://api.sender.net/v2/' . ltrim($path, '/');
	$json = ($body === null) ? null : json_encode($body);
	$headers = array(
		'Authorization: Bearer ' . $apiKey,
		'Content-Type: application/json',
		'Accept: application/json',
	);
	if ($transport !== null) {
		$raw = $transport($method, $url, $json, $headers);
	} else {
		$raw = sender_newsletter_curl($method, $url, $json, $headers);
	}
	$decoded = ($raw['body'] !== '') ? json_decode($raw['body'], true) : null;
	return array('status' => (int) $raw['status'], 'json' => is_array($decoded) ? $decoded : null);
}

/**
 * @param array<int, string> $headers
 * @return array{status: int, body: string}
 */
function sender_newsletter_curl(string $method, string $url, ?string $json, array $headers): array
{
	if (!function_exists('curl_init')) {
		return array('status' => 0, 'body' => '');
	}
	$ch = curl_init($url);
	curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
	curl_setopt($ch, CURLOPT_TIMEOUT, 6);
	if ($json !== null) {
		curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
	}
	$response = curl_exec($ch);
	$status = ($response === false) ? 0 : (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	// No curl_close(): a no-op since PHP 8.0 and deprecated in 8.5; the handle is freed when $ch goes out of scope.
	return array('status' => $status, 'body' => ($response === false) ? '' : (string) $response);
}

/**
 * Where $email stands with the newsletter group in Sender.
 *
 * @param array{apiKey: string, group: string} $config
 * @return string|null 'subscribed' (active and in the group), 'unsubscribed' (unsubscribed from all mail in Sender,
 *                     e.g. with the link in a mail), 'none' (unknown to Sender or not in the group), null when Sender
 *                     could not be asked.
 */
function sender_newsletter_status(string $email, array $config, ?callable $transport = null): ?string
{
	$r = sender_newsletter_request('GET', 'subscribers/' . rawurlencode($email), null, $config['apiKey'], $transport);
	if ($r['status'] === 404) {
		return 'none';
	}
	if ($r['status'] < 200 || $r['status'] > 299 || !isset($r['json']['data']) || !is_array($r['json']['data'])) {
		return null;
	}
	$data = $r['json']['data'];
	$emailStatus = isset($data['status']['email']) ? strtolower((string) $data['status']['email']) : '';
	if ($emailStatus !== '' && $emailStatus !== 'active') {
		return 'unsubscribed';
	}
	foreach (isset($data['subscriber_tags']) && is_array($data['subscriber_tags']) ? $data['subscriber_tags'] : array() as $tag) {
		if (is_array($tag) && isset($tag['id']) && (string) $tag['id'] === $config['group']) {
			return 'subscribed';
		}
	}
	return 'none';
}

/**
 * Sign $email up for the newsletter group. The user asked for it in Saldi, so a subscriber who
 * unsubscribed earlier (the link in a mail) is made active again.
 *
 * @param array{apiKey: string, group: string} $config
 */
function sender_newsletter_subscribe(string $email, array $config, ?callable $transport = null): bool
{
	$status = sender_newsletter_status($email, $config, $transport);
	if ($status === null) {
		return false;
	}
	if ($status === 'subscribed') {
		return true;
	}
	if ($status === 'none') {
		// Unknown to Sender, or known but outside the group: creating covers the first, adding to the group the second.
		$r = sender_newsletter_request('POST', 'subscribers/groups/' . $config['group'], array('subscribers' => array($email)), $config['apiKey'], $transport);
		if ($r['status'] >= 200 && $r['status'] <= 299 && !empty($r['json']['message']['subscribers_added_to_group'])) {
			return true;
		}
		$r = sender_newsletter_request('POST', 'subscribers', array('email' => $email, 'groups' => array($config['group'])), $config['apiKey'], $transport);
		return $r['status'] >= 200 && $r['status'] <= 299;
	}
	// 'unsubscribed': active again, then into the group.
	$r = sender_newsletter_request('PATCH', 'subscribers/' . rawurlencode($email), array('subscriber_status' => 'ACTIVE'), $config['apiKey'], $transport);
	if ($r['status'] < 200 || $r['status'] > 299) {
		return false;
	}
	$r = sender_newsletter_request('POST', 'subscribers/groups/' . $config['group'], array('subscribers' => array($email)), $config['apiKey'], $transport);
	return $r['status'] >= 200 && $r['status'] <= 299;
}

/**
 * Take $email out of the newsletter group. Other groups and the subscriber itself are left alone
 * (service messages about the account may still need to reach them).
 *
 * @param array{apiKey: string, group: string} $config
 */
function sender_newsletter_unsubscribe(string $email, array $config, ?callable $transport = null): bool
{
	$r = sender_newsletter_request('DELETE', 'subscribers/groups/' . $config['group'], array('subscribers' => array($email), 'trigger_automation' => false), $config['apiKey'], $transport);
	// 404: not in Sender at all, so not on the list either.
	return ($r['status'] >= 200 && $r['status'] <= 299) || $r['status'] === 404;
}

}
