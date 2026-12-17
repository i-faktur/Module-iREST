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
 * \file    dev/tests/unit/ImRstPrerequisitesTest.php
 * \brief   Unit tests of ImRstPrerequisites without database (TODO.md, E3).
 */

use PHPUnit\Framework\TestCase;

/**
 * Prerequisites declared by i-REST: texts in the language of the user, failure of i-REST.
 */
class ImRstPrerequisitesTest extends TestCase
{
	/**
	 * The text is the one of the language of the user, English otherwise, the first one as a last resort.
	 *
	 * @return void
	 */
	public function testTextInTheLanguageOfTheUser()
	{
		$texts = array('fr' => 'Majorations', 'en' => 'Surcharges', 'de' => 'Zuschläge');
		$this->assertSame('Majorations', ImRstPrerequisites::text($texts, new ImRstTestLangs('fr_FR')));
		$this->assertSame('Zuschläge', ImRstPrerequisites::text($texts, new ImRstTestLangs('de_DE')));
		$this->assertSame('Surcharges', ImRstPrerequisites::text($texts, new ImRstTestLangs('es_ES')));
		$this->assertSame('Recargos', ImRstPrerequisites::text(array('es' => 'Recargos'), new ImRstTestLangs('fr_FR')));
		$this->assertSame('Plain', ImRstPrerequisites::text('Plain', new ImRstTestLangs('fr_FR')));
	}

	/**
	 * When i-REST does not answer, nothing is checked nor reported: the page shows the error of the client.
	 *
	 * @return void
	 */
	public function testCheckWithoutIrest()
	{
		$client = new ImRstClient();
		$prerequisites = new ImRstPrerequisites(null, $client);
		$this->assertNull($prerequisites->check(new ImRstTestLangs()));
		$this->assertFalse($prerequisites->reportFailed);
		$this->assertSame('not_configured', $client->error);
	}
}
