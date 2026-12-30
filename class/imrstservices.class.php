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
 * \file    irest/class/imrstservices.class.php
 * \ingroup irest
 * \brief   Services of i-REST used by the modules of this Dolibarr (page "Services").
 */

dol_include_once('/irest/class/imrstclient.class.php');
dol_include_once('/irest/class/imrstdocument.class.php');

/**
 * Services of i-REST the enabled modules of this Dolibarr declare (irest:RFC-0006, lot 1), with their state in i-REST,
 * and request of a service to the administrator of i-REST.
 *
 * A module declares the services it uses in its descriptor, without depending on this module:
 * 'irest' => array('contract' => 1, 'services' => array('immediate_advance')) in contract 1, and, in contract 2, the
 * contract of each service: 'irest' => array('contract' => 2, 'services' => array('immediate_advance' => array(
 * 'contract' => 1))) (local:STD-0003, D16). Dolibarr gives the declarations of the enabled modules in
 * $conf->modules_parts['irest']. A declaration opens nothing: the state, the labels and the answer come from i-REST,
 * and no key is read, shown nor sent here but the ones of the keyring of this module (ImRstKeyring).
 */
class ImRstServices
{
	/** Version of the declaration of lot 1: a list of codes, each one spoken in contract 1. */
	const CONTRACT = 1;

	/** Versions of the declaration read by this module (local:STD-0003, D16). */
	const CONTRACTS = array(1, 2);

	/** Constant of the assignment of the services to the modules, per entity (JSON: service => modules). */
	const ASSIGNMENTS = 'IM_RST_ASSIGNMENTS';

	/** Services of this module itself, known even before it is enabled again after an update. */
	const OWN_SERVICES = array('ticket_billing', 'entity_sync', 'quote_projects', 'public_registers');

	/** States of i-REST in which a service may be asked for. */
	const REQUESTABLE = array('available', 'refused');

	/** State of a request written here that i-REST has not read yet (mode "push"). */
	const STATE_SENT = 'sent';

	/** State of a service that this i-REST does not know, or while i-REST gives no state. */
	const STATE_UNKNOWN = 'unknown';

	/** The module of the service is enabled and declares it. */
	const MODULE_DECLARED = 'declared';

	/** The module of the service is enabled but its declaration is not recorded: it is to be enabled again. */
	const MODULE_UNDECLARED = 'undeclared';

	/** The module of the service is not enabled in this Dolibarr. */
	const MODULE_DISABLED = 'disabled';

	/**
	 * @var array{connection:array{id:int,label:string}|null,requests:string} Connection of this Dolibarr in i-REST, and
	 *      "open" or why i-REST takes no request ("simulation", "suspension")
	 */
	public $context = array('connection' => null, 'requests' => 'open');

	/**
	 * @var ImRstClient Client of i-REST, its $error says why no state could be read
	 */
	private $client;

	/**
	 * @var DoliDB Database handler
	 */
	private $db;

	/**
	 * @param DoliDB      $db     Database handler
	 * @param ImRstClient $client Client of i-REST
	 */
	public function __construct($db, $client)
	{
		$this->db = $db;
		$this->client = $client;
	}

	/**
	 * Services declared by the enabled modules of the current entity.
	 *
	 * @return array{services:array<string,string>,ignored:array<int,string>,contracts:array<string,array<string,int>>,versions:array<string,int>}
	 *         See readDeclarations()
	 */
	public static function declarations()
	{
		global $conf;

		$parts = (!empty($conf->modules_parts['irest']) && is_array($conf->modules_parts['irest'])) ? $conf->modules_parts['irest'] : array();
		foreach (array_keys($parts) as $module) {
			if (!isModEnabled((string) $module)) {
				unset($parts[$module]);
			}
		}

		return self::readDeclarations($parts);
	}

