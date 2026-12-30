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
 * \file    irest/dev/tests/unit/ImRstServicesTest.php
 * \ingroup irest
 * \brief   Unit tests of ImRstServices without network nor real database.
 */

use PHPUnit\Framework\TestCase;

/**
 * Database of one table: the documents of the mode "push", kept in memory.
 */
class ImRstTestDb
{
	/** @var array<string,string> Content by key, the key of another entity than the first starting with "<entity>:" */
	public $documents = array();

	/** @var array<int,string> Transactions and writes, in order */
	public $calls = array();

	/** @var bool Whether the writes fail */
	public $failing = false;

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
	 * @return mixed
	 */
	public function query($sql)
	{
		$entity = preg_match("/entity = (\d+)|VALUES \((\d+),/", $sql, $match) ? (int) end($match) : 0;
		$prefix = $entity === 1 ? '' : $entity.':';
		if (preg_match("/^SELECT content.*doc_key = '([^']+)'/", $sql, $match)) {
			$this->calls[] = strpos($sql, 'FOR UPDATE') !== false ? 'lock' : 'read';

			return new ArrayObject(isset($this->documents[$prefix.$match[1]]) ? array((object) array('content' => $this->documents[$prefix.$match[1]], 'tms' => 0)) : array());
		}
		if (strpos($sql, 'SELECT MAX(tms)') === 0) {
			return new ArrayObject(array((object) array('last_write' => $prefix !== '' || $this->documents === array() ? null : 1)));
		}
		if (strpos($sql, 'SELECT note') === 0) {
			return new ArrayObject(array((object) array('note' => '{"lastactivationversion":"0.2.0"}')));
		}
		$this->calls[] = 'write';
		if ($this->failing) {
			return false;
		}
		if (preg_match("/^INSERT .* VALUES \(\d+, '([^']+)', '(.*)', '[^']*'\)$/s", $sql, $match)) {
			$this->documents[$prefix.$match[1]] = stripslashes($match[2]);
		} elseif (preg_match("/^UPDATE .* SET content = '(.*)' WHERE doc_key = '([^']+)'/s", $sql, $match)) {
			$this->documents[$prefix.$match[2]] = stripslashes($match[1]);
		}

		return new ArrayObject();
	}

	/**
	 * @param  mixed $result Result of query()
	 * @return object|false
	 */
	public function fetch_object($result)
	{
		return $result[0] ?? false;
	}

	/**
	 * @param  mixed $result Result of query()
	 * @return void
	 */
	public function free($result)
	{
	}

	/**
	 * @param  mixed $date Date
	 * @return int
	 */
	public function jdate($date)
	{
		return (int) $date;
	}

	/**
	 * @param  int $date Date
	 * @return string
	 */
	public function idate($date)
	{
		return (string) $date;
	}

	/**
	 * @return string
	 */
	public function lasterror()
	{
		return 'test';
	}

	/**
	 * @return void
	 */
	public function begin()
	{
		$this->calls[] = 'begin';
	}

	/**
	 * @return void
	 */
	public function commit()
	{
		$this->calls[] = 'commit';
	}

	/**
	 * @return void
	 */
	public function rollback()
	{
		$this->calls[] = 'rollback';
	}
}

/**
 * Services of i-REST: declarations of the modules, rows of the page, requests in mode "push".
 */
class ImRstServicesTest extends TestCase
{
	/** @var ImRstTestDb Documents in memory */
	private $documents;

	/**
	 * Module in mode "push", iAvance enabled with its declaration.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf, $db;

		$this->documents = new ImRstTestDb();
		$db = $this->documents;
		$conf->global->IM_RST_MODE = 'push';
		$conf->modules = array('irest' => 'irest', 'iavance' => 'iavance');
		$conf->modules_parts = array('irest' => array('iavance' => array('contract' => 1, 'services' => array('immediate_advance'))));
	}

	/**
	 * Clears what a test has set.
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf, $db;

		$db = null;
		$conf->global = new stdClass();
		unset($conf->modules, $conf->modules_parts);
	}

	/**
	 * Service as i-REST gives it.
	 *
	 * @param  string              $code    Code
	 * @param  string              $state   State
	 * @param  array<string,mixed> $changes Fields replaced
	 * @return array<string,mixed>
	 */
	private static function service($code, $state, $changes = array())
	{
		$request = $changes['request'] ?? null;

		return $changes + array(
			'last_read' => $request === null ? null : array('id' => $request['id'], 'requested_at' => $request['requested_at']),
			'code' => $code,
			'module' => $code === 'immediate_advance' ? 'iavance' : 'irest',
			'labels' => array('fr' => 'Libellé', 'en' => 'Label'),
			'state' => $state,
			'lines' => array(),
			'request' => null,
		);
	}

	/**
	 * Writes the document of the services as i-REST does.
	 *
	 * @param  array<int,array<string,mixed>> $services Services
	 * @param  string                         $requests "open" or the kind of demonstration
	 * @return void
	 */
	private function pushed($services, $requests = 'open')
	{
		$this->documents->documents['services'] = (string) json_encode(array('contract' => 1, 'connection' => array('id' => 3, 'label' => 'Dolibarr A'), 'requests' => $requests, 'services' => $services));
	}

