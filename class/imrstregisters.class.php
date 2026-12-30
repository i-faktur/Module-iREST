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
 * \file    irest/class/imrstregisters.class.php
 * \ingroup irest
 * \brief   Public registers of i-REST that fill the dictionaries of Dolibarr (irest:ADR-0015, point 11).
 */

dol_include_once('/irest/class/imrstexchange.class.php');

/**
 * Fills a dictionary of Dolibarr from a public register of i-REST (irest-dolibarr:SPEC-0002, "Registres publics"), when
 * the administrator asks for it, then again by a scheduled job when the version of the register has changed.
 *
 * Nothing that comes from elsewhere is touched. What this module added is kept apart in llx_irest_register_line, as it
 * wrote it: a line the user changed or removed since is no longer its own, and is neither corrected nor put back. A line
 * that leaves the register is made inactive, never deleted.
 *
 * The dictionary has no entity: one entity only fills it, for all of them. Each entity then chooses whether its forms
 * read it (MAIN_USE_ZIPTOWN_DICTIONNARY).
 */
class ImRstRegisters
{
	/** Code of the service in i-REST. */
	const SERVICE = 'public_registers';

	/** The only register read, and the only table it may fill: a correspondence that names another one is refused. */
	const REGISTER = 'postal_codes';
	const DICTIONARY = 'c_ziptown';

	/** Values of a line, in the order this version reads. */
	const COLUMNS = array('zip', 'town', 'code', 'county', 'country');

	/** State of the filling, shared by the entities (entity 0): JSON {entity, version, date, filled_at, source, countries, lines}. */
	const STATE = 'IM_RST_REGISTER_POSTAL_CODES';

	/** Setting of Dolibarr that has the forms read the dictionary. */
	const USE_DICTIONARY = 'MAIN_USE_ZIPTOWN_DICTIONNARY';

	/** Most lines read. */
	const MAX_LINES = 200000;

	/** Lines written by one query. */
	const BATCH = 500;

	/**
	 * @var string Short code of the last failure, '' when none: a refusal of ImRstExchange, "unavailable",
	 *             "register_not_served", "dictionary_refused", "invalid_response", "other_entity", "not_filled", "database"
	 */
	public $error = '';

	/**
	 * @var array<int,string> Failures, read by the scheduled job
	 */
	public $errors = array();

	/**
	 * @var int Entity, written by the scheduled job
	 */
	public $entity;

	/**
	 * @var string Text shown by the scheduled job
	 */
	public $output = '';

	/**
	 * @var DoliDB Database handler
	 */
	private $db;

	/**
	 * @var ImRstExchange Point of exchange
	 */
	private $exchange;

	/**
	 * @param DoliDB             $db       Database handler
	 * @param ImRstExchange|null $exchange Point of exchange, for the tests only
	 */
	public function __construct($db, $exchange = null)
	{
		$this->db = $db;
		$this->exchange = $exchange ?? new ImRstExchange($db);
	}

	/**
	 * State of the filling.
	 *
	 * @return array{entity:int,version:string,date:string,filled_at:int,source:string,countries:array<int,string>,lines:int}|null
	 *         Null when the dictionary was never filled; entity 0 when no entity keeps it up to date any more
	 */
	public static function state()
	{
		$state = json_decode(getDolGlobalString(self::STATE), true);
		if (!is_array($state) || !is_string($state['version'] ?? null)) {
			return null;
		}

		return array(
			'entity' => (int) ($state['entity'] ?? 0),
			'version' => $state['version'],
			'date' => (string) ($state['date'] ?? ''),
			'filled_at' => (int) ($state['filled_at'] ?? 0),
			'source' => (string) ($state['source'] ?? ''),
			'countries' => array_values(array_filter((array) ($state['countries'] ?? array()), 'is_string')),
			'lines' => (int) ($state['lines'] ?? 0),
		);
	}

	/**
	 * Register served by i-REST for the dictionary.
	 *
	 * @return array{code:string,version:string,date:string,lines:int,source:string,countries:array<int,string>}|null Null on failure (see $error)
	 */
	public function served()
	{
		$this->error = '';
		$answer = $this->exchange->call('irest', self::SERVICE, 'list');
		if ($answer === null) {
			$this->error = $this->exchange->error;

			return null;
		}
		if ($answer['http_code'] !== 200 || !is_array($answer['body']['registers'] ?? null)) {
			$this->error = 'unavailable';

			return null;
		}
		foreach ($answer['body']['registers'] as $register) {
			if (is_array($register) && ($register['code'] ?? null) === self::REGISTER) {
				return $this->checked($register);
			}
		}
		$this->error = 'register_not_served';

		return null;
	}

