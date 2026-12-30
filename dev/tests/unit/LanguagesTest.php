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
 * \file    dev/tests/unit/LanguagesTest.php
 * \brief   The three languages of the module have the same keys (TODO.md, E3).
 */

use PHPUnit\Framework\TestCase;

/**
 * Translations of the module: English, French and German.
 */
class LanguagesTest extends TestCase
{
	/**
	 * French and German have every English key, and no other.
	 *
	 * @return void
	 */
	public function testSameKeysInEveryLanguage()
	{
		$english = im_rst_test_lang_keys('en_US');
		$this->assertNotEmpty($english);
		$this->assertSame(count($english), count(array_unique($english)), 'a key is declared twice in en_US');
		foreach (array('fr_FR', 'de_DE') as $language) {
			$keys = im_rst_test_lang_keys($language);
			$this->assertSame(array(), array_values(array_diff($english, $keys)), 'missing in '.$language);
			$this->assertSame(array(), array_values(array_diff($keys, $english)), 'unknown in en_US, found in '.$language);
		}
	}

	/**
	 * Every key IM_RST_... used in the code has a translation.
	 *
	 * @return void
	 */
	public function testEveryKeyUsedIsTranslated()
	{
		$english = im_rst_test_lang_keys('en_US');
		$used = array();
		$files = array_merge(glob(IM_RST_TEST_ROOT.'/*.php'), glob(IM_RST_TEST_ROOT.'/{admin,class,core/modules,lib,scripts}/*.php', GLOB_BRACE));
		foreach ($files as $file) {
			preg_match_all("/'(IM_RST_[A-Za-z0-9_]+)'/", (string) file_get_contents($file), $matches);
			$used = array_merge($used, $matches[1]);
		}
		$constants = array('IM_RST_API_URL', 'IM_RST_API_KEY', 'IM_RST_MODE', 'IM_RST_TIMEOUT', 'IM_RST_URSSAF_KEY', 'IM_RST_PRODUCT_SHEETS_KEY', 'IM_RST_SMS_KEY', 'IM_RST_ASSIGNMENTS', 'IM_RST_REGISTER_POSTAL_CODES', 'IM_RST_IMPORT_RESULT', 'IM_RST_DEMO_OPENED');
		$missing = array_values(array_diff(array_unique($used), $english, $constants));
		$this->assertSame(array(), array_values(array_filter($missing, function ($key) {
			// Constants of the installer, and prefixes completed in the code (such as IM_RST_Element_ followed by a kind)
			return strpos($key, 'IM_RST_INSTALL_') !== 0 && substr($key, -1) !== '_';
		})));
	}
}