	/**
	 * Reads the declarations of modules, in contract 1 or 2.
	 *
	 * @param  array<string,mixed> $parts Declaration by module, as given by Dolibarr
	 * @return array{services:array<string,string>,ignored:array<int,string>,contracts:array<string,array<string,int>>,versions:array<string,int>}
	 *         First module of each service (by name), modules whose declaration cannot be read, the contract each
	 *         module declares for each service (1 for a declaration in contract 1), and the version of the declaration
	 *         of each module read
	 */
	public static function readDeclarations($parts)
	{
		$read = array('services' => array_fill_keys(self::OWN_SERVICES, 'irest'), 'ignored' => array(), 'contracts' => array(), 'versions' => array());
		foreach (self::OWN_SERVICES as $code) {
			$read['contracts'][$code] = array('irest' => 1);
		}
		ksort($parts);
		foreach ($parts as $module => $declaration) {
			$module = (string) $module;
			$version = is_array($declaration) ? ($declaration['contract'] ?? null) : null;
			if (!in_array($version, self::CONTRACTS, true) || !is_array($declaration['services'] ?? null)) {
				$read['ignored'][] = $module;
				continue;
			}
			$read['versions'][$module] = $version;
			foreach ($declaration['services'] as $index => $entry) {
				// Contract 1: a list of codes; contract 2: code => array('contract' => n)
				$code = $version === 1 ? $entry : $index;
				$contract = $version === 1 ? 1 : (is_array($entry) ? ($entry['contract'] ?? null) : null);
				if (!is_string($code) || !preg_match('/^[a-z][a-z_]{0,31}$/', $code) || !is_int($contract) || $contract < 1 || $contract > 999) {
					$read['ignored'][] = $module;
					continue;
				}
				if (!isset($read['services'][$code])) {
					$read['services'][$code] = $module;
				}
				if (!isset($read['contracts'][$code][$module])) {
					$read['contracts'][$code][$module] = $contract;
				}
			}
		}
		$read['ignored'] = array_values(array_unique($read['ignored']));

		return $read;
	}

	/**
	 * Modules a service is assigned to in the current entity, among those that declare it: the choice of the
	 * administrator of Dolibarr, else the module the catalogue of i-REST names for the service (irest:ADR-0014,
	 * point 13; irest-dolibarr:SPEC-0006, "Après le relais").
	 *
	 * @param  string                                                     $service  Code of the service
	 * @param  array{contracts:array<string,array<string,int>>}           $declared Declarations, as declarations()
	 * @param  string                                                     $named    Module named by i-REST, '' if none
	 * @return array<int,string>
	 */
	public static function assignedModules($service, $declared, $named)
	{
		$declaring = array_keys($declared['contracts'][$service] ?? array());
		$chosen = self::assignments();
		if (isset($chosen[$service])) {
			return array_values(array_intersect($chosen[$service], $declaring));
		}

		return in_array($named, $declaring, true) ? array($named) : array();
	}

	/**
	 * Assignments chosen by the administrator of Dolibarr in the current entity.
	 *
	 * @return array<string,array<int,string>> Modules by service, the services never chosen left out
	 */
	public static function assignments()
	{
		$stored = json_decode(getDolGlobalString(self::ASSIGNMENTS), true);
		$assignments = array();
		foreach (is_array($stored) ? $stored : array() as $service => $modules) {
			if (is_string($service) && is_array($modules)) {
				$assignments[$service] = array_values(array_filter($modules, 'is_string'));
			}
		}

		return $assignments;
	}

	/**
	 * Records the modules a service is assigned to in the current entity.
	 *
	 * @param  DoliDB            $db      Database handler
	 * @param  string            $service Code of the service
	 * @param  array<int,string> $modules Modules, among those that declare the service
	 * @return int                        1 if OK, -1 if a module does not declare the service or nothing was saved
	 */
	public static function assign($db, $service, $modules)
	{
		global $conf;

		$declaring = array_keys(self::declarations()['contracts'][$service] ?? array());
		if (empty($declaring) || array_diff($modules, $declaring)) {
			return -1;
		}
		$assignments = self::assignments();
		$assignments[$service] = array_values(array_unique($modules));
		ksort($assignments);

		return dolibarr_set_const($db, self::ASSIGNMENTS, (string) json_encode($assignments), 'chaine', 0, '', $conf->entity) < 0 ? -1 : 1;
	}

