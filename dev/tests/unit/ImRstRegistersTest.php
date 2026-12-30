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
 * \file    dev/tests/unit/ImRstRegistersTest.php
 * \brief   Unit tests of the public registers (irest:ADR-0015, point 11) without network nor database.
 */

require_once IM_RST_TEST_ROOT.'/class/imrstregisters.class.php';

use PHPUnit\Framework\TestCase;

/**
 * Point of exchange that gives prepared answers.
 */
class ImRstTestRegisterExchange extends ImRstExchange
{
	/** @var array<string,array<string,mixed>> Answer by operation */
	public $answers = array();

	/** @var array<int,string> Operations called */
	public $called = array();

	/**
	 * @param  string              $module    Module
	 * @param  string              $service   Service
	 * @param  string              $operation Operation
	 * @param  mixed               $body      Body
	 * @param  array<string,mixed> $options   Options
	 * @return array{http_code:int,body:mixed,content:string,duration:int,sandbox:bool,error:string,message:string}|null
	 */
	public function call($module, $service, $operation, $body = null, $options = array())
	{
		$this->called[] = $module.' '.$service.' '.$operation;

		return array('http_code' => 200, 'body' => $this->answers[$operation] ?? null, 'content' => '', 'duration' => 1, 'sandbox' => false, 'error' => '', 'message' => '');
	}
}

/**
 * Tables of Dolibarr in memory, with the methods of DoliDB the class uses.
 */
class ImRstTestRegisterDb
{
	/** @var PDO Database */
	public $pdo;

	/** @var string Text of a query that fails, '' for none */
	public $failing = '';

	/**
	 * Creates the tables and what the dictionary refers to.
	 */
	public function __construct()
	{
		$this->pdo = new PDO('sqlite::memory:', null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT));
		foreach (array(
			'CREATE TABLE llx_c_country (rowid integer PRIMARY KEY, code text)',
			"INSERT INTO llx_c_country VALUES (1, 'FR'), (27, 'MC'), (2, 'BE')",
			'CREATE TABLE llx_c_regions (code_region integer, fk_pays integer)',
			'INSERT INTO llx_c_regions VALUES (84, 1), (201, 2)',
			'CREATE TABLE llx_c_departements (rowid integer PRIMARY KEY, code_departement text, fk_region integer)',
			"INSERT INTO llx_c_departements VALUES (3, '01', 84), (99, '01', 201)",
			'CREATE TABLE llx_c_ziptown (rowid integer PRIMARY KEY, code text, fk_county integer, fk_pays integer, zip text, town text, town_up text, active integer DEFAULT 1, UNIQUE (zip, town, fk_pays))',
			'CREATE TABLE llx_irest_register_line (rowid integer PRIMARY KEY, register text, line_key text, zip text, town text, fk_county integer, fk_pays integer, active integer, UNIQUE (register, line_key))',
			"INSERT INTO llx_c_ziptown (zip, town, fk_pays) VALUES ('01100', 'OYONNAX', 1)",
		) as $sql) {
			$this->pdo->exec($sql);
		}
	}

	/**
	 * @param  string $sql Query
	 * @return PDOStatement|false
	 */
	public function query($sql)
	{
		return $this->failing !== '' && strpos($sql, $this->failing) !== false ? false : $this->pdo->query($sql);
	}

	/**
	 * @param  PDOStatement $result Result
	 * @return object|false
	 */
	public function fetch_object($result)
	{
		return $result->fetch(PDO::FETCH_OBJ);
	}

	/**
	 * @param  PDOStatement $result Result
	 * @return void
	 */
	public function free($result)
	{
	}

	/**
	 * @param  string $text Text
	 * @return string
	 */
	public function escape($text)
	{
		return str_replace("'", "''", (string) $text);
	}

	/**
	 * @return string
	 */
	public function lasterror()
	{
		return '';
	}

	/**
	 * @return bool
	 */
	public function begin()
	{
		return $this->pdo->beginTransaction();
	}

	/**
	 * @return bool
	 */
	public function commit()
	{
		return $this->pdo->commit();
	}

	/**
	 * @return bool
	 */
	public function rollback()
	{
		return $this->pdo->rollBack();
	}
}

/**
 * What is written in the dictionary, and what is left alone.
 */
