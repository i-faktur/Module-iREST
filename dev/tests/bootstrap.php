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
 * \file    dev/tests/bootstrap.php
 * \brief   Loads the classes of the module for the tests, without a database (TODO.md, E3 and E8).
 *
 * The functions of Dolibarr come from the sources of DoliDev, next to this repository, as for PHPStan
 * (phpstan.neon.dist): only core/lib/functions.lib.php and the files the classes require are loaded, never
 * master.inc.php, which needs a database. $conf is a plain object whose "global" holds the constants a test sets.
 */

define('IM_RST_TEST_ROOT', dirname(__DIR__, 2));
$dolibarrRoot = getenv('IM_RST_TEST_DOLIBARR') ?: dirname(IM_RST_TEST_ROOT).'/DoliDev';
if (!is_readable($dolibarrRoot.'/htdocs/core/lib/functions.lib.php')) {
	fwrite(STDERR, "Sources of Dolibarr not found in ".$dolibarrRoot." (set IM_RST_TEST_DOLIBARR)\n");
	exit(1);
}
define('DOL_DOCUMENT_ROOT', $dolibarrRoot.'/htdocs');
define('DOL_URL_ROOT', '');
define('DOL_MAIN_URL_ROOT', '');
define('DOL_DATA_ROOT', sys_get_temp_dir());
define('MAIN_DB_PREFIX', 'llx_');
$filefunc = (string) file_get_contents(DOL_DOCUMENT_ROOT.'/filefunc.inc.php');
define('DOL_VERSION', preg_match("/define\\('DOL_VERSION', '([^']+)'\\)/", $filefunc, $match) ? $match[1] : '0.0.0');

// PHPUnit includes this file inside a function: $conf must be made global explicitly
global $conf;
$conf = new stdClass();
$conf->global = new stdClass();
$conf->entity = 1;
$conf->file = new stdClass();
// dol_include_once('/irest/...') of the classes must reach the module under test, not the copy that the custom
// directory of DoliDev may hold: a directory of links named as the module points to this repository
$customRoot = sys_get_temp_dir().'/im-rst-tests-'.md5(IM_RST_TEST_ROOT);
if (!is_link($customRoot.'/irest')) {
	@mkdir($customRoot, 0700, true);
	symlink(IM_RST_TEST_ROOT, $customRoot.'/irest');
}
$conf->file->dol_document_root = array('main' => DOL_DOCUMENT_ROOT, 'alt0' => $customRoot);
$conf->file->instance_unique_id = 'irest-dolibarr-tests';
$conf->syslog = new stdClass();

require_once DOL_DOCUMENT_ROOT.'/core/lib/functions.lib.php';
require_once IM_RST_TEST_ROOT.'/class/imrstdocument.class.php';
require_once IM_RST_TEST_ROOT.'/class/imrstclient.class.php';
require_once IM_RST_TEST_ROOT.'/class/imrstservices.class.php';
require_once IM_RST_TEST_ROOT.'/class/imrstprerequisites.class.php';
require_once IM_RST_TEST_ROOT.'/class/imrstinstaller.class.php';

/**
 * Translations of the tests: a key is translated into itself, so that a test reads which key a screen uses.
 */
class ImRstTestLangs
{
	/**
	 * @var string Language of the user, as Translate::$defaultlang
	 */
	public $defaultlang;

	/**
	 * @param string $defaultlang Language of the user
	 */
	public function __construct($defaultlang = 'en_US')
	{
		$this->defaultlang = $defaultlang;
	}

	/**
	 * @param  string $key Key of translation
	 * @return string      The key itself
	 */
	public function trans($key)
	{
		return $key;
	}

	/**
	 * @param  string $key Key of translation
	 * @return string      The key itself
	 */
	public function transnoentitiesnoconv($key)
	{
		return $key;
	}
}

/**
 * Keys of a language file of the module.
 *
 * @param  string $language Directory of the language, such as en_US
 * @return array<int,string>
 */
function im_rst_test_lang_keys($language)
{
	$keys = array();
	foreach ((array) file(IM_RST_TEST_ROOT.'/langs/'.$language.'/irest.lang', FILE_IGNORE_NEW_LINES) as $line) {
		if (preg_match('/^([A-Za-z0-9_]+)=/', (string) $line, $match)) {
			$keys[] = $match[1];
		}
	}

	return $keys;
}

/**
 * Source of a file of the module.
 *
 * @param  string $path Path from the root of the module
 * @return string
 */
function im_rst_test_source($path)
{
	return (string) file_get_contents(IM_RST_TEST_ROOT.'/'.$path);
}
