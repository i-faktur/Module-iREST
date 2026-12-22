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
 * \file    irest/class/imrstdemo.class.php
 * \ingroup irest
 * \brief   Demonstration of iDemo: sandbox of the connections of i-REST the companion relays.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/irest/class/imrstexchange.class.php');
dol_include_once('/irest/class/imrstkeyring.class.php');
dol_include_once('/irest/class/imrstservices.class.php');

/**
 * Data set of the companion for iDemo (iDemo:SPEC-0001, M8; irest:ADR-0014, point 12). It holds no object: it opens
 * and closes the sandbox of i-REST for the connections the companion relays, in the entity of the demonstration:
 *
 * - the connection of this Dolibarr, with its own key;
 * - the connection that serves a service whose module declares the contract 2 of the part "irest" (local:STD-0003,
 *   D16), with the key of that connection. A module still in contract 1 opens and closes its own (iAvance until its
 *   relay, step 5 of the migration).
 *
 * A connection whose type has a sandbox goes to the simulation; one without (this Dolibarr, for one) is suspended, so
 * that i-REST serves it nothing while the instance holds demonstration data. A session already open is accepted and
 * kept: onDemoEnd() closes only what onDemoStart() opened (CONST_OPENED), the same rule as the data set of iAvance.
 */
class ImRstDemo
{
	/** Sessions opened by onDemoStart(), by type of connection: "simulation" or "suspension" (JSON). */
	const CONST_OPENED = 'IM_RST_DEMO_OPENED';

	/** Label of the sessions in i-REST. */
	const LABEL = 'iDemo';

	/** @var array<int,string> Types of connection a demonstration leaves as they are: the lookup of product sheets only
	 *                         reads public sheets, its key has no right on the sandbox (decision of 2026-12-22) */
	const UNTOUCHED = array('product_sheets');

	/**
	 * @var string Error message of the last call, '' when none
	 */
	public $error = '';

	/**
	 * @var array<string,array<int,string>> Report for iDemo: warnings
	 */
	public $report = array('warnings' => array());

	/**
	 * @var DoliDB Database handler
	 */
	private $db;

	/**
	 * @var ImRstExchange Sender of the calls
	 */
	private $exchange;

	/**
	 * @param DoliDB             $db       Database handler
	 * @param ImRstExchange|null $exchange Sender of the calls, for the tests; the one of the module by default
	 */
	public function __construct($db, $exchange = null)
	{
		$this->db = $db;
		$this->exchange = $exchange !== null ? $exchange : new ImRstExchange($db);
	}

	/**
	 * Data set file of the module: no object, only the sessions of the sandbox.
	 *
	 * @return string Absolute path
	 */
	public function dataSetFile()
	{
		return dol_buildpath('/irest/demo/dataset.json', 0);
	}

	/**
	 * Tables of configuration to keep besides those of iDemo: none.
	 *
	 * @return string[]
	 */
	public function configTables()
	{
		return array();
	}

	/**
	 * Objects of the data set present in the database: none.
	 *
	 * @return array<string,int>
	 */
	public function status()
	{
		return array();
	}

	/**
	 * The data set declares no type of its own.
	 *
	 * @param  string              $type    Type
	 * @param  string              $code    Code
	 * @param  array<string,mixed> $data    Data
	 * @param  array<string,mixed> $options Options
	 * @return int                          -1
	 */
	public function createObject($type, $code, $data, $options = array())
	{
		$this->error = 'no object of type '.$type.' in the data set of i-REST';

		return -1;
	}

	/**
	 * The data set declares no type of its own.
	 *
	 * @param  string $type Type
	 * @param  string $code Code
	 * @param  int    $id   Id
	 * @return int          -1
	 */
	public function removeObject($type, $code, $id)
	{
		$this->error = 'no object of type '.$type.' in the data set of i-REST';

		return -1;
	}

