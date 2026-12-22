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
 * \file    irest/class/imrstimport.class.php
 * \ingroup irest
 * \brief   Import of the settings of iAvance and i-Catalog into the keyring of the companion.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/irest/class/imrstexchange.class.php');
dol_include_once('/irest/class/imrstkeyring.class.php');

/**
 * Import of the settings (irest:ADR-0014, point 8; irest-dolibarr:SPEC-0002, "Point d'échange unique"), entity by
 * entity: the address and the key of iAvance and of i-Catalog are copied into the keyring of the companion.
 *
 * - No key is issued: a new key would revoke the one in use (irest:ADR-0005, D4). Each key copied is checked by
 *   GET /api/v1/status, and goes to the place of the type of connection i-REST gives for it.
 * - Nothing is removed: iAvance and i-Catalog read their constants until their own relay (steps 4 and 5).
 * - A key already in the keyring is never replaced: a different one is reported.
 * - When the address of i-REST differs from one module to another for an entity, the import stops for this entity
 *   and says so, without choosing.
 * - The constants of the sandbox are not copied: a value that does not match the state of i-REST is reported, nothing
 *   is changed. The state of i-REST prevails.
 *
 * The result of each entity is kept in IM_RST_IMPORT_RESULT (JSON), without any key, for the page of the services.
 */
class ImRstImport
{
	/** Constant of the result of the last import, per entity. */
	const RESULT = 'IM_RST_IMPORT_RESULT';

	/** Settings of the modules, read and never changed: address, key and sandbox mode of each one. */
	const SOURCES = array(
		'iavance' => array('url' => 'IM_AVI_API_URL', 'key' => 'IM_AVI_API_KEY', 'sandbox' => 'IM_AVI_SANDBOX'),
		'icatalog' => array('url' => 'IM_CAT_API_URL', 'key' => 'IM_CAT_API_KEY', 'sandbox' => 'IM_CAT_SANDBOX'),
	);

	/** Every source was read: what could be copied is. */
	const DONE = 'done';

	/** The addresses of i-REST differ for the entity: nothing is copied. */
	const ADDRESS_MISMATCH = 'address_mismatch';

	/** The entity has no setting of iAvance nor of i-Catalog. */
	const NOTHING = 'nothing';

	/**
	 * @var DoliDB Database handler
	 */
	private $db;

	/**
	 * @var ImRstExchange Sender of the checks
	 */
	private $exchange;

	/**
	 * @param DoliDB        $db       Database handler
	 * @param ImRstExchange $exchange Façade, whose sender checks the keys
	 */
	public function __construct($db, $exchange)
	{
		$this->db = $db;
		$this->exchange = $exchange;
	}

