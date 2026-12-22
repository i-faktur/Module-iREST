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
 * \file    dev/tests/unit/ImRstExchangeTest.php
 * \brief   Unit tests of the point of exchange (irest:ADR-0014, step 3) without network nor database.
 */

require_once IM_RST_TEST_ROOT.'/class/imrstkeyring.class.php';
require_once IM_RST_TEST_ROOT.'/class/imrstexchange.class.php';
require_once IM_RST_TEST_ROOT.'/class/imrstimport.class.php';

use PHPUnit\Framework\TestCase;

/**
 * Database of the constants of several entities, for the import.
 */
class ImRstTestConstDb
{
	/** @var array<int,array<string,string>> Value by name, by entity */
	public $constants = array();

	/** @var bool Whether the writings of a constant fail (a database error) */
	public $failWrites = false;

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
		if (preg_match("/^SELECT name as name, value as value FROM llx_const WHERE entity = (\d+)/", $sql, $match)) {
			$rows = array();
			foreach ($this->constants[(int) $match[1]] ?? array() as $name => $value) {
				if (strpos($sql, "'".$name."'") !== false) {
					$rows[] = (object) array('name' => $name, 'value' => $value);
				}
			}

			return new ArrayIterator($rows);
		}
		if (preg_match("/^DELETE FROM llx_const WHERE name = '([^']+)' AND entity = (\d+)/", $sql, $match)) {
			return true;
		}
		if (preg_match("/^INSERT INTO llx_const\(name, value, type, visible, note, entity\) VALUES \('([^']+)', '([^']*)', '[^']*', \d+, [^,]+, (\d+)\)/", $sql, $match)) {
			if ($this->failWrites) {
				return false;
			}
			$this->constants[(int) $match[3]][$match[1]] = stripslashes($match[2]);

			return true;
		}

		return true;
	}

	/**
	 * @param  mixed       $resql Result
	 * @return object|null
	 */
	public function fetch_object($resql)
	{
		if (!$resql instanceof ArrayIterator || !$resql->valid()) {
			return null;
		}
		$row = $resql->current();
		$resql->next();

		return $row;
	}

	/**
	 * @param  mixed $resql Result
	 * @return void
	 */
	public function free($resql)
	{
	}

	/**
	 * @return string
	 */
	public function lasterror()
	{
		return '';
	}

	/**
	 * @return int
	 */
	public function begin()
	{
		return 1;
	}

	/**
	 * @return int
	 */
	public function commit()
	{
		return 1;
	}

	/**
	 * @return int
	 */
	public function rollback()
	{
		return 1;
	}

	/**
	 * @param  string $text Text
	 * @return string
	 */
	public function encrypt($text)
	{
		return "'".addslashes($text)."'";
	}

	/**
	 * @param  string $field Field
	 * @return string
	 */
	public function decrypt($field)
	{
		return $field;
	}
}

/**
 * Point of exchange: declarations in contract 2, assignment, choice of the key, sandbox, import of the settings.
 */
class ImRstExchangeTest extends TestCase
{
	/** @var array<int,array<string,mixed>> Calls received by the sender, in order */
	private $sent = array();

	/** @var array<string,array{http_code:int,body:mixed,duration:int}> Answer by "METHOD path" */
	private $answers = array();

