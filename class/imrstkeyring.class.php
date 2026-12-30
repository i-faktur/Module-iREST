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
 * \file    irest/class/imrstkeyring.class.php
 * \ingroup irest
 * \brief   Keyring of the companion: address of i-REST and one key per connection, per entity.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';

/**
 * Keyring of an entity (irest:ADR-0014, point 7; irest-dolibarr:SPEC-0002, "Point d'échange unique"): the address of
 * i-REST and one key per connection of i-REST the entity uses. The key of the connection Dolibarr is the one of the
 * setup (IM_RST_API_KEY); the keys of the attached connections (URSSAF, product sheets, SMS) have their own constant.
 *
 * Every key is stored encrypted (dolEncrypt(), its name ends with _KEY as for dolibarr_set_const()) and is never shown:
 * only this module reads it, to call i-REST for the service whose connection it is. A key keeps the scope of its own
 * connection in i-REST; the companion chooses it from the offer of i-REST, never from what a calling module passes.
 */
class ImRstKeyring
{
	/** Connection of this Dolibarr, host of the others. */
	const DOLIBARR = 'dolibarr';

	/** Constant of the address of i-REST, the same for every key of the entity. */
	const URL = 'IM_RST_API_URL';

	/** Constant of the key of each type of connection of i-REST. */
	const KEYS = array(
		'dolibarr' => 'IM_RST_API_KEY',
		'urssaf' => 'IM_RST_URSSAF_KEY',
		'product_sheets' => 'IM_RST_PRODUCT_SHEETS_KEY',
		'sms' => 'IM_RST_SMS_KEY',
	);

	/**
	 * Address of i-REST of the current entity, without trailing slash, '' when not set.
	 *
	 * @return string
	 */
	public static function url()
	{
		return rtrim(getDolGlobalString(self::URL), '/');
	}

	/**
	 * Types of connection the keyring can hold.
	 *
	 * @return array<int,string>
	 */
	public static function types()
	{
		return array_keys(self::KEYS);
	}

	/**
	 * Whether a key is saved for a type of connection in the current entity.
	 *
	 * @param  string $type Type of connection of i-REST, one of types()
	 * @return bool
	 */
	public static function has($type)
	{
		return self::key($type) !== '';
	}

	/**
	 * Key of a type of connection in the current entity, '' when none. For the calls of this module only: the key is
	 * never shown, logged nor given to another module.
	 *
	 * @param  string $type Type of connection of i-REST, one of types()
	 * @return string
	 */
	public static function key($type)
	{
		if (!isset(self::KEYS[$type])) {
			return '';
		}
		$stored = getDolGlobalString(self::KEYS[$type]);

		return $stored !== '' ? trim((string) dolDecrypt($stored)) : '';
	}

	/**
	 * Saves the key of a type of connection; a blank key keeps the current one.
	 *
	 * @param  DoliDB   $db     Database handler
	 * @param  string   $type   Type of connection of i-REST, one of types()
	 * @param  string   $key    Key, '' to keep the current one
	 * @param  int|null $entity Entity, the current one when null
	 * @return int              1 if saved or kept, -1 if the type is unknown or the key could not be saved
	 */
	public static function save($db, $type, $key, $entity = null)
	{
		global $conf;

		if (!isset(self::KEYS[$type])) {
			return -1;
		}
		$key = trim($key);
		if ($key === '') {
			return 1;
		}
		$entity = $entity === null ? (int) $conf->entity : (int) $entity;
		if (dolibarr_set_const($db, self::KEYS[$type], dolEncrypt($key), 'chaine', 0, '', $entity) < 0) {
			dol_syslog(__METHOD__.' key of '.$type.' not saved in entity '.$entity.': '.$db->lasterror(), LOG_ERR);

			return -1;
		}

		return 1;
	}

	/**
	 * Values of constants of an entity as stored, without the constants shared by all the entities (entity 0): the
	 * keyring and the settings of i-Catalog and iAvance are set per entity. Encrypted values are given decrypted.
	 *
	 * @param  DoliDB            $db     Database handler
	 * @param  int               $entity Entity
	 * @param  array<int,string> $names  Names of the constants
	 * @return array<string,string>      Value by name, the missing ones left out
	 */
	public static function constantsOf($db, $entity, $names)
	{
		// Names and values as dolibarr_set_const() writes them: through the encryption of the database, when it is set
		$quoted = array();
		foreach ($names as $name) {
			$quoted[] = $db->encrypt($name);
		}
		$values = array();
		if (empty($quoted)) {
			return $values;
		}
		$sql = "SELECT ".$db->decrypt('name')." as name, ".$db->decrypt('value')." as value FROM ".MAIN_DB_PREFIX."const";
		$sql .= " WHERE entity = ".((int) $entity)." AND name IN (".implode(', ', $quoted).")";
		$resql = $db->query($sql);
		if (!$resql) {
			dol_syslog(__METHOD__.' entity '.((int) $entity).': '.$db->lasterror(), LOG_ERR);

			return $values;
		}
		while ($obj = $db->fetch_object($resql)) {
			$values[(string) $obj->name] = trim((string) dolDecrypt((string) $obj->value));
		}
		$db->free($resql);

		return $values;
	}
}