	/**
	 * Connections of the entity whose sandbox the companion drives, by type: this Dolibarr, and those that serve a
	 * service whose module declares the contract 2, except the types left as they are (UNTOUCHED).
	 *
	 * @return array<int,string>|null Types of connection, null when the offer of i-REST cannot be read (see $error):
	 *                                which connections serve the relayed services is then unknown
	 */
	public function relayedTypes()
	{
		$types = array(ImRstKeyring::DOLIBARR);
		$offer = $this->exchange->readOffer(true);
		if ($offer === null) {
			$this->error = 'offer: '.$this->exchange->error;

			return null;
		}
		$declared = ImRstServices::declarations();
		foreach ((array) ($offer['services'] ?? array()) as $service) {
			$type = is_array($service) && is_array($service['connection'] ?? null) ? (string) ($service['connection']['type'] ?? '') : '';
			$code = is_array($service) ? (string) ($service['code'] ?? '') : '';
			if ($type === '' || in_array($type, $types, true) || in_array($type, self::UNTOUCHED, true)) {
				continue;
			}
			foreach (array_keys($declared['contracts'][$code] ?? array()) as $module) {
				if (($declared['versions'][$module] ?? 1) >= 2) {
					$types[] = $type;
					break;
				}
			}
		}

		return $types;
	}

	/**
	 * Entry in a demonstration: each relayed connection goes to the simulation, or is suspended when its type has no
	 * sandbox. Without the address or the key of this Dolibarr, nothing can be sent: nothing to do. Replayable. Done
	 * whole or not at all: without the offer of i-REST, nothing is opened, so that this Dolibarr is not suspended alone
	 * while a relayed connection stays real; when one connection fails, the sessions opened by this call are closed
	 * again.
	 *
	 * @param  array<string,mixed> $options Options given by iDemo: "resume" keeps the simulated state of a kept one
	 * @return int                          1 if done or nothing to do, -1 on error (see $error)
	 */
	public function onDemoStart($options = array())
	{
		global $langs;

		$this->error = '';
		$langs->load('irest@irest');
		if (ImRstKeyring::url() === '' || !ImRstKeyring::has(ImRstKeyring::DOLIBARR)) {
			$this->report['warnings'][] = $langs->trans('IM_RST_DemoNoConnection');

			return 1;
		}
		$types = $this->relayedTypes();
		if ($types === null) {
			$this->error = $langs->trans('IM_RST_DemoStartFailed', $this->error);

			return -1;
		}
		$opened = self::opened();
		$failed = array();
		$openedNow = array();
		foreach ($types as $type) {
			if (isset($opened[$type])) {
				continue;
			}
			if (!ImRstKeyring::has($type)) {
				$this->report['warnings'][] = $langs->trans('IM_RST_DemoNoKey', $type);
				continue;
			}
			$kind = $this->open($type, !empty($options['resume']));
			if ($kind === null) {
				$failed[] = $type;
			} elseif ($kind !== '') {
				$opened[$type] = $kind;
				$openedNow[$type] = $kind;
				// Recorded at once: a start that fails half way still closes what it opened; a record that fails is a
				// failure of the start, closed again below like the others
				if ($this->keepOpened($opened) < 0) {
					$failed[] = $type;
					break;
				}
			}
		}
		if (!empty($failed)) {
			$reason = implode(', ', $failed).' - '.$this->error;
			// Nothing left half done: what this call opened is closed again, without purge on a resume; a session that
			// cannot be closed stays recorded, for onDemoEnd()
			foreach ($openedNow as $type => $kind) {
				if ($this->close($type, $kind, !empty($options['resume']))) {
					unset($opened[$type]);
				}
			}
			$this->keepOpened($opened);
			$this->exchange->forget();
			$this->error = $langs->trans('IM_RST_DemoStartFailed', $reason);

			return -1;
		}
		$this->exchange->forget();

		return 1;
	}

	/**
	 * Exit of a demonstration: closes the sessions onDemoStart() opened, and only those. Replayable: a session already
	 * closed is accepted; a session that cannot be closed stays recorded for the next call.
	 *
	 * @param  array<string,mixed> $options Options given by iDemo: "keep" closes the simulation without purge
	 * @return int                          1 if done or nothing to do, -1 on error (see $error)
	 */
	public function onDemoEnd($options = array())
	{
		global $langs;

		$this->error = '';
		$opened = self::opened();
		if (empty($opened)) {
			return 1;
		}
		$langs->load('irest@irest');
		$failed = array();
		foreach ($opened as $type => $kind) {
			if ($this->close($type, $kind, !empty($options['keep']))) {
				unset($opened[$type]);
			} else {
				$failed[] = $type;
			}
		}
		$this->keepOpened($opened);
		$this->exchange->forget();
		if (!empty($failed)) {
			$this->error = $langs->trans('IM_RST_DemoEndFailed', implode(', ', $failed).' - '.$this->error);

			return -1;
		}

		return 1;
	}