	/**
	 * Setup of an entity whose offer serves the immediate advance with the URSSAF connection.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf;

		$conf->modules = array('irest' => 'irest', 'iavance' => 'iavance', 'icatalog' => 'icatalog');
		$conf->modules_parts = array('irest' => array(
			'iavance' => array('contract' => 2, 'services' => array('immediate_advance' => array('contract' => 1))),
			'icatalog' => array('contract' => 1, 'services' => array('product_sheets')),
		));
		$conf->global->IM_RST_API_URL = 'https://irest.test/';
		$conf->global->IM_RST_API_KEY = 'key-of-dolibarr';
		$conf->global->IM_RST_URSSAF_KEY = 'key-of-urssaf';
		$conf->global->IM_RST_PRODUCT_SHEETS_KEY = '';
		$this->sent = array();
		$this->answers = array(
			'GET /api/v1/services' => self::answer(200, array('contract' => 2, 'services' => array(
				self::service('immediate_advance', 'iavance', 'urssaf', 'inactive'),
				self::service('product_sheets', 'icatalog', 'product_sheets', 'inactive'),
			))),
			'GET /api/v1/sandbox' => self::answer(200, array('state' => 'active')),
			'GET /api/v1/immediate-advance/status' => self::answer(200, array('sandbox' => false)),
			'POST /api/v1/immediate-advance/customers' => self::answer(201, array('id' => 'c-1')),
			'GET /api/v1/immediate-advance/customers/c%2F1' => self::answer(200, array('id' => 'c/1')),
		);
	}

	/**
	 * Constants and modules set by the tests are removed.
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		foreach (array('IM_RST_API_URL', 'IM_RST_API_KEY', 'IM_RST_URSSAF_KEY', 'IM_RST_PRODUCT_SHEETS_KEY', 'IM_RST_ASSIGNMENTS', 'IM_RST_TIMEOUT') as $name) {
			unset($conf->global->$name);
		}
		unset($conf->modules, $conf->modules_parts);
		(new ImRstExchange(null))->forget();
	}

	/**
	 * Answer of the fake i-REST.
	 *
	 * @param  int   $code HTTP code
	 * @param  mixed $body Decoded body
	 * @return array{http_code:int,body:mixed,duration:int}
	 */
	private static function answer($code, $body)
	{
		return array('http_code' => $code, 'body' => $body, 'duration' => 3);
	}

	/**
	 * Service of the offer in contract 2.
	 *
	 * @param  string $code    Code
	 * @param  string $module  Module named by i-REST
	 * @param  string $type    Type of the connection that serves it
	 * @param  string $sandbox Mode of the sandbox of the connection
	 * @return array<string,mixed>
	 */
	private static function service($code, $module, $type, $sandbox)
	{
		return array(
			'code' => $code,
			'module' => $module,
			'state' => 'in_service',
			'lines' => array(),
			'operations' => array(
				array('code' => 'status', 'method' => 'GET', 'path' => '/api/v1/immediate-advance/status', 'writes' => false, 'contract' => 1),
				array('code' => 'customer', 'method' => 'POST', 'path' => '/api/v1/immediate-advance/customers', 'writes' => true, 'contract' => 1),
				array('code' => 'customer_read', 'method' => 'GET', 'path' => '/api/v1/immediate-advance/customers/{id}', 'writes' => false, 'contract' => 1),
			),
			'connection' => array('type' => $type, 'role' => 'attached', 'sandbox' => $sandbox),
			'module_minimum' => '1.0.0',
		);
	}

	/**
	 * Façade whose calls go to the fake i-REST of the test.
	 *
	 * @return ImRstExchange
	 */
	private function exchange()
	{
		return new ImRstExchange(null, function ($url, $key, $method, $path, $query, $body, $headers, $timeout) {
			$this->sent[] = array('url' => $url, 'key' => $key, 'method' => $method, 'path' => $path, 'query' => $query, 'body' => $body, 'headers' => $headers, 'timeout' => $timeout);

			return $this->answers[$method.' '.$path] ?? self::answer(404, array('error' => 'not_found'));
		});
	}

	/**
	 * A declaration in contract 2 gives the contract of each service; contract 1 is still read.
	 *
	 * @return void
	 */
	public function testDeclarationsOfContractTwoAreRead()
	{
		$read = ImRstServices::readDeclarations(array(
			'iavance' => array('contract' => 2, 'services' => array('immediate_advance' => array('contract' => 1))),
			'icatalog' => array('contract' => 1, 'services' => array('product_sheets')),
			'broken' => array('contract' => 2, 'services' => array('immediate_advance')),
			'future' => array('contract' => 3, 'services' => array()),
		));

		$this->assertSame('iavance', $read['services']['immediate_advance']);
		$this->assertSame(array('iavance' => 1), $read['contracts']['immediate_advance']);
		$this->assertSame(array('icatalog' => 1), $read['contracts']['product_sheets']);
		$this->assertSame(array('broken', 'future'), $read['ignored']);
	}