	/**
	 * Rows of the page by code.
	 *
	 * @param  ImRstClient|null $client Client, a new one by default
	 * @return array<string,array<string,mixed>>
	 */
	private function rows($client = null)
	{
		return array_column((new ImRstServices($this->documents, $client ?? new ImRstClient()))->overview('fr_FR'), null, 'code');
	}

	/**
	 * User who asks.
	 *
	 * @return object
	 */
	private static function user()
	{
		return (object) array('login' => 'admin', 'id' => 1);
	}

	/**
	 * The descriptor of this module declares the services the class knows as its own.
	 *
	 * @return void
	 */
	public function testTheDescriptorDeclaresTheOwnServices()
	{
		$list = "'".implode("', '", ImRstServices::OWN_SERVICES)."'";
		$this->assertStringContainsString("'irest' => array('contract' => ".ImRstServices::CONTRACT.", 'services' => array(".$list."))", im_rst_test_source('core/modules/modIrest.class.php'));
	}

	/**
	 * A declaration that cannot be read is left out and named; it never takes a service of another module.
	 *
	 * @return void
	 */
	public function testDeclarations()
	{
		$read = ImRstServices::readDeclarations(array(
			'iavance' => array('contract' => 1, 'services' => array('immediate_advance', 'ticket_billing')),
			'future' => array('contract' => 2, 'services' => array('x')),
			'odd' => array('contract' => 1, 'services' => array('<b>', 5)),
			'text' => '1',
		));

		$this->assertSame(array('ticket_billing' => 'irest', 'entity_sync' => 'irest', 'quote_projects' => 'irest', 'public_registers' => 'irest', 'immediate_advance' => 'iavance'), $read['services']);
		$this->assertSame(array('future', 'odd', 'text'), $read['ignored']);
	}

	/**
	 * The declaration of a disabled module left in the configuration does not count.
	 *
	 * @return void
	 */
	public function testADisabledModuleDeclaresNothing()
	{
		global $conf;

		unset($conf->modules['iavance']);
		$this->assertArrayNotHasKey('immediate_advance', ImRstServices::declarations()['services']);
	}

	/**
	 * Without an answer of i-REST the declared services stay listed, their state unknown, and nothing is asked for.
	 *
	 * @return void
	 */
	public function testNoAnswer()
	{
		$client = new ImRstClient();
		$rows = $this->rows($client);
		$this->assertSame('not_pushed', $client->error);
		$this->assertCount(5, $rows);
		$this->assertSame(array('unknown'), array_values(array_unique(array_column($rows, 'state'))));
		$this->assertSame(array(false), array_values(array_unique(array_column($rows, 'requestable'))));

		// An older i-REST writes its other documents, never this one
		$this->documents->documents['status'] = '{}';
		$this->rows($client);
		$this->assertSame('services_unknown', $client->error);
	}

	/**
	 * A service whose module is absent is shown only when it is in place, and is never asked for.
	 *
	 * @return void
	 */
	public function testAServiceOfAnAbsentModule()
	{
		global $conf;

		$line = array('state' => 'in_service', 'connection' => 'URSSAF A');
		$conf->modules_parts = array();
		$this->pushed(array(self::service('immediate_advance', 'available')));
		$row = $this->rows()['immediate_advance'];
		$this->assertSame(array('undeclared', false), array($row['module_state'], $row['requestable']));

		unset($conf->modules['iavance']);
		$this->assertArrayNotHasKey('immediate_advance', $this->rows());
		$this->pushed(array(self::service('immediate_advance', 'in_service', array('lines' => array($line)))));
		$this->assertSame('disabled', $this->rows()['immediate_advance']['module_state']);
	}

	/**
	 * A request is written for i-REST, shown as sent until i-REST has read it, then i-REST gives the state.
	 *
	 * @return void
	 */
	public function testRequestInModePush()
	{
		$this->pushed(array(self::service('immediate_advance', 'available'), self::service('entity_sync', 'available')));
		$services = new ImRstServices($this->documents, new ImRstClient());
		$this->assertTrue($services->request('immediate_advance', self::user()));
		$this->assertTrue($services->request('entity_sync', self::user()));
		$this->assertSame(array('begin', 'lock'), array_slice(array_values(array_diff($this->documents->calls, array('read'))), 0, 2));

		$document = json_decode($this->documents->documents['service-requests'], true);
		$this->assertSame(1, $document['version']);
		$this->assertSame(array('immediate_advance', 'entity_sync'), array_column($document['requests'], 'service'));
		$request = $document['requests'][0];
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $request['id']);
		$this->assertSame(array('0.2.0', 'admin'), array($request['module_version'], $request['user']));
		$this->assertSame(array('id', 'service', 'module_version', 'user', 'date'), array_keys($request));
		$row = $this->rows()['immediate_advance'];
		$this->assertSame(array('sent', false), array($row['state'], $row['requestable']));

