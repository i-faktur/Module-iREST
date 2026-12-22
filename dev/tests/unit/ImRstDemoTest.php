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
 * \file    dev/tests/unit/ImRstDemoTest.php
 * \brief   Unit tests of the data set of the companion for iDemo, without network nor database.
 */

require_once __DIR__.'/ImRstExchangeTest.php';
require_once IM_RST_TEST_ROOT.'/class/imrstdemo.class.php';

use PHPUnit\Framework\TestCase;

/**
 * Translations of the tests, with the loading of a file.
 */
class ImRstTestDemoLangs extends ImRstTestLangs
{
	/** @var string Charset of the pages */
	public $charset_output = 'UTF-8';

	/**
	 * @param  string $domain File of translations
	 * @return int
	 */
	public function load($domain)
	{
		return 1;
	}
}

/**
 * Demonstration: the companion drives the sandbox of this Dolibarr and of the services whose module declares the
 * contract 2; a module in contract 1 keeps its own; a session already open is kept.
 */
class ImRstDemoTest extends TestCase
{
	/** @var array<int,string> Calls received, "key METHOD path" */
	private $sent = array();

	/** @var array<int,array<int,string>> Headers of each call received */
	private $headers = array();

	/** @var array<string,array{http_code:int,body:mixed,duration:int}> Answer by "key METHOD path" */
	private $answers = array();

	/** @var mixed Translations in place before the test, put back after it */
	private $previousLangs;

	/**
	 * Entity with the keys of this Dolibarr and of the URSSAF; the offer serves the immediate advance by the URSSAF.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf, $langs;

		$this->previousLangs = $langs ?? null;
		$langs = new ImRstTestDemoLangs();
		$conf->modules = array('irest' => 'irest', 'iavance' => 'iavance');
		$conf->modules_parts = array('irest' => array('iavance' => array('contract' => 2, 'services' => array('immediate_advance' => array('contract' => 1)))));
		$conf->global->IM_RST_API_URL = 'https://irest.test';
		$conf->global->IM_RST_API_KEY = 'k-dolibarr';
		$conf->global->IM_RST_URSSAF_KEY = 'k-urssaf';
		$this->sent = array();
		$this->answers = array(
			'k-dolibarr GET /api/v1/services' => self::answer(200, array('contract' => 2, 'services' => array(
				array('code' => 'immediate_advance', 'module' => 'iavance', 'state' => 'in_service', 'operations' => array(), 'connection' => array('type' => 'urssaf', 'role' => 'attached', 'sandbox' => 'inactive')),
			))),
			'k-dolibarr GET /api/v1/sandbox' => self::answer(200, array('state' => 'inactive', 'available' => false)),
			'k-dolibarr POST /api/v1/sandbox/suspend' => self::answer(200, array('state' => 'suspended')),
			'k-dolibarr POST /api/v1/sandbox/resume' => self::answer(200, array('state' => 'inactive')),
			'k-urssaf GET /api/v1/sandbox' => self::answer(200, array('state' => 'inactive', 'available' => true)),
			'k-urssaf POST /api/v1/sandbox/purge' => self::answer(200, array('purged' => 0)),
			'k-urssaf POST /api/v1/sandbox/activate' => self::answer(200, array('state' => 'active')),
			'k-urssaf POST /api/v1/sandbox/deactivate' => self::answer(200, array('state' => 'inactive')),
		);
	}

	/**
	 * Constants and modules set by the tests are removed.
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf, $langs;

		$langs = $this->previousLangs;
		foreach (array('IM_RST_API_URL', 'IM_RST_API_KEY', 'IM_RST_URSSAF_KEY', ImRstDemo::CONST_OPENED) as $name) {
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
		return array('http_code' => $code, 'body' => $body, 'duration' => 2);
	}

	/**
	 * Data set whose calls go to the fake i-REST.
	 *
	 * @return ImRstDemo
	 */
	private function demo()
	{
		$db = new ImRstTestConstDb();
		$exchange = new ImRstExchange($db, function ($url, $key, $method, $path, $query = array(), $body = null, $headers = array()) {
			$this->sent[] = $key.' '.$method.' '.$path;
			$this->headers[] = $headers;

			return $this->answers[$key.' '.$method.' '.$path] ?? self::answer(404, array('error' => 'not_found'));
		});

		return new ImRstDemo($db, $exchange);
	}