	/**
	 * Opens the session of one connection.
	 *
	 * @param  string      $type   Type of the connection, a key of the keyring
	 * @param  bool        $resume Whether the simulated state of a kept demonstration is taken back
	 * @return string|null         Kind opened, '' when a session was already open (kept), null on failure
	 */
	private function open($type, $resume)
	{
		global $langs;

		$state = $this->sandbox($type, 'GET', '/api/v1/sandbox', null);
		if ($state === null) {
			return null;
		}
		if (($state['state'] ?? 'inactive') !== 'inactive') {
			$this->report['warnings'][] = $langs->trans('IM_RST_DemoSessionKept', $type);

			return '';
		}
		$body = array('reason' => 'demo', 'label' => self::LABEL);
		if (empty($state['available'])) {
			return $this->sandbox($type, 'POST', '/api/v1/sandbox/suspend', $body, array('sandbox_already_active')) === null ? null : 'suspension';
		}
		// A blank demonstration does not take the simulated state of a kept one
		if (!$resume && $this->sandbox($type, 'POST', '/api/v1/sandbox/purge', array(), array('sandbox_not_closed')) === null) {
			return null;
		}

		return $this->sandbox($type, 'POST', '/api/v1/sandbox/activate', $body, array('sandbox_already_active')) === null ? null : 'simulation';
	}

	/**
	 * Closes the session of one connection.
	 *
	 * @param  string $type Type of the connection
	 * @param  string $kind "simulation" or "suspension"
	 * @param  bool   $keep Whether the simulated state is kept for a resume
	 * @return bool
	 */
	private function close($type, $kind, $keep)
	{
		if ($kind === 'suspension') {
			return $this->sandbox($type, 'POST', '/api/v1/sandbox/resume', array(), array('sandbox_not_active')) !== null;
		}

		return $this->sandbox($type, 'POST', '/api/v1/sandbox/deactivate', array('purge' => !$keep), array('sandbox_not_active')) !== null;
	}

	/**
	 * Call of the interface of the sandbox of i-REST (irest:RFC-0003) with the key of the connection.
	 *
	 * @param  string                   $type     Type of the connection
	 * @param  string                   $method   GET or POST
	 * @param  string                   $path     Path
	 * @param  array<string,mixed>|null $body     Body, null for none
	 * @param  array<int,string>        $accepted Refusals that mean the work is already done
	 * @return array<string,mixed>|null           Answer, an empty array for an accepted refusal, null on failure
	 */
	private function sandbox($type, $method, $path, $body, $accepted = array())
	{
		$relay = ImRstExchange::RELAY_NAME.'/'.ImRstClient::MODULE_VERSION;
		$result = $this->exchange->send(ImRstKeyring::url(), ImRstKeyring::key($type), $method, $path, array(), $body, array('X-Irest-Client: '.$relay, 'X-Irest-Relay: '.$relay), ImRstExchange::timeout(null));
		$answer = is_array($result['body']) ? $result['body'] : array();
		if ($result['http_code'] === 200) {
			return $answer;
		}
		$error = is_string($answer['error'] ?? null) ? $answer['error'] : '';
		if ($error !== '' && in_array($error, $accepted, true)) {
			return array();
		}
		$this->error = $type.' '.$method.' '.$path.': HTTP '.$result['http_code'].($error !== '' ? ' '.$error : '');
		dol_syslog(__METHOD__.' '.$this->error, LOG_WARNING);

		return null;
	}

	/**
	 * Sessions opened by onDemoStart() in the current entity.
	 *
	 * @return array<string,string> Kind by type of connection
	 */
	public static function opened()
	{
		$stored = json_decode(getDolGlobalString(self::CONST_OPENED), true);
		$opened = array();
		foreach (is_array($stored) ? $stored : array() as $type => $kind) {
			if (isset(ImRstKeyring::KEYS[$type]) && in_array($kind, array('simulation', 'suspension'), true)) {
				$opened[(string) $type] = (string) $kind;
			}
		}

		return $opened;
	}

	/**
	 * Records the sessions opened.
	 *
	 * @param  array<string,string> $opened Kind by type of connection
	 * @return int                          1 if OK, -1 on error (see $error)
	 */
	private function keepOpened($opened)
	{
		global $conf;

		$result = empty($opened) ? dolibarr_del_const($this->db, self::CONST_OPENED, $conf->entity) : dolibarr_set_const($this->db, self::CONST_OPENED, (string) json_encode($opened), 'chaine', 0, '', $conf->entity);
		if ($result < 0) {
			$this->error = $this->db->lasterror();

			return -1;
		}

		return 1;
	}
}