		// Asked twice before i-REST reads it: nothing is written again
		$client = new ImRstClient();
		$this->assertFalse((new ImRstServices($this->documents, $client))->request('immediate_advance', self::user()));
		$this->assertSame('not_requestable', $client->error);

		$answered = array('id' => $request['id'], 'status' => 'refused', 'reason' => 'Not now', 'requested_at' => $request['date']);
		$this->pushed(array(self::service('immediate_advance', 'refused', array('request' => $answered))));
		$row = $this->rows()['immediate_advance'];
		$this->assertSame(array('refused', 'Not now', true), array($row['state'], $row['reason'], $row['requestable']));
	}

	/**
	 * A request that i-REST has read and left out no longer waits to be read: the state of i-REST is shown.
	 *
	 * @return void
	 */
	public function testARequestLeftOutIsNotShownAsSent()
	{
		$this->documents->documents['service-requests'] = (string) json_encode(array('version' => 1, 'requests' => array(
			array('id' => 'second', 'service' => 'entity_sync', 'date' => '2026-12-02T10:00:03+00:00'),
		)));
		$service = self::service('entity_sync', 'refused', array('request' => array('id' => 'first', 'reason' => 'R', 'requested_at' => '2026-12-02T10:00:00+00:00')));
		$this->pushed(array($service));
		$this->assertSame('sent', $this->rows()['entity_sync']['state']);
		$service['last_read'] = array('id' => 'second', 'requested_at' => '2026-12-02T10:00:03+00:00');
		$this->pushed(array($service));
		$this->assertSame('refused', $this->rows()['entity_sync']['state']);
	}

	/**
	 * Each entity has its own state and its own requests.
	 *
	 * @return void
	 */
	public function testEachEntityHasItsServices()
	{
		global $conf;

		$this->pushed(array(self::service('entity_sync', 'available')));
		$this->assertTrue((new ImRstServices($this->documents, new ImRstClient()))->request('entity_sync', self::user()));
		$first = $this->documents->documents;
		$entity = $conf->entity;
		$conf->entity = 2;
		try {
			$this->assertSame('unknown', $this->rows()['entity_sync']['state']);
			$this->documents->documents['2:services'] = $first['services'];
			$this->assertSame('available', $this->rows()['entity_sync']['state']);
			$this->assertTrue((new ImRstServices($this->documents, new ImRstClient()))->request('entity_sync', self::user()));
			$this->assertSame($first['service-requests'], $this->documents->documents['service-requests']);
			$this->assertNotSame($first['service-requests'], $this->documents->documents['2:service-requests']);
		} finally {
			$conf->entity = $entity;
		}
	}

	/**
	 * A request older than the one i-REST knows (Dolibarr restored from a backup) does not hide the state.
	 *
	 * @return void
	 */
	public function testAnOldRequestDoesNotHideTheState()
	{
		$this->documents->documents['service-requests'] = (string) json_encode(array('version' => 1, 'requests' => array(
			array('id' => 'old', 'service' => 'entity_sync', 'date' => '2026-12-01T10:00:00+00:00'),
			array('id' => 'old2', 'service' => 'quote_projects', 'date' => '2026-12-01T10:00:00+00:00'),
			'broken',
		)));
		$this->pushed(array(
			self::service('entity_sync', 'refused', array('request' => array('id' => 'new', 'reason' => 'R', 'requested_at' => '2026-12-02T10:00:00+00:00'))),
			self::service('quote_projects', 'in_service', array('lines' => array(array('state' => 'in_service')))),
		));
		$rows = $this->rows();
		$this->assertSame('refused', $rows['entity_sync']['state']);
		$this->assertSame('in_service', $rows['quote_projects']['state']);
	}

	/**
	 * Nothing is asked for during a demonstration, nor a service this Dolibarr does not declare.
	 *
	 * @return void
	 */
	public function testRequestsRefusedHere()
	{
		$client = new ImRstClient();
		$services = new ImRstServices($this->documents, $client);
		$this->pushed(array(self::service('entity_sync', 'available')), 'simulation');
		$this->assertFalse($services->request('entity_sync', self::user()));
		$this->assertSame('demonstration_open', $client->error);

		$this->pushed(array(self::service('entity_sync', 'available')));
		$this->assertFalse($services->request('glpi_metrics', self::user()));
		$this->assertSame('not_requestable', $client->error);
		$this->assertArrayNotHasKey('service-requests', $this->documents->documents);
	}

	/**
	 * A request that could not be written is said and leaves no open transaction.
	 *
	 * @return void
	 */
	public function testRequestNotWritten()
	{
		$this->pushed(array(self::service('entity_sync', 'available')));
		$this->documents->failing = true;
		$client = new ImRstClient();
		$this->assertFalse((new ImRstServices($this->documents, $client))->request('entity_sync', self::user()));
		$this->assertSame('request_not_written', $client->error);
		$this->assertSame('rollback', end($this->documents->calls));
	}
}