	/**
	 * Without a choice of the administrator, a service is assigned to the module the catalogue of i-REST names.
	 *
	 * @return void
	 */
	public function testAServiceIsAssignedToTheModuleNamedByIrestUnlessChosen()
	{
		global $conf;

		$declared = array('contracts' => array('immediate_advance' => array('iavance' => 1, 'other' => 1)));
		$this->assertSame(array('iavance'), ImRstServices::assignedModules('immediate_advance', $declared, 'iavance'));
		$this->assertSame(array(), ImRstServices::assignedModules('immediate_advance', $declared, 'absent'));

		$conf->global->IM_RST_ASSIGNMENTS = json_encode(array('immediate_advance' => array('other', 'ghost')));
		$this->assertSame(array('other'), ImRstServices::assignedModules('immediate_advance', $declared, 'iavance'));
	}

	/**
	 * The key is the one of the connection that serves the service, and both versions are sent.
	 *
	 * @return void
	 */
	public function testACallUsesTheKeyOfTheConnectionThatServesTheService()
	{
		$answer = $this->exchange()->call('iavance', 'immediate_advance', 'status', null, array('version' => '1.3.0'));

		$this->assertSame(200, $answer['http_code'] ?? null);
		$this->assertCount(2, $this->sent);
		$this->assertSame('key-of-dolibarr', $this->sent[0]['key'], 'the offer is read with the key of this Dolibarr');
		$this->assertSame(array('contract' => '2'), $this->sent[0]['query']);
		$call = $this->sent[1];
		$this->assertSame('https://irest.test', $call['url']);
		$this->assertSame('key-of-urssaf', $call['key']);
		$this->assertContains('X-Irest-Client: iavance/1.3.0', $call['headers']);
		$this->assertContains('X-Irest-Relay: irest-dolibarr/'.ImRstClient::MODULE_VERSION, $call['headers']);
		$this->assertContains('X-Irest-Sandbox: 0', $call['headers']);
		$this->assertSame('', $answer['content'], 'a sender that gives no raw text gives an empty one');
	}

	/**
	 * An answer that is not JSON (an error page of a proxy) is given back as raw text, for the trace of the module.
	 *
	 * @return void
	 */
	public function testAnAnswerThatIsNotJsonIsGivenBackAsRawText()
	{
		$this->answers['GET /api/v1/immediate-advance/status'] = array('http_code' => 502, 'body' => null, 'content' => '<html>Bad gateway</html>', 'duration' => 3);

		$answer = $this->exchange()->call('iavance', 'immediate_advance', 'status', null, array('version' => '1.3.0'));

		$this->assertSame(502, $answer['http_code'] ?? null);
		$this->assertNull($answer['body']);
		$this->assertSame('<html>Bad gateway</html>', $answer['content']);
	}

	/**
	 * Before an operation that writes, the mode is read fresh: the cached offer says inactive, i-REST says active.
	 *
	 * @return void
	 */
	public function testTheSandboxIsReadFreshBeforeAnOperationThatWrites()
	{
		$answer = $this->exchange()->call('iavance', 'immediate_advance', 'customer', array('name' => 'X'), array('version' => '1.3.0'));

		$this->assertSame(201, $answer['http_code'] ?? null);
		$this->assertTrue($answer['sandbox'] ?? null);
		$this->assertSame('/api/v1/sandbox', $this->sent[1]['path']);
		$this->assertSame('key-of-urssaf', $this->sent[1]['key']);
		$this->assertContains('X-Irest-Sandbox: 1', $this->sent[2]['headers']);
		$this->assertSame(array('name' => 'X'), $this->sent[2]['body']);
	}

