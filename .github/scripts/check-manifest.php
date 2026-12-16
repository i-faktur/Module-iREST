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
 * \file    .github/scripts/check-manifest.php
 * \brief   Checks the form of install/manifest.json before a release (irest-dolibarr:REF-0001, J-015, Q5).
 *
 * The manifest is exported by i-REST from its catalog of prerequisites and copied here; ImRstInstaller ignores a
 * manifest of another form, and the installation then does nothing. This check refuses such a manifest at the
 * release. Whether it is up to date with i-REST is still checked by hand.
 *
 * Usage: php check-manifest.php [path]   (install/manifest.json by default). Exit code 0 if valid, 1 otherwise.
 */

$path = $argv[1] ?? 'install/manifest.json';
$content = is_readable($path) ? file_get_contents($path) : false;
$manifest = $content !== false ? json_decode($content, true) : null;
$errors = array();

if (!is_array($manifest)) {
	$errors[] = 'not a JSON object ('.($content === false ? 'unreadable' : json_last_error_msg()).')';
} else {
	// Same expectations as ImRstInstaller::manifest() and ImRstInstaller::install()
	if (($manifest['schema'] ?? null) !== 1) {
		$errors[] = 'schema is not 1';
	}
	if (($manifest['application'] ?? null) !== 'dolibarr') {
		$errors[] = 'application is not "dolibarr"';
	}
	foreach (array('group', 'user') as $name) {
		if (!is_string($manifest['names'][$name] ?? null) || trim($manifest['names'][$name]) === '') {
			$errors[] = 'names.'.$name.' is missing or empty';
		}
	}
	$rights = $manifest['rights'] ?? null;
	if (!is_array($rights) || $rights === array() || array_keys($rights) !== range(0, count($rights) - 1)) {
		$errors[] = 'rights is not a non-empty list';
	} else {
		$seen = array();
		foreach ($rights as $index => $right) {
			$key = is_array($right) ? ($right['key'] ?? null) : null;
			// Module, permission and optional sub-permission, as ImRstInstaller::rightId() splits them
			if (!is_string($key) || !preg_match('/^[a-z0-9_]+\.[a-z0-9_]+(\.[a-z0-9_]+)?$/', $key)) {
				$errors[] = 'rights['.$index.'].key is not "module.permission[.sub]"';
				continue;
			}
			if (isset($seen[$key])) {
				$errors[] = 'rights['.$index.'].key '.$key.' is given twice';
			}
			$seen[$key] = true;
			if (!is_int($right['bits'] ?? null)) {
				$errors[] = 'rights['.$index.'].bits ('.$key.') is not an integer';
			}
			if (!is_bool($right['write'] ?? null)) {
				$errors[] = 'rights['.$index.'].write ('.$key.') is not a boolean';
			}
		}
	}
}

if ($errors !== array()) {
	fwrite(STDERR, $path.': '.implode('; ', $errors)."\n");
	exit(1);
}
echo $path.': valid, '.count($manifest['rights'])." rights\n";
exit(0);