	/**
	 * Entities the import may run for: the current one, or every one for an administrator of all the entities.
	 *
	 * @param  User              $user User who runs the import
	 * @return array<int,int>
	 */
	public function entitiesFor($user)
	{
		global $conf;

		if (!isModEnabled('multicompany') || !empty($user->entity)) {
			return array((int) $conf->entity);
		}
		$entities = array();
		$resql = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."entity ORDER BY rowid");
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$entities[] = (int) $obj->rowid;
		}

		return empty($entities) ? array((int) $conf->entity) : $entities;
	}

	/**
	 * Runs the import for entities and keeps the result of each one.
	 *
	 * @param  array<int,int>                   $entities Entities
	 * @return array<int,array<string,mixed>>             Result by entity, see entity()
	 */
	public function run($entities)
	{
		global $conf;

		// dolibarr_set_const() also sets $conf->global, whatever the entity written: once done, $conf->global is put
		// back as it was, and what was written in the current entity is read again from the database
		$names = array_merge(array(ImRstKeyring::URL, self::RESULT), array_values(ImRstKeyring::KEYS));
		$kept = array();
		foreach ($names as $name) {
			$kept[$name] = isset($conf->global->$name) ? $conf->global->$name : null;
		}
		$results = array();
		foreach ($entities as $entity) {
			$result = $this->entity((int) $entity);
			dolibarr_set_const($this->db, self::RESULT, (string) json_encode($result), 'chaine', 0, '', (int) $entity);
			$results[(int) $entity] = $result;
		}
		if (in_array((int) $conf->entity, array_map('intval', $entities), true)) {
			$kept = array_merge($kept, ImRstKeyring::constantsOf($this->db, (int) $conf->entity, $names));
		}
		foreach ($kept as $name => $value) {
			if ($value === null) {
				unset($conf->global->$name);
			} else {
				$conf->global->$name = $value;
			}
		}

		return $results;
	}


	/**
	 * Import of one entity.
	 *
	 * @param  int                 $entity Entity
	 * @return array<string,mixed>         date, state (DONE, ADDRESS_MISMATCH, NOTHING), address_copied (bool), and per
	 *                                     source: state (absent, copied, already, conflict, refused, unavailable,
	 *                                     unknown_type, incomplete, not_saved), type of connection, sandbox ("ok", "mismatch" or
	 *                                     null when unknown); never a key
	 */
	public function entity($entity)
	{
		$names = array(ImRstKeyring::URL);
		foreach (self::SOURCES as $source) {
			$names = array_merge($names, array_values($source));
		}
		$names = array_merge($names, array_values(ImRstKeyring::KEYS));
		$values = ImRstKeyring::constantsOf($this->db, $entity, $names);
		$result = array('date' => gmdate(DATE_ATOM, dol_now()), 'state' => self::DONE, 'address_copied' => false, 'sources' => array());

		// One address for the entity, or none is chosen
		$addresses = array();
		foreach (array_merge(array('irest' => array('url' => ImRstKeyring::URL)), self::SOURCES) as $name => $source) {
			$address = rtrim((string) ($values[$source['url']] ?? ''), '/');
			if ($address !== '') {
				$addresses[$name] = $address;
			}
		}
		$present = array_filter(self::SOURCES, function ($source) use ($values) {
			return ($values[$source['url']] ?? '') !== '' || ($values[$source['key']] ?? '') !== '';
		});
		if (empty($present)) {
			$result['state'] = self::NOTHING;

			return $result;
		}
		if (count(array_unique($addresses)) > 1) {
			$result['state'] = self::ADDRESS_MISMATCH;
			$result['addresses'] = array_keys($addresses);

			return $result;
		}
		$address = (string) reset($addresses);
		if ($address !== '' && !isset($addresses['irest'])) {
			$result['address_copied'] = dolibarr_set_const($this->db, ImRstKeyring::URL, $address, 'chaine', 0, '', $entity) > 0;
		}

		foreach (self::SOURCES as $name => $source) {
			// $values follows the keys copied: a second module whose key is of the same type finds the first one held
			$result['sources'][$name] = $this->source($entity, $address, $values, $source);
		}

		return $result;
	}

	/**
	 * Import of the key of one module.
	 *
	 * @param  int                  $entity  Entity
	 * @param  string               $address Address of i-REST of the entity, '' when none
	 * @param  array<string,string> $values  Constants of the entity, decrypted; a key copied is added
	 * @param  array<string,string> $source  Names of the constants of the module
	 * @return array{state:string,type:string|null,sandbox:string|null}
	 */
	private function source($entity, $address, &$values, $source)
	{
		$key = (string) ($values[$source['key']] ?? '');
		if ($key === '' && ($values[$source['url']] ?? '') === '') {
			return array('state' => 'absent', 'type' => null, 'sandbox' => null);
		}
		if ($key === '' || $address === '') {
			return array('state' => 'incomplete', 'type' => null, 'sandbox' => null);
		}
		$status = $this->exchange->send($address, $key, 'GET', '/api/v1/status', array(), null, array('X-Irest-Client: '.ImRstExchange::RELAY_NAME.'/'.ImRstClient::MODULE_VERSION), ImRstExchange::timeout(null));
		if ($status['http_code'] === 401 || $status['http_code'] === 403) {
			return array('state' => 'refused', 'type' => null, 'sandbox' => null);
		}
		$body = $status['body'];
		if ($status['http_code'] !== 200 || !is_array($body)) {
			return array('state' => 'unavailable', 'type' => null, 'sandbox' => null);
		}
		$type = is_array($body['connection'] ?? null) ? (string) ($body['connection']['type'] ?? '') : '';
		$sandbox = is_bool($body['sandbox'] ?? null) ? (((int) ($values[$source['sandbox']] ?? 0) > 0) === $body['sandbox'] ? 'ok' : 'mismatch') : null;
		if (!isset(ImRstKeyring::KEYS[$type]) || $type === ImRstKeyring::DOLIBARR) {
			// The key of a module is the one of an attached connection, never the one of this Dolibarr
			return array('state' => 'unknown_type', 'type' => $type !== '' ? $type : null, 'sandbox' => $sandbox);
		}
		$held = (string) ($values[ImRstKeyring::KEYS[$type]] ?? '');
		if ($held !== '') {
			return array('state' => hash_equals($held, $key) ? 'already' : 'conflict', 'type' => $type, 'sandbox' => $sandbox);
		}

		if (ImRstKeyring::save($this->db, $type, $key, $entity) < 0) {
			return array('state' => 'not_saved', 'type' => $type, 'sandbox' => $sandbox);
		}
		$values[ImRstKeyring::KEYS[$type]] = $key;

		return array('state' => 'copied', 'type' => $type, 'sandbox' => $sandbox);
	}

	/**
	 * Result of the last import of the current entity, null when none ran.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function lastResult()
	{
		$result = json_decode(getDolGlobalString(self::RESULT), true);

		return is_array($result) ? $result : null;
	}
}