	/**
	 * A call the kept offer gives in simulation reads the mode fresh, even when it does not write: a session closed
	 * since then is not affirmed, so that no simulated answer is taken for a real one; a suspended connection keeps
	 * reading.
	 *
	 * @return void
	 */
	public function testACallInSimulationInTheKeptOfferReadsTheModeFresh()
	{
		$this->answers['GET /api/v1/services'] = self::answer(200, array('contract' => 2, 'services' => array(
			self::service('immediate_advance', 'iavance', 'urssaf', 'active'),
		)));
		$exchange = $this->exchange();

		$this->answers['GET /api/v1/sandbox'] = self::answer(200, array('state' => 'inactive'));
		$answer = $exchange->call('iavance', 'immediate_advance', 'status', null, array('version' => '1.3.0'));
		$this->assertFalse($answer['sandbox'] ?? null);
		$last = end($this->sent);
		$this->assertSame('/api/v1/immediate-advance/status', $last['path']);
		$this->assertContains('X-Irest-Sandbox: 0', $last['headers']);
		$this->assertContains('/api/v1/sandbox', array_column($this->sent, 'path'));

		$this->answers['GET /api/v1/sandbox'] = self::answer(200, array('state' => 'suspended'));
		$this->assertNotNull($exchange->call('iavance', 'immediate_advance', 'status', null, array('version' => '1.3.0')));

		$this->answers['GET /api/v1/sandbox'] = self::answer(0, null);
		$this->assertNull($exchange->call('iavance', 'immediate_advance', 'status', null, array('version' => '1.3.0')));
		$this->assertSame('sandbox_unknown', $exchange->error);
	}

	/**
	 * When the mode cannot be read before a writing operation, nothing is sent.
	 *
	 * @return void
	 */
	public function testNothingIsSentWhenTheSandboxModeIsUnknown()
	{
		$this->answers['GET /api/v1/sandbox'] = self::answer(0, null);
		$exchange = $this->exchange();

		$this->assertNull($exchange->call('iavance', 'immediate_advance', 'customer', array(), array('version' => '1.3.0')));
		$this->assertSame('sandbox_unknown', $exchange->error);
		$this->assertCount(2, $this->sent);
	}

	/**
	 * After a sandbox_mismatch, the offer is read again and the error is given back, the call is not sent again.
	 *
	 * @return void
	 */
	public function testASandboxMismatchReadsTheOfferAgainWithoutSendingTheCallAgain()
	{
		$this->answers['GET /api/v1/immediate-advance/status'] = self::answer(409, array('error' => 'sandbox_mismatch', 'message' => 'Sandbox.'));
		$answer = $this->exchange()->call('iavance', 'immediate_advance', 'status', null, array('version' => '1.3.0'));

		$this->assertSame(409, $answer['http_code'] ?? null);
		$this->assertSame('sandbox_mismatch', $answer['error'] ?? null);
		$this->assertSame('Sandbox.', $answer['message'] ?? null);
		$paths = array_column($this->sent, 'path');
		$this->assertSame(array('/api/v1/services', '/api/v1/immediate-advance/status', '/api/v1/services'), $paths);
	}

	/**
	 * The façade refuses, before any call to the operation, a module that does not declare the service, a service not
	 * assigned to the module, an operation absent from the offer, a missing parameter and a missing key.
	 *
	 * @return void
	 */
	public function testTheFaçadeRefusesWhatIsNotDeclaredAssignedOrOffered()
	{
		global $conf;

		$exchange = $this->exchange();
		$this->assertNull($exchange->call('icatalog', 'immediate_advance', 'status'));
		$this->assertSame('not_declared', $exchange->error);
		$this->assertNull($exchange->call('Bad-Name', 'immediate_advance', 'status'));
		$this->assertSame('invalid_module', $exchange->error);
		$this->assertNull($exchange->call('iavance', 'immediate_advance', 'delete_everything'));
		$this->assertSame('unknown_operation', $exchange->error);
		$this->assertNull($exchange->call('iavance', 'immediate_advance', 'customer_read'));
		$this->assertSame('missing_parameter', $exchange->error);
		$this->assertNull($exchange->call('icatalog', 'product_sheets', 'status'));
		$this->assertSame('no_key', $exchange->error, 'the product sheets have no key in the keyring');

		$conf->global->IM_RST_ASSIGNMENTS = json_encode(array('immediate_advance' => array()));
		$this->assertNull($exchange->call('iavance', 'immediate_advance', 'status'));
		$this->assertSame('not_assigned', $exchange->error);

		$this->assertSame(array('/api/v1/services'), array_column($this->sent, 'path'), 'the offer is read once, no operation is sent');
	}