	/**
	 * Services to show: those declared here, and those in place in i-REST whose module is disabled or not declared.
	 *
	 * @param  string $language Language of the labels, as Translate::$defaultlang
	 * @return array<int,array<string,mixed>> Per service: code, label, module, module_state, state, lines, reason,
	 *                                        requested_at, requestable; states "unknown" when i-REST gives none
	 */
	public function overview($language)
	{
		$declared = self::declarations()['services'];
		$answer = $this->client->services();
		if ($answer === null) {
			return self::rows($declared, array(), array(), $language, array(), false);
		}
		if (is_array($answer['connection'] ?? null)) {
			$this->context['connection'] = array('id' => (int) ($answer['connection']['id'] ?? 0), 'label' => (string) ($answer['connection']['label'] ?? ''));
		}
		$this->context['requests'] = (string) ($answer['requests'] ?? 'open');
		$services = array_values(array_filter((array) ($answer['services'] ?? array()), 'is_array'));
		$enabled = array();
		foreach ($services as $service) {
			$module = (string) ($service['module'] ?? '');
			$enabled[$module] = $module !== '' && isModEnabled($module);
		}

		return self::rows($declared, $services, $this->sentRequests(), $language, $enabled, $this->context['requests'] === 'open');
	}

	/**
	 * Rows of the page from the declarations, the answer of i-REST and the requests written here.
	 *
	 * @param  array<string,string>              $declared Module of each declared service
	 * @param  array<int,array<string,mixed>>    $services Services as given by i-REST, none when they could not be read
	 * @param  array<string,array<string,mixed>> $sent     Last request written here by service (mode "push")
	 * @param  string                            $language Language of the labels, as Translate::$defaultlang
	 * @param  array<string,bool>                $enabled  Whether the modules named by i-REST are enabled here
	 * @param  bool                              $open     Whether i-REST takes requests
	 * @return array<int,array<string,mixed>>              See overview()
	 */
	public static function rows($declared, $services, $sent, $language, $enabled, $open)
	{
		$rows = array();
		foreach ($services as $service) {
			$code = (string) ($service['code'] ?? '');
			$module = (string) ($service['module'] ?? '');
			$lines = array_values(array_filter((array) ($service['lines'] ?? array()), 'is_array'));
			$moduleState = isset($declared[$code]) ? self::MODULE_DECLARED : (!empty($enabled[$module]) ? self::MODULE_UNDECLARED : self::MODULE_DISABLED);
			unset($declared[$code]);
			// A service whose module is not here interests nobody, unless it runs in i-REST for this Dolibarr
			if ($code === '' || ($moduleState === self::MODULE_DISABLED && empty($lines))) {
				continue;
			}
			$state = self::state($service, $sent[$code] ?? null);
			$request = is_array($service['request'] ?? null) ? $service['request'] : array();
			$labels = is_array($service['labels'] ?? null) ? $service['labels'] : array();
			$rows[] = array(
				'code' => $code,
				'label' => (string) ($labels[substr($language, 0, 2)] ?? $labels['en'] ?? $code),
				'module' => $module,
				'module_state' => $moduleState,
				'state' => $state,
				'lines' => $lines,
				'reason' => $state === 'refused' ? (string) ($request['reason'] ?? '') : '',
				'requested_at' => $state === self::STATE_SENT ? (string) $sent[$code]['date'] : (string) ($request['requested_at'] ?? ''),
				'requestable' => $open && $moduleState === self::MODULE_DECLARED && in_array($state, self::REQUESTABLE, true),
			);
		}
		foreach ($declared as $code => $module) {
			$rows[] = array('code' => $code, 'label' => $code, 'module' => $module, 'module_state' => self::MODULE_DECLARED, 'state' => self::STATE_UNKNOWN, 'lines' => array(), 'reason' => '', 'requested_at' => '', 'requestable' => false);
		}

		return $rows;
	}

	/**
	 * State of a service: the one of i-REST, or "sent" while i-REST has not read the last request written here.
	 *
	 * @param  array<string,mixed>      $service Service as given by i-REST
	 * @param  array<string,mixed>|null $sent    Last request written here for this service, null if none
	 * @return string
	 */
	private static function state($service, $sent)
	{
		$state = (string) ($service['state'] ?? self::STATE_UNKNOWN);
		// The last request read, even one i-REST has left out
		$request = is_array($service['last_read'] ?? null) ? $service['last_read'] : array();
		if ($sent === null || ($request['id'] ?? null) === $sent['id'] || !in_array($state, self::REQUESTABLE, true)) {
			return $state;
		}
		$known = strtotime((string) ($request['requested_at'] ?? ''));

		return $known !== false && $known >= (int) strtotime((string) $sent['date']) ? $state : self::STATE_SENT;
	}

