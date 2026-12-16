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
 * \file    dev/phpstan/bootstrap.php
 * \brief   Constants of Dolibarr for the static analysis of the module (irest-dolibarr:REF-0001, J-015, Q10).
 *
 * Dolibarr defines them in master.inc.php, which needs a database: they are given here instead, with the paths of the
 * Dolibarr whose sources phpstan.neon.dist scans (DoliDev, next to this repository). Nothing is loaded or run.
 */

$dolibarrRoot = dirname(__DIR__, 3).'/DoliDev';
define('DOL_DOCUMENT_ROOT', $dolibarrRoot.'/htdocs');
define('DOL_URL_ROOT', '');
define('DOL_MAIN_URL_ROOT', '');
define('DOL_DATA_ROOT', $dolibarrRoot.'/documents');
define('MAIN_DB_PREFIX', 'llx_');
$filefunc = is_readable(DOL_DOCUMENT_ROOT.'/filefunc.inc.php') ? (string) file_get_contents(DOL_DOCUMENT_ROOT.'/filefunc.inc.php') : '';
define('DOL_VERSION', preg_match("/define\\('DOL_VERSION', '([^']+)'\\)/", $filefunc, $match) ? $match[1] : '0.0.0');