	/**
	 * Fills the dictionary, or brings it up to date.
	 *
	 * @param  bool $force True to compare the lines even when the version has not changed
	 * @return array{added:int,corrected:int,ended:int,unchanged:bool}|null Null on failure (see $error): nothing was written
	 */
	public function fill($force = false)
	{
		global $conf;

		$this->error = '';
		$state = self::state();
		if ($state !== null && $state['entity'] > 0 && $state['entity'] !== (int) $conf->entity) {
			$this->error = 'other_entity';

			return null;
		}
		$served = $this->served();
		if ($served === null) {
			return null;
		}
		if (!$force && $state !== null && $state['entity'] > 0 && $state['version'] === $served['version']) {
			return array('added' => 0, 'corrected' => 0, 'ended' => 0, 'unchanged' => true);
		}
		$answer = $this->exchange->call('irest', self::SERVICE, 'content', null, array('params' => array('code' => self::REGISTER), 'timeout' => ImRstExchange::MAX_TIMEOUT));
		if ($answer === null) {
			$this->error = $this->exchange->error;

			return null;
		}
		if ($answer['http_code'] !== 200 || !is_array($answer['body']['register'] ?? null)) {
			$this->error = 'unavailable';

			return null;
		}
		$register = $this->checked($answer['body']['register']);
		if ($register === null) {
			return null;
		}
		$lines = self::readLines($answer['body']['lines'] ?? null);
		if ($lines === null) {
			$this->error = 'invalid_response';

			return null;
		}
		$plan = $this->apply($lines);
		if ($plan === null) {
			return null;
		}
		$saved = $this->save(array('entity' => (int) $conf->entity, 'version' => $register['version'], 'date' => $register['date'], 'filled_at' => dol_now(), 'source' => $register['source'], 'countries' => $register['countries'], 'lines' => $register['lines']));

		return $saved ? array('added' => count($plan['insert']), 'corrected' => count($plan['update']), 'ended' => count($plan['end']), 'unchanged' => false) : null;
	}

	/**
	 * Stops keeping the dictionary up to date: its lines stay, and another entity may take it over.
	 *
	 * @return bool
	 */
	public function release()
	{
		global $conf;

		$this->error = '';
		$state = self::state();
		if ($state === null || $state['entity'] !== (int) $conf->entity) {
			$this->error = $state === null ? 'not_filled' : 'other_entity';

			return false;
		}
		$state['entity'] = 0;

		return $this->save($state);
	}

	/**
	 * Has the forms of the current entity read the dictionary, or no longer: only once it is filled.
	 *
	 * @param  bool $use Whether to read it
	 * @return bool
	 */
	public function useDictionary($use)
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		$this->error = '';
		if ($use && self::state() === null) {
			$this->error = 'not_filled';

			return false;
		}
		if (dolibarr_set_const($this->db, self::USE_DICTIONARY, $use ? '1' : '0', 'chaine', 0, '', $conf->entity) < 0) {
			$this->error = 'database';

			return false;
		}