	/**
	 * Start: this Dolibarr, without sandbox, is suspended; the URSSAF, whose module declares the contract 2, goes to
	 * the simulation after a purge. End: both are closed.
	 *
	 * @return void
	 */
	public function testTheDemonstrationSuspendsThisDolibarrAndSimulatesTheRelayedServices()
	{
		$demo = $this->demo();

		$this->assertSame(1, $demo->onDemoStart(array('resume' => 0)));
		$this->assertSame(array('dolibarr' => 'suspension', 'urssaf' => 'simulation'), ImRstDemo::opened());
		$this->assertContains('k-dolibarr POST /api/v1/sandbox/suspend', $this->sent);
		$this->assertContains('k-urssaf POST /api/v1/sandbox/purge', $this->sent);
		$this->assertContains('k-urssaf POST /api/v1/sandbox/activate', $this->sent);

		$this->sent = array();
		$this->assertSame(1, $demo->onDemoEnd(array('keep' => 0)));
		$this->assertSame(array('k-dolibarr POST /api/v1/sandbox/resume', 'k-urssaf POST /api/v1/sandbox/deactivate'), $this->sent);
		$this->assertSame(array(), ImRstDemo::opened());
	}

	/**
	 * A module still in contract 1 drives its own sandbox: the companion leaves its connection alone.
	 *
	 * @return void
	 */
	public function testAServiceOfAModuleInContractOneIsLeftToItsModule()
	{
		global $conf;

		$conf->modules_parts = array('irest' => array('iavance' => array('contract' => 1, 'services' => array('immediate_advance'))));
		$demo = $this->demo();

		$this->assertSame(1, $demo->onDemoStart());
		$this->assertSame(array('dolibarr' => 'suspension'), ImRstDemo::opened());
		$this->assertSame(array(), preg_grep('/^k-urssaf /', $this->sent));
	}

	/**
	 * The connection "product sheets" is left as it is, even when its module declares the contract 2: i-Catalog keeps
	 * finding sheets during a demonstration.
	 *
	 * @return void
	 */
	public function testTheConnectionOfProductSheetsIsLeftAsItIs()
	{
		global $conf;

		$conf->modules['icatalog'] = 'icatalog';
		$conf->modules_parts['irest']['icatalog'] = array('contract' => 2, 'services' => array('product_sheets' => array('contract' => 2)));
		$conf->global->IM_RST_PRODUCT_SHEETS_KEY = 'k-sheets';
		$this->answers['k-dolibarr GET /api/v1/services']['body']['services'][] = array('code' => 'product_sheets', 'module' => 'icatalog', 'state' => 'in_service', 'operations' => array(), 'connection' => array('type' => 'product_sheets', 'role' => 'attached', 'sandbox' => 'inactive'));
		$demo = $this->demo();

		$this->assertNotContains('product_sheets', $demo->relayedTypes());
		$this->assertSame(1, $demo->onDemoStart());
		$this->assertSame(array('dolibarr' => 'suspension', 'urssaf' => 'simulation'), ImRstDemo::opened());
		$this->assertSame(array(), preg_grep('/^k-sheets /', $this->sent));
		unset($conf->global->IM_RST_PRODUCT_SHEETS_KEY);
	}

	/**
	 * A session already open is kept, and is not closed at the end; resumed, the simulated state is not purged.
	 *
	 * @return void
	 */
	public function testASessionAlreadyOpenIsKeptAndAResumeDoesNotPurge()
	{
		$this->answers['k-dolibarr GET /api/v1/sandbox'] = self::answer(200, array('state' => 'suspended', 'available' => false));
		$demo = $this->demo();

		$this->assertSame(1, $demo->onDemoStart(array('resume' => 1)));
		$this->assertSame(array('urssaf' => 'simulation'), ImRstDemo::opened());
		$this->assertCount(1, $demo->report['warnings']);
		$this->assertNotContains('k-urssaf POST /api/v1/sandbox/purge', $this->sent);

		$this->sent = array();
		$this->assertSame(1, $demo->onDemoEnd(array('keep' => 1)));
		$this->assertSame(array('k-urssaf POST /api/v1/sandbox/deactivate'), $this->sent);
	}