	/**
	 * The parameters of the path are encoded; the time-out is bounded.
	 *
	 * @return void
	 */
	public function testThePathIsFilledWithEncodedValuesAndTheTimeoutIsBounded()
	{
		$answer = $this->exchange()->call('iavance', 'immediate_advance', 'customer_read', null, array('params' => array('id' => 'c/1'), 'version' => '1.3.0', 'timeout' => 500));

		$this->assertSame(200, $answer['http_code'] ?? null);
		$this->assertSame('/api/v1/immediate-advance/customers/c%2F1', $this->sent[1]['path']);
		$this->assertSame(ImRstExchange::MAX_TIMEOUT, $this->sent[1]['timeout']);
		$this->assertNull(ImRstExchange::fill('/a/{id}/{other}', array('id' => '1')));
	}

	/**
	 * A value "." or ".." of a parameter is refused: the call would reach another route.
	 *
	 * @return void
	 */
	public function testADotSegmentInAParameterIsRefused()
	{
		$exchange = $this->exchange();

		$this->assertNull($exchange->call('iavance', 'immediate_advance', 'customer_read', null, array('params' => array('id' => '..'), 'version' => '1.3.0')));
		$this->assertSame('invalid_parameter', $exchange->error);
		$this->assertSame(array('/api/v1/services'), array_column($this->sent, 'path'));
	}

	/**
	 * A suspended connection, or a mode i-REST does not name, sends nothing that writes.
	 *
	 * @return void
	 */
	public function testNothingThatWritesIsSentOnASuspendedConnectionOrAnUnknownMode()
	{
		$this->answers['GET /api/v1/sandbox'] = self::answer(200, array('state' => 'suspended'));
		$exchange = $this->exchange();
		$this->assertNull($exchange->call('iavance', 'immediate_advance', 'customer', array(), array('version' => '1.3.0')));
		$this->assertSame('sandbox_suspended', $exchange->error);

		$this->answers['GET /api/v1/sandbox'] = self::answer(200, array('state' => 'strange'));
		$this->assertNull($exchange->call('iavance', 'immediate_advance', 'customer', array(), array('version' => '1.3.0')));
		$this->assertSame('sandbox_unknown', $exchange->error);
		$this->assertNotContains('/api/v1/immediate-advance/customers', array_column($this->sent, 'path'));
	}

	/**
	 * Asked for the simulation only (data of a demonstration), a call is refused once the session is closed in i-REST,
	 * even when the kept offer still says it is open, and also for an operation that does not write.
	 *
	 * @return void
	 */
	public function testAskedForTheSimulationOnlyNothingIsSentForReal()
	{
		$exchange = $this->exchange();
		$this->answers['GET /api/v1/sandbox'] = self::answer(200, array('state' => 'inactive'));
		$this->assertNull($exchange->call('iavance', 'immediate_advance', 'customer', array(), array('version' => '1.3.0', 'sandbox_required' => true)));
		$this->assertSame('sandbox_required', $exchange->error);
		$this->assertNull($exchange->call('iavance', 'immediate_advance', 'status', null, array('version' => '1.3.0', 'sandbox_required' => true)));
		$this->assertSame('sandbox_required', $exchange->error);
		$this->assertSame(array(), array_values(array_filter(array_column($this->sent, 'path'), function ($path) {
			return strpos($path, '/api/v1/immediate-advance/') === 0;
		})));

		$this->answers['GET /api/v1/sandbox'] = self::answer(200, array('state' => 'active'));
		$result = $exchange->call('iavance', 'immediate_advance', 'customer', array(), array('version' => '1.3.0', 'sandbox_required' => true));
		$this->assertNotNull($result);
		$this->assertTrue($result['sandbox']);
	}

	/**
	 * The mode shown to the user is read fresh from i-REST, not in the kept offer: a session closed in i-REST is seen
	 * at once; an answer without a known mode gives null.
	 *
	 * @return void
	 */
	public function testTheModeIsReadFreshForWhatIsShown()
	{
		$exchange = $this->exchange();
		$this->answers['GET /api/v1/sandbox'] = self::answer(200, array('state' => 'active'));
		$this->assertSame('active', $exchange->sandboxMode('iavance', 'immediate_advance', 'status', array('version' => '1.3.0')));

		$this->answers['GET /api/v1/sandbox'] = self::answer(200, array('state' => 'inactive'));
		$this->assertSame('inactive', $exchange->sandboxMode('iavance', 'immediate_advance', 'status', array('version' => '1.3.0')));
		$this->assertSame(2, count(array_keys(array_column($this->sent, 'path'), '/api/v1/sandbox')));

		$this->answers['GET /api/v1/sandbox'] = self::answer(0, null);
		$this->assertNull($exchange->sandboxMode('iavance', 'immediate_advance', 'status', array('version' => '1.3.0')));
		$this->assertSame('sandbox_unknown', $exchange->error);
	}