		return true;
	}

	/**
	 * Scheduled job: brings the dictionary up to date in the entity that fills it, and does nothing in the others.
	 *
	 * @return int 0 if OK, 1 on failure
	 */
	public function refresh()
	{
		global $conf, $langs;

		$langs->load('irest@irest');
		$state = self::state();
		if ($state === null || $state['entity'] !== (int) $conf->entity) {
			$this->output = $langs->trans('IM_RST_RegisterNothingToDo');

			return 0;
		}
		$done = $this->fill();
		if ($done === null) {
			$this->output = $langs->trans('IM_RST_RegisterFailed', $this->error);

			return 1;
		}
		$this->output = $done['unchanged'] ? $langs->trans('IM_RST_RegisterUpToDate') : $langs->trans('IM_RST_RegisterFilled', (string) $done['added'], (string) $done['corrected'], (string) $done['ended']);

		return 0;
	}

	/**
	 * What to write so that the dictionary follows the register, without touching what this module did not add.
	 *
	 * @param  array<int,array{zip:string,town:string,code:string,fk_county:int,fk_pays:int}>                                    $lines    Lines of the register
	 * @param  array<string,array{zip:string,town:string,fk_county:int,fk_pays:int,active:int}>                                  $own      Lines added by this module, as it wrote them, by lineKey()
	 * @param  array<string,array{rowid:int,zip:string,town:string,fk_county:int,fk_pays:int,active:int}>                        $existing Lines of the dictionary, by placeKey()
	 * @return array{insert:array<string,array{zip:string,town:string,code:string,fk_county:int,fk_pays:int}>,update:array<string,array{rowid:int,zip:string,town:string,code:string,fk_county:int,fk_pays:int}>,end:array<string,int>}
	 *         By lineKey(): lines to add, lines to correct and rows to make inactive
	 */
	public static function plan($lines, $own, $existing)
	{
		$plan = array('insert' => array(), 'update' => array(), 'end' => array());
		$taken = array();
		foreach ($existing as $place => $row) {
			$taken[$place] = true;
		}
		$seen = array();
		foreach ($lines as $line) {
			$key = self::lineKey($line);
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			$place = self::placeKey($line['zip'], $line['town'], $line['fk_pays']);
			$written = $own[$key] ?? null;
			if ($written === null) {
				// Already there, whoever put it: left as it is
				if (!isset($taken[$place])) {
					$taken[$place] = true;
					$plan['insert'][$key] = $line;
				}
				continue;
			}
			$row = self::untouched($written, $existing);
			if ($row === null) {
				continue;
			}
			$same = $written['town'] === $line['town'] && $written['fk_county'] === $line['fk_county'] && $written['active'] === 1;
			$before = self::placeKey($written['zip'], $written['town'], $written['fk_pays']);
			if (!$same && ($place === $before || !isset($taken[$place]))) {
				$taken[$place] = true;
				$plan['update'][$key] = array('rowid' => $row['rowid']) + $line;
			}
		}
		foreach ($own as $key => $written) {
			$row = isset($seen[$key]) || $written['active'] === 0 ? null : self::untouched($written, $existing);
			if ($row !== null) {
				$plan['end'][$key] = $row['rowid'];
			}
		}

		return $plan;
	}

	/**
	 * Row of the dictionary that is still as this module wrote it, null when the user changed or removed it.
	 *
	 * @param  array{zip:string,town:string,fk_county:int,fk_pays:int,active:int}                          $written  Line as written
	 * @param  array<string,array{rowid:int,zip:string,town:string,fk_county:int,fk_pays:int,active:int}> $existing Lines of the dictionary
	 * @return array{rowid:int,zip:string,town:string,fk_county:int,fk_pays:int,active:int}|null
	 */
	private static function untouched($written, $existing)
	{
		$row = $existing[self::placeKey($written['zip'], $written['town'], $written['fk_pays'])] ?? null;

		return $row !== null && $row['town'] === $written['town'] && $row['fk_county'] === $written['fk_county'] && $row['active'] === $written['active'] ? $row : null;
	}

	/**
	 * What makes a line of the register the same from one version to the next: its name may be corrected.
	 *
	 * @param  array{zip:string,code:string,fk_pays:int} $line Line of the register
	 * @return string
	 */
	public static function lineKey($line)
	{
		return $line['zip'].'|'.$line['code'].'|'.$line['fk_pays'];
	}

	/**
	 * What the dictionary holds once only: postal code, town (without case nor accents) and country.
	 *
	 * @param  string $zip     Postal code
	 * @param  string $town    Town
	 * @param  int    $country Id of the country
	 * @return string
	 */
	public static function placeKey($zip, $town, $country)
	{
		// The index of the table takes these letters for the two they stand for
		$town = strtr(trim($town), array('œ' => 'oe', 'Œ' => 'oe', 'æ' => 'ae', 'Æ' => 'ae', 'ß' => 'ss'));

		return $zip.'|'.strtolower(dol_string_unaccent($town)).'|'.$country;
	}

	/**
	 * Lines of the register, checked, with nothing of Dolibarr yet.
	 *
	 * @param  mixed $lines Lines as i-REST gives them
	 * @return array<int,array{zip:string,town:string,code:string,county:string,country:string}>|null Null when they are not what is expected
	 */
	public static function readLines($lines)
	{
		if (!is_array($lines) || empty($lines) || count($lines) > self::MAX_LINES) {
			return null;
		}
		$read = array();
		foreach ($lines as $line) {
			if (!is_array($line) || count($line) !== count(self::COLUMNS) || count(array_filter($line, 'is_string')) !== count(self::COLUMNS)) {
				return null;
			}
			$line = array_combine(self::COLUMNS, array_values($line));
			if (!preg_match('/^[0-9A-Z -]{1,10}$/', $line['zip']) || !preg_match('/^[0-9A-Z]{0,5}$/', $line['code']) || !preg_match('/^[0-9A-Z]{0,5}$/', $line['county'])
				|| !preg_match('/^[A-Z]{2}$/', $line['country']) || !preg_match("/^[\\p{L}\\p{N} '’().,\\/-]{1,100}$/u", $line['town'])) {
				return null;
			}
			$read[] = $line;
		}

		return $read;
	}

	/**
	 * Register whose correspondence this version accepts.
	 *
	 * @param  array<string,mixed> $register Register, as i-REST describes it
	 * @return array{code:string,version:string,date:string,lines:int,source:string,countries:array<int,string>}|null Null when refused (see $error)
	 */
	private function checked($register)
	{
		if (($register['code'] ?? null) !== self::REGISTER || ($register['dictionary'] ?? null) !== self::DICTIONARY || ($register['columns'] ?? null) !== self::COLUMNS) {
			$this->error = 'dictionary_refused';

			return null;
		}
		if (!preg_match('/^[0-9a-f]{64}$/', (string) ($register['version'] ?? ''))) {
			$this->error = 'invalid_response';

			return null;
		}

		return array(
			'code' => self::REGISTER,
			'version' => (string) $register['version'],
			'date' => dol_substr((string) ($register['date'] ?? ''), 0, 10),
			'lines' => (int) ($register['lines'] ?? 0),
			'source' => dol_substr((string) ($register['source'] ?? ''), 0, 255),
			'countries' => array_values(array_filter((array) ($register['countries'] ?? array()), function ($code) {
				return is_string($code) && preg_match('/^[A-Z]{2}$/', $code);
			})),
		);
	}

	/**
	 * Writes the lines of a register, as readLines() gives them, in one transaction; fill() then saves the state.
	 *
	 * @param  array<int,array{zip:string,town:string,code:string,county:string,country:string}> $lines Lines of the register
	 * @return array{insert:array<string,mixed>,update:array<string,mixed>,end:array<string,int>}|null   What was written, null on failure
	 */
	public function apply($lines)
	{
		$countries = $this->pairs("SELECT code as k, rowid as v FROM ".MAIN_DB_PREFIX."c_country");
		$counties = $this->pairs("SELECT d.code_departement as k, d.rowid as v FROM ".MAIN_DB_PREFIX."c_departements as d INNER JOIN ".MAIN_DB_PREFIX."c_regions as r ON d.fk_region = r.code_region INNER JOIN ".MAIN_DB_PREFIX."c_country as c ON r.fk_pays = c.rowid WHERE c.code = 'FR'");
		$own = $this->rows("SELECT line_key as k, zip, town, fk_county, fk_pays, active FROM ".MAIN_DB_PREFIX."irest_register_line WHERE register = '".$this->db->escape(self::REGISTER)."'");
		$rows = $this->rows("SELECT rowid as k, rowid, zip, town, fk_county, fk_pays, active FROM ".MAIN_DB_PREFIX."c_ziptown");
		if ($countries === null || $counties === null || $own === null || $rows === null) {
			return null;
		}
		$known = array();
		foreach ($lines as $line) {
			if (isset($countries[$line['country']])) {
				$known[] = array('zip' => $line['zip'], 'town' => $line['town'], 'code' => $line['code'], 'fk_county' => $line['country'] === 'FR' ? (int) ($counties[$line['county']] ?? 0) : 0, 'fk_pays' => (int) $countries[$line['country']]);
			}
		}
		$existing = array();
		foreach ($rows as $row) {
			$existing[self::placeKey($row['zip'], $row['town'], $row['fk_pays'])] = $row;
		}
		$plan = self::plan($known, $own, $existing);

		// A line the user changes in the meantime stays as they wrote it
		$unchanged = function ($key) use ($own) {
			return " AND town = '".$this->db->escape($own[$key]['town'])."' AND active = ".((int) $own[$key]['active']);
		};

		$this->db->begin();
		$ok = true;
		foreach (array_chunk($plan['insert'], self::BATCH, true) as $batch) {
			$ok = $ok && $this->insert($batch);
		}
		foreach ($plan['update'] as $key => $line) {
			$values = "town = '".$this->db->escape($line['town'])."', fk_county = ".($line['fk_county'] > 0 ? (int) $line['fk_county'] : 'NULL').", active = 1";
			$ok = $ok && $this->run("UPDATE ".MAIN_DB_PREFIX."c_ziptown SET ".$values.", town_up = '".$this->db->escape(dol_strtoupper($line['town']))."' WHERE rowid = ".((int) $line['rowid']).$unchanged($key));
			$ok = $ok && $this->run("UPDATE ".MAIN_DB_PREFIX."irest_register_line SET ".$values." WHERE register = '".$this->db->escape(self::REGISTER)."' AND line_key = '".$this->db->escape($key)."'");
		}
		foreach ($plan['end'] as $key => $rowid) {
			$ok = $ok && $this->run("UPDATE ".MAIN_DB_PREFIX."c_ziptown SET active = 0 WHERE rowid = ".((int) $rowid).$unchanged($key));
			$ok = $ok && $this->run("UPDATE ".MAIN_DB_PREFIX."irest_register_line SET active = 0 WHERE register = '".$this->db->escape(self::REGISTER)."' AND line_key = '".$this->db->escape($key)."'");
		}
		if (!$ok) {
			$this->db->rollback();
			$this->error = 'database';

			return null;
		}
		$this->db->commit();
		dol_syslog(__METHOD__.' '.self::REGISTER.': '.count($plan['insert']).' added, '.count($plan['update']).' corrected, '.count($plan['end']).' ended', LOG_INFO);

		return $plan;
	}

	/**
	 * Adds lines to the dictionary and notes them as added by this module.
	 *
	 * @param  array<string,array{zip:string,town:string,code:string,fk_county:int,fk_pays:int}> $batch Lines by lineKey()
	 * @return bool
	 */
	private function insert($batch)
	{
		$places = $marks = array();
		foreach ($batch as $key => $line) {
			$county = $line['fk_county'] > 0 ? (string) ((int) $line['fk_county']) : 'NULL';
			$common = "'".$this->db->escape($line['zip'])."', '".$this->db->escape($line['town'])."', ".$county.", ".((int) $line['fk_pays']).", 1";
			$places[] = "('".$this->db->escape($line['code'])."', '".$this->db->escape(dol_strtoupper($line['town']))."', ".$common.")";
			$marks[] = "('".$this->db->escape(self::REGISTER)."', '".$this->db->escape($key)."', ".$common.")";
		}

		return $this->run("INSERT INTO ".MAIN_DB_PREFIX."c_ziptown (code, town_up, zip, town, fk_county, fk_pays, active) VALUES ".implode(', ', $places))
			&& $this->run("INSERT INTO ".MAIN_DB_PREFIX."irest_register_line (register, line_key, zip, town, fk_county, fk_pays, active) VALUES ".implode(', ', $marks));
	}

	/**
	 * @param  string $sql Query that writes
	 * @return bool
	 */
	private function run($sql)
	{
		if ($this->db->query($sql)) {
			return true;
		}
		dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);

		return false;
	}

	/**
	 * @param  string $sql Query that gives "k" and "v"
	 * @return array<string,int>|null
	 */
	private function pairs($sql)
	{
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = 'database';

			return null;
		}
		$pairs = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$pairs[(string) $obj->k] = (int) $obj->v;
		}
		$this->db->free($resql);

		return $pairs;
	}

	/**
	 * @param  string $sql Query that gives "k" and the columns of a line
	 * @return array<string,array{rowid:int,zip:string,town:string,fk_county:int,fk_pays:int,active:int}>|null
	 */
	private function rows($sql)
	{
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = 'database';

			return null;
		}
		$rows = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$rows[(string) $obj->k] = array('rowid' => (int) ($obj->rowid ?? 0), 'zip' => (string) $obj->zip, 'town' => (string) $obj->town, 'fk_county' => (int) $obj->fk_county, 'fk_pays' => (int) $obj->fk_pays, 'active' => (int) $obj->active);
		}
		$this->db->free($resql);

		return $rows;
	}

	/**
	 * @param  array<string,mixed> $state State to save, for every entity
	 * @return bool
	 */
	private function save($state)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		if (dolibarr_set_const($this->db, self::STATE, (string) json_encode($state, JSON_UNESCAPED_UNICODE), 'chaine', 0, '', 0) < 0) {
			$this->error = 'database';

			return false;
		}

		return true;
	}
}
