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
 * \file    dev/tests/unit/ImRstAffairsTest.php
 * \brief   Unit tests of ImRstAffairs without database (irest-dolibarr:SPEC-0005, mode push).
 */

use PHPUnit\Framework\TestCase;

require_once IM_RST_TEST_ROOT.'/class/imrstaffairs.class.php';

/**
 * Affairs of the quoted services in mode push: finding the affair of a document, merging the decisions, reading what
 * i-REST made of them.
 */
class ImRstAffairsTest extends TestCase
{
	/**
	 * Document of the affairs of a third party, as i-REST writes it: affair 5 open (proposal 12, order 30, invoice
	 * 40), affair 6 billed (proposal 13).
	 *
	 * @param  array<string,mixed>|null $decisions Outcome of the last reading of the decisions
	 * @return array<string,mixed>
	 */
	private static function affairs($decisions = null)
	{
		return array(
			'version' => 1,
			'affairs' => array(
				array('affair' => array('id' => 5, 'invoice' => '40', 'state' => 'invoice_draft', 'documents' => array(array('type' => 'proposal', 'id' => '12'), array('type' => 'order', 'id' => '30'))), 'lines' => array(array('id' => 51), array('id' => 52))),
				array('affair' => array('id' => 6, 'invoice' => '41', 'state' => 'billed', 'documents' => array(array('type' => 'proposal', 'id' => '13'))), 'lines' => array(array('id' => 61))),
			),
			'projects' => array(array('id' => '100', 'name' => 'Project')),
			'decisions' => $decisions,
		);
	}

	/**
	 * The affair is found by its proposal or its order, by its invoice for an invoice, never by another kind.
	 *
	 * @return void
	 */
	public function testFindByDocument()
	{
		$this->assertSame(5, ImRstAffairs::find(self::affairs(), 'proposal', 12)['affair']['id']);
		$this->assertSame(5, ImRstAffairs::find(self::affairs(), 'order', 30)['affair']['id']);
		$this->assertSame(5, ImRstAffairs::find(self::affairs(), 'invoice', 40)['affair']['id']);
		$this->assertSame(6, ImRstAffairs::find(self::affairs(), 'proposal', 13)['affair']['id']);
		$this->assertNull(ImRstAffairs::find(self::affairs(), 'order', 12));
		$this->assertNull(ImRstAffairs::find(self::affairs(), 'invoice', 12));
		$this->assertNull(ImRstAffairs::find(array(), 'proposal', 12));
		$this->assertSame(6, ImRstAffairs::byId(self::affairs(), 6)['affair']['id']);
		$this->assertNull(ImRstAffairs::byId(self::affairs(), 7));
	}

	/**
	 * A line decided takes its new value, the others keep theirs, the user and the date are the last ones, and the
	 * affairs billed or gone are dropped.
	 *
	 * @return void
	 */
	public function testMergeKeepsTheOpenAffairsAndTheOtherLines()
	{
		$previous = array('version' => 1, 'affairs' => array(
			array('affair' => 5, 'lines' => array(array('line' => 51, 'hours' => '1', 'all' => false), array('line' => 52, 'hours' => null, 'all' => true)), 'user' => array('id' => 2, 'login' => 'old'), 'decided_at' => '2026-12-01T10:00:00+00:00'),
			array('affair' => 6, 'lines' => array(array('line' => 61, 'hours' => '2', 'all' => false))),
			array('affair' => 9, 'lines' => array(array('line' => 91, 'hours' => '2', 'all' => false))),
		));
		$merged = ImRstAffairs::merge($previous, self::affairs(), 5, array(array('line' => 51, 'hours' => '1.5', 'all' => false)), 3, 'jdoe', '2026-12-18T10:00:00+00:00');

		$this->assertSame(array('version' => 1, 'affairs' => array(
			array('affair' => 5, 'lines' => array(array('line' => 51, 'hours' => '1.5', 'all' => false), array('line' => 52, 'hours' => null, 'all' => true)), 'user' => array('id' => 3, 'login' => 'jdoe'), 'decided_at' => '2026-12-18T10:00:00+00:00'),
		)), $merged);
		$first = ImRstAffairs::merge(array(), self::affairs(), 5, array(array('line' => 52, 'hours' => null, 'all' => false)), 3, 'jdoe', 'now');
		$this->assertSame(array(5), array_column($first['affairs'], 'affair'));
	}

	/**
	 * Decisions not read by i-REST yet wait, line by line; once read, a refusal of the affair is given, an affair
	 * applied gives nothing.
	 *
	 * @return void
	 */
	public function testOutcome()
	{
		$text = (string) json_encode(array('version' => 1, 'affairs' => array(array('affair' => 5, 'lines' => array(array('line' => 51, 'hours' => '1.5', 'all' => false)), 'user' => array('id' => 3, 'login' => 'jdoe'), 'decided_at' => 'now'))));

		$this->assertSame(array('pending' => null, 'refused' => null), ImRstAffairs::outcome(self::affairs(), null, 5));
		$this->assertSame(array('pending' => array(51 => array('hours' => '1.5', 'all' => false)), 'refused' => null), ImRstAffairs::outcome(self::affairs(), $text, 5));
		$this->assertSame(array('pending' => null, 'refused' => null), ImRstAffairs::outcome(self::affairs(), $text, 6));
		$older = array('hash' => hash('sha256', 'older'), 'error' => null, 'affairs' => array());
		$this->assertNotNull(ImRstAffairs::outcome(self::affairs($older), $text, 5)['pending']);

		$refused = array('hash' => hash('sha256', $text), 'error' => null, 'affairs' => array(array('affair' => 5, 'state' => 'refused', 'error' => 'affair_billed')));
		$this->assertSame(array('pending' => null, 'refused' => 'affair_billed'), ImRstAffairs::outcome(self::affairs($refused), $text, 5));
		$applied = array('hash' => hash('sha256', $text), 'error' => null, 'affairs' => array(array('affair' => 5, 'state' => 'applied', 'error' => null)));
		$this->assertSame(array('pending' => null, 'refused' => null), ImRstAffairs::outcome(self::affairs($applied), $text, 5));
		$unreadable = array('hash' => hash('sha256', $text), 'error' => 'invalid_document', 'affairs' => array());
		$this->assertSame('invalid_document', ImRstAffairs::outcome(self::affairs($unreadable), $text, 5)['refused']);
	}
}