	/**
	 * Without the address or the key of this Dolibarr, the offer is not read and nothing is sent.
	 *
	 * @return void
	 */
	public function testWithoutTheKeyOfThisDolibarrNothingIsSent()
	{
		global $conf;

		$conf->global->IM_RST_API_KEY = '';
		$exchange = $this->exchange();

		$this->assertNull($exchange->offer('immediate_advance'));
		$this->assertSame('not_configured', $exchange->error);
		$this->assertSame(array(), $this->sent);
	}

	/**
	 * Import: the key of iAvance is checked and goes to the place of its type; a different key held is kept; the
	 * sandbox mode that does not match is reported; nothing is removed; the address is copied when the companion has
	 * none.
	 *
	 * @return void
	 */
	public function testTheImportCopiesTheCheckedKeysWithoutReplacingNorRemovingAnything()
	{
		$db = new ImRstTestConstDb();
		$db->constants[2] = array(
			'IM_AVI_API_URL' => 'https://irest.test/',
			'IM_AVI_API_KEY' => 'key-of-urssaf-2',
			'IM_AVI_SANDBOX' => '1',
			'IM_CAT_API_URL' => 'https://irest.test',
			'IM_CAT_API_KEY' => 'key-of-sheets-2',
			'IM_RST_PRODUCT_SHEETS_KEY' => 'another-key',
		);
		$statuses = array(
			'key-of-urssaf-2' => self::answer(200, array('api' => 1, 'connection' => array('type' => 'urssaf'), 'sandbox' => false)),
			'key-of-sheets-2' => self::answer(200, array('api' => 1, 'connection' => array('type' => 'product_sheets'), 'sandbox' => false)),
		);
		$exchange = new ImRstExchange($db, function ($url, $key, $method, $path) use ($statuses) {
			$this->assertSame('GET /api/v1/status', $method.' '.$path);

			return $statuses[$key] ?? self::answer(401, array('error' => 'unauthorized'));
		});

		$result = (new ImRstImport($db, $exchange))->entity(2);

		$this->assertSame(ImRstImport::DONE, $result['state']);
		$this->assertTrue($result['address_copied']);
		$this->assertSame(array('state' => 'copied', 'type' => 'urssaf', 'sandbox' => 'mismatch'), $result['sources']['iavance']);
		$this->assertSame(array('state' => 'conflict', 'type' => 'product_sheets', 'sandbox' => 'ok'), $result['sources']['icatalog']);
		$this->assertSame('https://irest.test', $db->constants[2]['IM_RST_API_URL']);
		$this->assertSame('key-of-urssaf-2', dolDecrypt($db->constants[2]['IM_RST_URSSAF_KEY']));
		$this->assertSame('another-key', $db->constants[2]['IM_RST_PRODUCT_SHEETS_KEY']);
		$this->assertSame('key-of-urssaf-2', $db->constants[2]['IM_AVI_API_KEY'], 'nothing is removed');
		$this->assertStringNotContainsString('key-of', (string) json_encode($result), 'no key in the result');
	}

	/**
	 * Import: two modules whose keys are of the same type: the first is copied, the second reported, never written over.
	 *
	 * @return void
	 */
	public function testTheImportNeverWritesOverAKeyCopiedByTheSameImport()
	{
		$db = new ImRstTestConstDb();
		$db->constants[2] = array('IM_AVI_API_URL' => 'https://irest.test', 'IM_AVI_API_KEY' => 'k-a', 'IM_CAT_API_URL' => 'https://irest.test', 'IM_CAT_API_KEY' => 'k-b');
		$exchange = new ImRstExchange($db, function () {
			return self::answer(200, array('api' => 1, 'connection' => array('type' => 'urssaf'), 'sandbox' => false));
		});

		$result = (new ImRstImport($db, $exchange))->entity(2);

		$this->assertSame('copied', $result['sources']['iavance']['state']);
		$this->assertSame('conflict', $result['sources']['icatalog']['state']);
		$this->assertSame('k-a', dolDecrypt($db->constants[2]['IM_RST_URSSAF_KEY']));
	}

