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
 * \file    dev/tests/unit/ImRstDocumentTest.php
 * \brief   Unit tests of ImRstDocument without database (TODO.md, E3).
 */

use PHPUnit\Framework\TestCase;

/**
 * Documents of the mode push: keys accepted from the API.
 */
class ImRstDocumentTest extends TestCase
{
	/**
	 * Keys written by i-REST are lowercase letters, digits and dashes, 64 characters at most.
	 *
	 * @return void
	 */
	public function testValidKeys()
	{
		$this->assertTrue(ImRstDocument::isValidKey('status'));
		$this->assertTrue(ImRstDocument::isValidKey(ImRstDocument::PREREQUISITES_REPORT));
		$this->assertTrue(ImRstDocument::isValidKey(str_repeat('a', 64)));
	}

	/**
	 * Anything else is refused, so that nothing unexpected reaches the database.
	 *
	 * @return void
	 */
	public function testInvalidKeys()
	{
		foreach (array('', 'Status', 'a_b', 'a/b', "a'b", str_repeat('a', 65)) as $key) {
			$this->assertFalse(ImRstDocument::isValidKey($key), $key);
		}
		$this->assertFalse(ImRstDocument::isValidKey(12));
		$this->assertFalse(ImRstDocument::isValidKey(null));
	}

	/**
	 * A document that is not JSON is refused before the database is used.
	 *
	 * @return void
	 */
	public function testSaveRefusesWhatIsNotJson()
	{
		$this->assertSame(-2, ImRstDocument::save(null, 'status', 'not json'));
		$this->assertSame(-2, ImRstDocument::save(null, 'status', array('a' => 1)));
		$this->assertSame(-2, ImRstDocument::save(null, 'Bad key', '{}'));
	}
}