	/**
	 * Asks for a service. Nothing changes in the modules nor in i-REST but the request itself, which an administrator
	 * of i-REST accepts or refuses.
	 *
	 * @param  string $code Code of the service, one that overview() gives as "requestable"
	 * @param  User   $user User who asks
	 * @return bool         Whether the request is recorded (see ImRstClient::$error otherwise)
	 */
	public function request($code, $user)
	{
		foreach ($this->overview('en_US') as $row) {
			if ($row['code'] === $code && $row['requestable']) {
				return $this->client->requestService(array(
					'id' => self::uuid(),
					'service' => $code,
					'module_version' => $this->moduleVersion($row['module']),
					'user' => dol_substr((string) $user->login, 0, 64),
					'date' => gmdate(DATE_ATOM, dol_now()),
				));
			}
		}
		if ($this->client->error === '') {
			$this->client->error = $this->context['requests'] === 'open' ? 'not_requestable' : 'demonstration_open';
		}

		return false;
	}

	/**
	 * Document of the requests with one more: the last request of each service only, the others as they are.
	 *
	 * @param  mixed               $document Document as decoded, anything else counts as empty
	 * @param  array<string,mixed> $request  Request to add
	 * @return array{version:int,requests:array<int,array<string,mixed>>}
	 */
	public static function merge($document, $request)
	{
		$requests = self::lastRequests($document);
		$requests[(string) $request['service']] = $request;

		return array('version' => 1, 'requests' => array_values($requests));
	}

	/**
	 * Requests of a document by service; what cannot be read is left out.
	 *
	 * @param  mixed $document Document as decoded
	 * @return array<string,array<string,mixed>>
	 */
	public static function lastRequests($document)
	{
		$requests = array();
		foreach ((array) (is_array($document) ? ($document['requests'] ?? array()) : array()) as $request) {
			if (is_array($request) && is_string($request['id'] ?? null) && is_string($request['service'] ?? null) && is_string($request['date'] ?? null)) {
				$requests[$request['service']] = $request;
			}
		}

		return $requests;
	}

	/**
	 * Requests written here for i-REST, none in mode "read" where i-REST answers at once.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function sentRequests()
	{
		$document = $this->client->mode() === ImRstClient::MODE_PUSH ? ImRstDocument::fetch($this->db, ImRstDocument::SERVICE_REQUESTS) : null;

		return is_array($document) ? self::lastRequests(json_decode($document['content'], true)) : array();
	}

	/**
	 * Version of a module when it was last enabled, as Dolibarr records it, null when unknown.
	 *
	 * @param  string $module Name of the module, as in $conf->modules_parts
	 * @return string|null
	 */
	private function moduleVersion($module)
	{
		if ($module === 'irest') {
			return ImRstClient::MODULE_VERSION;
		}

		return self::lastActivationVersion($this->db, $module);
	}

	/**
	 * Version of a module at its last activation in the current entity, as Dolibarr records it, null when unknown.
	 *
	 * @param  DoliDB $db     Database handler
	 * @param  string $module Name of the module, as in $conf->modules_parts
	 * @return string|null
	 */
	public static function lastActivationVersion($db, $module)
	{
		global $conf;

		$sql = "SELECT note FROM ".MAIN_DB_PREFIX."const WHERE name = '".$db->escape('MAIN_MODULE_'.strtoupper($module))."'";
		$sql .= " AND entity IN (0, ".((int) $conf->entity).") ORDER BY entity DESC";
		$resql = $db->query($sql);
		$obj = $resql ? $db->fetch_object($resql) : null;
		$note = $obj ? json_decode((string) $obj->note, true) : null;
		$version = is_array($note) ? (string) ($note['lastactivationversion'] ?? '') : '';

		return $version !== '' ? dol_substr($version, 0, 32) : null;
	}

	/**
	 * Random identifier of a request (UUID, version 4), so that i-REST records it once.
	 *
	 * @return string
	 */
	private static function uuid()
	{
		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}
}