	/**
	 * Import of several entities: the current entity keeps its own keyring in memory.
	 *
	 * @return void
	 */
	public function testAfterTheImportTheCurrentEntityKeepsItsOwnKeyringInMemory()
	{
		global $conf;

		$db = new ImRstTestConstDb();
		$db->constants[1] = array('IM_AVI_API_URL' => 'https://irest.test', 'IM_AVI_API_KEY' => 'k-one');
		$db->constants[2] = array('IM_AVI_API_URL' => 'https://other.test', 'IM_AVI_API_KEY' => 'k-two');
		$exchange = new ImRstExchange($db, function () {
			return self::answer(200, array('api' => 1, 'connection' => array('type' => 'urssaf'), 'sandbox' => false));
		});
		$conf->global->IM_RST_URSSAF_KEY = '';
		$conf->global->IM_RST_API_URL = '';

		(new ImRstImport($db, $exchange))->run(array(1, 2));

		$this->assertSame('k-one', ImRstKeyring::key('urssaf'));
		$this->assertSame('https://irest.test', ImRstKeyring::url());
		$this->assertSame('k-two', dolDecrypt($db->constants[2]['IM_RST_URSSAF_KEY']));
		unset($conf->global->IM_RST_IMPORT_RESULT);
	}

	/**
	 * Import: different addresses stop the import of the entity, which copies nothing.
	 *
	 * @return void
	 */
	public function testTheImportStopsWhenTheAddressesDiffer()
	{
		$db = new ImRstTestConstDb();
		$db->constants[3] = array('IM_AVI_API_URL' => 'https://one.test', 'IM_AVI_API_KEY' => 'k1', 'IM_CAT_API_URL' => 'https://two.test', 'IM_CAT_API_KEY' => 'k2');
		$exchange = new ImRstExchange($db, function () {
			$this->fail('no call when the addresses differ');
		});

		$result = (new ImRstImport($db, $exchange))->entity(3);

		$this->assertSame(ImRstImport::ADDRESS_MISMATCH, $result['state']);
		$this->assertSame(array('iavance', 'icatalog'), $result['addresses']);
		$this->assertArrayNotHasKey('IM_RST_URSSAF_KEY', $db->constants[3]);
	}

	/**
	 * The sending refuses, without any call, an address that getURLContent() refuses: host name of a metadata server,
	 * host all in digits, metadata servers of the clouds (also inside an IPv6), link-local range.
	 *
	 * @return void
	 */
	public function testTheSendingRefusesTheAddressesOfMetadataServers()
	{
		foreach (array('http://metadata.google.internal', 'http://2130706433', 'http://0x7f000001', 'http://100.100.100.200', 'http://[::ffff:100.100.100.200]', 'http://169.254.169.254') as $url) {
			$this->assertNotSame('', ImRstExchange::checkedAddress($url.'/api/v1/status')['refused'], $url);
		}
		// i-REST on the local network (development) or on Internet (hosted) is allowed, and used as checked
		$this->assertSame(array('ip' => '192.168.1.10', 'refused' => ''), ImRstExchange::checkedAddress('https://192.168.1.10:8443/api/v1/status'));
		$this->assertSame(array('ip' => '127.0.0.1', 'refused' => ''), ImRstExchange::checkedAddress('http://localhost/api/v1/status'));
		$this->assertSame(array('ip' => '203.0.113.7', 'refused' => ''), ImRstExchange::checkedAddress('https://203.0.113.7/api/v1/status'));
		// A refused address is not sent
		$this->assertSame(0, (new ImRstExchange(null))->send('http://100.100.100.200', 'key', 'GET', '/api/v1/status', array(), null, array(), 1)['http_code']);
	}
}