	/**
	 * A failure at the end keeps the session recorded, so that the next call closes it.
	 *
	 * @return void
	 */
	public function testASessionThatCannotBeClosedStaysRecorded()
	{
		$demo = $this->demo();
		$this->assertSame(1, $demo->onDemoStart());
		$this->answers['k-urssaf POST /api/v1/sandbox/deactivate'] = self::answer(0, null);

		$this->assertSame(-1, $demo->onDemoEnd());
		$this->assertSame(array('urssaf' => 'simulation'), ImRstDemo::opened());
	}

	/**
	 * Without the offer of i-REST, the entry fails and opens nothing: this Dolibarr is not suspended alone while the
	 * connection to the URSSAF stays real.
	 *
	 * @return void
	 */
	public function testWithoutTheOfferTheEntryFailsAndOpensNothing()
	{
		$this->answers['k-dolibarr GET /api/v1/services'] = self::answer(0, null);
		$demo = $this->demo();

		$this->assertSame(-1, $demo->onDemoStart());
		$this->assertNotSame('', $demo->error);
		$this->assertSame(array(), ImRstDemo::opened());
		$this->assertSame(array(), array_values(array_filter($this->sent, function ($call) {
			return strpos($call, ' POST ') !== false;
		})));
	}

	/**
	 * When one connection fails, the sessions opened by the same entry are closed again: nothing is left half done.
	 *
	 * @return void
	 */
	public function testAnEntryThatFailsHalfWayClosesWhatItOpened()
	{
		$this->answers['k-urssaf POST /api/v1/sandbox/activate'] = self::answer(0, null);
		$demo = $this->demo();

		$this->assertSame(-1, $demo->onDemoStart());
		$this->assertContains('k-dolibarr POST /api/v1/sandbox/suspend', $this->sent);
		$this->assertContains('k-dolibarr POST /api/v1/sandbox/resume', $this->sent);
		$this->assertSame(array(), ImRstDemo::opened());
	}

	/**
	 * A session opened but whose record fails is closed again: none is left open without a record.
	 *
	 * @return void
	 */
	public function testASessionThatCannotBeRecordedIsClosedAgain()
	{
		$db = new ImRstTestConstDb();
		$db->failWrites = true;
		$exchange = new ImRstExchange($db, function ($url, $key, $method, $path) {
			$this->sent[] = $key.' '.$method.' '.$path;

			return $this->answers[$key.' '.$method.' '.$path] ?? self::answer(404, array('error' => 'not_found'));
		});
		$demo = new ImRstDemo($db, $exchange);

		$this->assertSame(-1, $demo->onDemoStart());
		$this->assertContains('k-dolibarr POST /api/v1/sandbox/suspend', $this->sent);
		$this->assertContains('k-dolibarr POST /api/v1/sandbox/resume', $this->sent);
		$this->assertNotContains('k-urssaf POST /api/v1/sandbox/activate', $this->sent);
	}

	/**
	 * The gestures on the sandbox carry the relay, as every call of the companion.
	 *
	 * @return void
	 */
	public function testTheGesturesCarryTheRelay()
	{
		$demo = $this->demo();
		$this->assertSame(1, $demo->onDemoStart());

		foreach ($this->sent as $i => $call) {
			if (strpos($call, '/api/v1/sandbox') !== false) {
				$this->assertContains('X-Irest-Relay: '.ImRstExchange::RELAY_NAME.'/'.ImRstClient::MODULE_VERSION, $this->headers[$i], $call);
			}
		}
	}

	/**
	 * Without the address or the key of this Dolibarr, nothing is called.
	 *
	 * @return void
	 */
	public function testWithoutTheKeyOfThisDolibarrNothingIsCalled()
	{
		global $conf;

		$conf->global->IM_RST_API_KEY = '';
		$demo = $this->demo();

		$this->assertSame(1, $demo->onDemoStart());
		$this->assertSame(array(), $this->sent);
		$this->assertCount(1, $demo->report['warnings']);
	}
}