class ImRstRegistersTest extends TestCase
{
	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		unset($conf->global->IM_RST_REGISTER_POSTAL_CODES);
	}

	/**
	 * @return void
	 */
	public function testMissingLinesAreAddedAndThoseOfTheUserLeftAlone()
	{
		$existing = self::dictionary(array(array(1, '01000', 'BOURG-EN-BRESSE', 0, 1)));
		$plan = ImRstRegisters::plan(array(self::line('01000', 'Bourg-en-Bresse', '01053', 1), self::line('69001', 'Lyon', '69381', 69), self::line('69001', 'Lyon', '69381', 69)), array(), $existing);

		$this->assertSame(array('69001|69381|1'), array_keys($plan['insert']));
		$this->assertSame(array(array(), array()), array($plan['update'], $plan['end']));
		$this->assertSame(ImRstRegisters::placeKey('51480', 'OEUILLY', 1), ImRstRegisters::placeKey('51480', 'Œuilly', 1), 'Equal for the index of MariaDB');
	}

	/**
	 * @return void
	 */
	public function testOwnLineFollowsTheRegister()
	{
		$own = array('01000|01053|1' => self::written('01000', 'Bourg', 1), '02000|02408|1' => self::written('02000', 'Laon', 2));
		$existing = self::dictionary(array(array(7, '01000', 'Bourg', 1, 1), array(8, '02000', 'Laon', 2, 1)));
		$plan = ImRstRegisters::plan(array(self::line('01000', 'Bourg-en-Bresse', '01053', 1)), $own, $existing);

		$this->assertSame(array(array(), 7, 'Bourg-en-Bresse'), array($plan['insert'], $plan['update']['01000|01053|1']['rowid'], $plan['update']['01000|01053|1']['town']));
		$this->assertSame(array('02000|02408|1' => 8), $plan['end'], 'A line that left the register is made inactive');
	}

	/**
	 * @return void
	 */
	public function testLineChangedOrRemovedByTheUserIsNeitherCorrectedNorPutBack()
	{
		$own = array('01000|01053|1' => self::written('01000', 'Bourg', 1), '02000|02408|1' => self::written('02000', 'Laon', 2), '03000|03190|1' => self::written('03000', 'Moulins', 3));
		// County changed by hand; removed; made inactive by hand
		$existing = self::dictionary(array(array(7, '01000', 'Bourg', 99, 1), array(9, '03000', 'Moulins', 3, 0)));
		$lines = array(self::line('01000', 'Bourg-en-Bresse', '01053', 1), self::line('02000', 'Laon', '02408', 2));

		$this->assertSame(array('insert' => array(), 'update' => array(), 'end' => array()), ImRstRegisters::plan($lines, $own, $existing));
	}

	/**
	 * @return void
	 */
	public function testEndedLineComesBackWithTheRegister()
	{
		$own = array('02000|02408|1' => self::written('02000', 'Laon', 2, 0));
		$existing = self::dictionary(array(array(8, '02000', 'Laon', 2, 0)));

		$this->assertSame(array(), ImRstRegisters::plan(array(), $own, $existing)['end'], 'Already ended');
		$this->assertSame(array('02000|02408|1'), array_keys(ImRstRegisters::plan(array(self::line('02000', 'Laon', '02408', 2)), $own, $existing)['update']));
	}

	/**
	 * @return void
	 */
	public function testCorrectedNameNeverTakesThePlaceOfALineOfTheUser()
	{
		$own = array('01000|01053|1' => self::written('01000', 'Bourg', 1));
		$existing = self::dictionary(array(array(7, '01000', 'Bourg', 1, 1), array(3, '01000', 'bourg-en-bresse', 0, 1)));

		$this->assertSame(array(), ImRstRegisters::plan(array(self::line('01000', 'Bourg-en-Bresse', '01053', 1)), $own, $existing)['update']);
	}

	/**
	 * @return void
	 */
	public function testMalformedLinesAreRefusedAsAWhole()
	{
		$good = array('01000', "L'Haÿ-les-Roses (nord)", '01053', '01', 'FR');
		$this->assertSame("L'Haÿ-les-Roses (nord)", ImRstRegisters::readLines(array($good))[0]['town'] ?? null);
		foreach (array(null, array(), array(array('01000')), array($good, array('01000', '<b>x</b>', '', '', 'FR')), array(array('01000', 'x', '', '', 'France')), array(array('01000', array('x'), '', '', 'FR'))) as $lines) {
			$this->assertNull(ImRstRegisters::readLines($lines));
		}
	}

	/**
	 * @return void
	 */
	public function testCorrespondenceThatNamesAnotherTableIsRefused()
	{
		$exchange = new ImRstTestRegisterExchange(null);
		$registers = new ImRstRegisters(null, $exchange);
		$exchange->answers['list'] = array('registers' => array(array('dictionary' => 'user') + self::register()));
		$this->assertNull($registers->fill());
		$this->assertSame('dictionary_refused', $registers->error);
		$exchange->answers['list'] = array('registers' => array());
		$this->assertNull($registers->fill());
		$this->assertSame('register_not_served', $registers->error);
	}

	/**
	 * @return void
	 */
	public function testSameVersionReadsNothingAndAnotherEntityWritesNothing()
	{
		global $conf;

		$exchange = new ImRstTestRegisterExchange(null);
		$exchange->answers['list'] = array('registers' => array(self::register()));
		$registers = new ImRstRegisters(null, $exchange);
		$conf->global->IM_RST_REGISTER_POSTAL_CODES = json_encode(array('entity' => 1, 'version' => str_repeat('a', 64)));
		$this->assertTrue($registers->fill()['unchanged'] ?? null);
		$this->assertSame(array('irest public_registers list'), $exchange->called);

		$conf->global->IM_RST_REGISTER_POSTAL_CODES = json_encode(array('entity' => 2, 'version' => str_repeat('a', 64)));
		$this->assertNull($registers->fill());
		$this->assertSame('other_entity', $registers->error);
		$this->assertFalse($registers->release());
		$this->assertCount(1, $exchange->called);
	}

	/**
	 * @return void
	 */
	public function testDictionaryIsFilledCorrectedAndNeverHalfWritten()
	{
		$db = new ImRstTestRegisterDb();
		$registers = new ImRstRegisters($db, new ImRstTestRegisterExchange(null));
		$lines = array(array('01000', "L'Abergement", '01053', '01', 'FR'), array('01100', 'Oyonnax', '01283', '01', 'FR'), array('98000', 'Monaco', '99138', '', 'MC'), array('99999', 'Elsewhere', '', '', 'ZZ'));
		$plan = $registers->apply((array) ImRstRegisters::readLines($lines));
		$this->assertCount(2, $plan['insert'] ?? array());
		$read = function () use ($db) {
			return $db->pdo->query('SELECT zip, town, town_up, fk_county, fk_pays, active FROM llx_c_ziptown ORDER BY zip')->fetchAll(PDO::FETCH_NUM);
		};
		$first = array(array('01000', "L'Abergement", "L'ABERGEMENT", 3, 1, 1), array('01100', 'OYONNAX', null, null, 1, 1), array('98000', 'Monaco', 'MONACO', null, 27, 1));
		$this->assertSame($first, $read());
		$this->assertSame(array('insert' => array(), 'update' => array(), 'end' => array()), $registers->apply((array) ImRstRegisters::readLines($lines)), 'Nothing the second time');

		$lines = array(array('01000', 'Bourg', '01053', '01', 'FR'));
		$db->failing = 'SET active = 0';
		$this->assertNull($registers->apply((array) ImRstRegisters::readLines($lines)));
		$this->assertSame('database', $registers->error);
		$this->assertSame($first, $read(), 'All or nothing');
		$db->failing = '';
		$registers->apply((array) ImRstRegisters::readLines($lines));
		$this->assertSame(array(array('01000', 'Bourg', 'BOURG', 3, 1, 1), $first[1], array('98000', 'Monaco', 'MONACO', null, 27, 0)), $read());
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function register()
	{
		return array('code' => 'postal_codes', 'version' => str_repeat('a', 64), 'date' => '2026-12-30', 'lines' => 1, 'source' => 'La Poste', 'countries' => array('FR'), 'dictionary' => 'c_ziptown', 'columns' => ImRstRegisters::COLUMNS);
	}

	/**
	 * @param  string $zip    Postal code
	 * @param  string $town   Town
	 * @param  string $code   INSEE code
	 * @param  int    $county County
	 * @return array{zip:string,town:string,code:string,fk_county:int,fk_pays:int}
	 */
	private static function line($zip, $town, $code, $county)
	{
		return array('zip' => $zip, 'town' => $town, 'code' => $code, 'fk_county' => $county, 'fk_pays' => 1);
	}

	/**
	 * @param  string $zip    Postal code
	 * @param  string $town   Town
	 * @param  int    $county County
	 * @param  int    $active 1 or 0
	 * @return array{zip:string,town:string,fk_county:int,fk_pays:int,active:int}
	 */
	private static function written($zip, $town, $county, $active = 1)
	{
		return array('zip' => $zip, 'town' => $town, 'fk_county' => $county, 'fk_pays' => 1, 'active' => $active);
	}

	/**
	 * @param  array<int,array{int,string,string,int,int}> $rows Rows: id, postal code, town, county, active
	 * @return array<string,array{rowid:int,zip:string,town:string,fk_county:int,fk_pays:int,active:int}>
	 */
	private static function dictionary($rows)
	{
		$existing = array();
		foreach ($rows as $row) {
			$existing[ImRstRegisters::placeKey($row[1], $row[2], 1)] = array('rowid' => $row[0], 'zip' => $row[1], 'town' => $row[2], 'fk_county' => $row[3], 'fk_pays' => 1, 'active' => $row[4]);
		}

		return $existing;
	}
}
