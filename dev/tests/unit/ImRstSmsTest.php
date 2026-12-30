<?php
/* Copyright (C) 2026 I-Motion SARL
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    dev/tests/unit/ImRstSmsTest.php
 * \brief   Unit tests of the SMS of the modules (irest:ADR-0017) without network nor database.
 */

require_once IM_RST_TEST_ROOT.'/class/imrstsms.class.php';

use PHPUnit\Framework\TestCase;

/**
 * Database without any row: the versions of the modules are unknown.
 */
class ImRstTestEmptyDb
{
	/**
	 * @param  string $text Text
	 * @return string
	 */
	public function escape($text)
	{
		return addslashes((string) $text);
	}

	/**
	 * @param  string $sql Query
	 * @return bool
	 */
	public function query($sql)
	{
		return false;
	}
}

/**
 * SMS through the point of exchange: assignment, sender, identifiers, failures, own readings.
 */
class ImRstSmsTest extends TestCase
{
	/** @var array<int,array<string,mixed>> Calls received by the sender, in order */
	private $sent = array();

	/** @var array<string,array{http_code:int,body:mixed,duration:int}> Answer by "METHOD path" */
	private $answers = array();

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf;

		$conf->modules = array('irest' => 'irest', 'imeka' => 'imeka', 'iavance' => 'iavance');
		$conf->modules_parts = array('irest' => array(
			'imeka' => array('contract' => 2, 'services' => array('sms' => array('contract' => 1))),
			'iavance' => array('contract' => 2, 'services' => array('sms' => array('contract' => 1))),
		));
		$conf->global->IM_RST_API_URL = 'https://irest.test';
		$conf->global->IM_RST_API_KEY = 'key-of-dolibarr';
		$conf->global->IM_RST_SMS_KEY = 'key-of-sms';
		$conf->global->IM_RST_ASSIGNMENTS = json_encode(array('sms' => array('imeka')));
		$operations = array();
		foreach (array('offer' => array('GET', 'offer'), 'preview' => array('POST', 'preview'), 'send' => array('POST', 'messages'), 'state' => array('GET', 'messages/{id}'), 'usage' => array('GET', 'usage')) as $code => $route) {
			$operations[] = array('code' => $code, 'method' => $route[0], 'path' => '/api/v1/sms/'.$route[1], 'writes' => $code === 'send', 'contract' => 1);
		}
		$this->sent = array();
		$this->answers = array(
			'GET /api/v1/services' => self::answer(200, array('contract' => 2, 'services' => array(array(
				'code' => 'sms', 'module' => 'irest', 'state' => 'in_service', 'lines' => array(), 'operations' => $operations,
				'connection' => array('type' => 'sms', 'role' => 'attached', 'sandbox' => 'inactive'), 'module_minimum' => '1.5.0',
			)))),
			'GET /api/v1/sandbox' => self::answer(200, array('state' => 'inactive')),
			'GET /api/v1/sms/offer' => self::answer(200, array('service' => 'active', 'sender' => 'GARAGE')),
			'POST /api/v1/sms/messages' => self::answer(200, array('id' => 'm-1', 'state' => 'accepted', 'sms' => 1)),
			'GET /api/v1/sms/messages/m-1' => self::answer(200, array('id' => 'm-1', 'state' => 'delivered', 'sms' => 1)),
		);
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		foreach (array('IM_RST_API_URL', 'IM_RST_API_KEY', 'IM_RST_SMS_KEY', 'IM_RST_ASSIGNMENTS') as $name) {
			unset($conf->global->$name);
		}
		unset($conf->modules, $conf->modules_parts);
		(new ImRstExchange(null))->forget();
	}

	/**
	 * @param  int   $code HTTP code
	 * @param  mixed $body Decoded body
	 * @return array{http_code:int,body:mixed,duration:int}
	 */
	private static function answer($code, $body)
	{
		return array('http_code' => $code, 'body' => $body, 'duration' => 3);
	}

	/**
	 * @param  string $module Calling module
	 * @return ImRstSms
	 */
	private function sms($module = 'imeka')
	{
		return new ImRstSms(new ImRstExchange(new ImRstTestEmptyDb(), function ($url, $key, $method, $path, $query, $body, $headers, $timeout) {
			$this->sent[] = array('key' => $key, 'path' => $path, 'body' => $body);

			return $this->answers[$method.' '.$path] ?? self::answer(404, array('error' => 'not_found'));
		}), $module);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function message()
	{
		return array('id' => 'm-1', 'nature' => 'work_ready', 'to' => '0612345678', 'text' => 'Pret', 'deadline' => 1799150400);
	}

	/**
	 * @return void
	 */
	public function testAMessageIsSentOnceWithTheKeyOfTheSms()
	{
		$sms = $this->sms();
		$this->assertSame('accepted', $sms->send(self::message())['state'] ?? null);
		$call = end($this->sent);
		$this->assertSame('key-of-sms', $call['key']);
		$this->assertSame(array('id' => 'm-1', 'nature' => 'work_ready', 'to' => '0612345678', 'text' => 'Pret', 'deadline' => gmdate(DATE_ATOM, 1799150400), 'just_requested' => false), $call['body']);
		$this->assertCount(1, array_keys(array_column($this->sent, 'path'), '/api/v1/sms/messages', true));
		$this->assertSame('delivered', $sms->state('m-1')['state'] ?? null);
	}

	/**
	 * @return void
	 */
	public function testAMessageThatNamesASenderIsRefusedBeforeAnyCall()
	{
		$sms = $this->sms();
		$this->assertNull($sms->send(self::message() + array('sender' => 'BANQUE')));
		$this->assertSame('sender_refused', $sms->error);
		$this->assertNull($sms->send(array('deadline' => '2027-01-05') + self::message()));
		$this->assertSame('invalid_message', $sms->error);
		$this->assertSame(array(), $this->sent);

		$exchange = new ImRstExchange(new ImRstTestEmptyDb(), function () {
			$this->sent[] = array('path' => 'any');

			return $this->answers['GET /api/v1/services'];
		});
		$this->assertNull($exchange->call('imeka', 'sms', 'send', self::message() + array('sender' => 'BANQUE')));
		$this->assertSame('sender_refused', $exchange->error);
	}

	/**
	 * @return void
	 */
	public function testOnlyTheModulesItIsAssignedToSend()
	{
		global $conf;

		$other = $this->sms('iavance');
		$this->assertNull($other->send(self::message()));
		$this->assertSame('not_assigned', $other->error);
		unset($conf->global->IM_RST_ASSIGNMENTS);
		$sms = $this->sms();
		$this->assertNull($sms->send(self::message()));
		$this->assertSame('not_assigned', $sms->error, 'nobody has the SMS by default');
	}

	/**
	 * @return void
	 */
	public function testThisModuleReadsTheStateButSendsNothing()
	{
		$own = $this->sms('irest');
		$this->assertSame('GARAGE', $own->offer()['sender'] ?? null);
		$this->assertNull($own->send(self::message()));
		$this->assertSame('not_declared', $own->error);
	}

	/**
	 * @return void
	 */
	public function testAFailureIsGivenBackWithoutASecondCall()
	{
		$sms = $this->sms();
		foreach (array(array(0, null, 'unavailable'), array(502, array('error' => 'unavailable'), 'unavailable'), array(422, array('error' => 'invalid_request'), 'invalid_request')) as $case) {
			$this->sent = array();
			$this->answers['POST /api/v1/sms/messages'] = self::answer($case[0], $case[1]);
			$this->assertNull($sms->send(self::message()));
			$this->assertSame($case[2], $sms->error);
			$this->assertCount(1, array_keys(array_column($this->sent, 'path'), '/api/v1/sms/messages', true));
		}
	}
}
