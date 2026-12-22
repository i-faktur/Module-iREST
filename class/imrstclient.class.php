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
 * \file    class/imrstclient.class.php
 * \ingroup irest
 * \brief   Client of the API of i-REST, or of the documents written by i-REST (mode "push").
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';
dol_include_once('/irest/class/imrstdocument.class.php');
dol_include_once('/irest/class/imrstaffairs.class.php');
dol_include_once('/irest/class/imrstservices.class.php');
// Its sending, which writes neither the key, nor the address with its parameters, nor a body in the log of Dolibarr
dol_include_once('/irest/class/imrstexchange.class.php');

/**
 * Data of i-REST for the pages of the module, in the mode of the setup (constant IM_RST_MODE). Mode "read" (by
 * default): calls to the API of i-REST, server to server, with the key of the setup. Mode "push": the same answers,
 * read in the documents i-REST wrote in this Dolibarr (ImRstDocument), and the report of the prerequisites and the
 * decisions on the overruns of the affairs written there for i-REST (ImRstAffairs): Dolibarr never calls i-REST.
 * Failures are kept as a short code in $error (not_configured, not_pushed, report_not_written, decisions_not_written,
 * unauthorized, unsupported_version, not_linked, unavailable, invalid_response, and the codes of the routes of the
 * quoted services: no_workflow, no_affair, affair_billed, invalid_hours, invalid_line, glpi_unavailable; of the services:
 * services_unknown, request_not_written, not_requestable, outdated_request, demonstration_open, invalid_request); their
 * detail goes to the Dolibarr log, never the key.
 */
class ImRstClient
{
	/**
	 * Versions of the API of i-REST this module speaks. The number only changes on a breaking change, and i-REST then
	 * serves the old and the new version for a while (irest:ADR-0007, D7): a list, so that a version of the module
	 * can accept the next one before i-REST switches.
	 */
	const SUPPORTED_API_VERSIONS = array(1);

	/** Version of the module, sent to i-REST. */
	const MODULE_VERSION = '1.4.0';

	/** Mode "read": the module calls the API of i-REST. */
	const MODE_READ = 'read';

	/** Mode "push": i-REST writes its data in this Dolibarr, the module never calls i-REST. */
	const MODE_PUSH = 'push';

	/** Error codes of the routes of the quoted services kept as they are in $error. */
	const AFFAIR_ERRORS = array('no_workflow', 'no_affair', 'affair_billed', 'invalid_hours', 'invalid_line', 'glpi_unavailable');

	/** Error codes of the routes of the services kept as they are in $error. */
	const SERVICE_ERRORS = array('not_requestable', 'outdated_request', 'demonstration_open', 'invalid_request');

	/** Time-out of a call by default, in seconds. */
	const DEFAULT_TIMEOUT = 10;

	/**
	 * @var string Short code of the last failure, '' when the last call succeeded
	 */
	public $error = '';

	/**
	 * @var string Address of i-REST, without trailing slash
	 */
	private $url;

	/**
	 * @var string Key of the API of i-REST
	 */
	private $apiKey;

	/**
	 * @var int Time-out of a call, in seconds
	 */
	private $timeout;

	/**
	 * @var string Mode of the setup, MODE_READ or MODE_PUSH
	 */
	private $mode;

	/**
	 * @var callable|null Replacement of the sending (tests), as the one of ImRstExchange
	 */
	private $sender;

	/**
	 * Client of the setup of the module (constants of the current entity).
	 *
	 * The address, the key, the mode and the time-out are set per entity (local:STD-0004, R6): saveMode() and
	 * saveSetup() write them in $conf->entity, getDolGlobal*() reads the configuration of the current entity. Each
	 * entity is thus its own connection in i-REST, and a module that reuses this client gets the one of its entity.
	 *
	 * @param callable|null $sender Replacement of the sending (tests): see ImRstExchange::send()
	 */
	public function __construct($sender = null)
	{
		$this->sender = $sender;
		$this->url = rtrim(getDolGlobalString('IM_RST_API_URL'), '/');
		$stored = getDolGlobalString('IM_RST_API_KEY');
		$this->apiKey = $stored !== '' ? (string) dolDecrypt($stored) : '';
		$this->timeout = max(1, getDolGlobalInt('IM_RST_TIMEOUT', self::DEFAULT_TIMEOUT));
		$this->mode = getDolGlobalString('IM_RST_MODE') === self::MODE_PUSH ? self::MODE_PUSH : self::MODE_READ;
	}

	/**
	 * Mode of the setup.
	 *
	 * @return string MODE_READ or MODE_PUSH
	 */
	public function mode()
	{
		return $this->mode;
	}

	/**
	 * Saves the mode of the module.
	 *
	 * @param  DoliDB $db   Database handler
	 * @param  string $mode MODE_READ or MODE_PUSH
	 * @return int          1 if OK, -1 if the mode is not valid or could not be saved
	 */
	public static function saveMode($db, $mode)
	{
		global $conf;

		if (!in_array($mode, array(self::MODE_READ, self::MODE_PUSH), true)) {
			return -1;
		}
		if (dolibarr_set_const($db, 'IM_RST_MODE', $mode, 'chaine', 0, '', $conf->entity) < 0) {
			dol_syslog(__METHOD__.' mode '.$mode.' not saved in entity '.$conf->entity.': '.$db->lasterror(), LOG_ERR);

			return -1;
		}

		return 1;
	}

	/**
	 * Saves the setup of the module; a blank key keeps the current one.
	 *
	 * @param  DoliDB $db      Database handler
	 * @param  string $url     Address of i-REST
	 * @param  string $apiKey  Key of the API of i-REST, '' to keep the current one
	 * @param  int    $timeout Time-out of a call, in seconds (1 to 120)
	 * @return int             1 if OK, -1 if the address is not valid, -2 if the time-out is not valid
	 */
	public static function saveSetup($db, $url, $apiKey, $timeout)
	{
		global $conf;

		$url = rtrim(trim($url), '/');
		if ($url !== '' && !preg_match('#^https?://[^\s/]+#', $url)) {
			return -1;
		}
		if ($timeout < 1 || $timeout > 120) {
			return -2;
		}
		dolibarr_set_const($db, 'IM_RST_API_URL', $url, 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'IM_RST_TIMEOUT', (string) $timeout, 'chaine', 0, '', $conf->entity);
		if (trim($apiKey) !== '') {
			dolibarr_set_const($db, 'IM_RST_API_KEY', dolEncrypt(trim($apiKey)), 'chaine', 0, '', $conf->entity);
		}

		return 1;
	}

	/**
	 * Whether a key is saved.
	 *
	 * @return bool
	 */
	public function hasKey()
	{
		return $this->apiKey !== '';
	}

	/**
	 * Version of the API and connection of the key.
	 *
	 * @return array<string,mixed>|null Answer, null on failure (see $error)
	 */
	public function status()
	{
		$status = $this->call('GET', 'status');
		if ($status !== null && !in_array($status['api'] ?? null, self::SUPPORTED_API_VERSIONS, true)) {
			dol_syslog(__METHOD__.' API version '.json_encode($status['api'] ?? null).' not in '.json_encode(self::SUPPORTED_API_VERSIONS), LOG_WARNING);
			$this->error = 'unsupported_version';
			return null;
		}

		return $status;
	}

	/**
	 * Banks of hours of a third party, of one of its contracts only when given.
	 *
	 * @param  int      $thirdPartyId Id of the third party
	 * @param  int|null $contractId   Id of the contract, null for all
	 * @return array<string,mixed>|null Answer, null on failure (see $error)
	 */
	public function hoursBanks($thirdPartyId, $contractId = null)
	{
		$query = array('thirdparty' => (string) ((int) $thirdPartyId));
		if ($contractId !== null) {
			$query['contract'] = (string) ((int) $contractId);
		}

		return $this->call('GET', 'hours-banks', $query);
	}

	/**
	 * Banks of hours of all the customers, without the tasks.
	 *
	 * @return array<string,mixed>|null Answer, null on failure (see $error)
	 */
	public function hoursBanksOverview()
	{
		return $this->call('GET', 'hours-banks/overview');
	}

	/**
	 * Prerequisites of the workflows of i-REST in this Dolibarr.
	 *
	 * @return array<int,array<string,mixed>>|null List, null on failure (see $error)
	 */
	public function prerequisites()
	{
		$answer = $this->call('GET', 'prerequisites');
		if ($answer === null) {
			return null;
		}

		return is_array($answer['prerequisites'] ?? null) ? array_values($answer['prerequisites']) : array();
	}

	/**
	 * Reports the state of the prerequisites checked in this Dolibarr.
	 *
	 * @param  array<string,array{status:string,detail:string|null}> $states State by code
	 * @return bool                                                    Whether i-REST recorded it
	 */
	public function report($states)
	{
		return $this->call('POST', 'prerequisites/report', array(), array('prerequisites' => empty($states) ? new stdClass() : $states)) !== null;
	}

	/**
	 * State of the services of i-REST for this Dolibarr.
	 *
	 * @return array<string,mixed>|null Answer, null on failure (see $error; services_unknown with an older i-REST)
	 */
	public function services()
	{
		return $this->call('GET', 'services');
	}

	/**
	 * Asks for a service. In mode "push", the request is written in Dolibarr and i-REST reads it at its next push.
	 *
	 * @param  array{id:string,service:string,module_version:string|null,user:string,date:string} $request Request
	 * @return bool Whether the request is recorded
	 */
	public function requestService($request)
	{
		return $this->call('POST', 'services/requests', array(), $request) !== null;
	}

	/**
	 * GLPI projects of a third party, through its link to a GLPI entity in i-REST.
	 *
	 * @param  int $thirdPartyId Id of the third party
	 * @return array<int,array{id:string,name:string}>|null List, null on failure (see $error)
	 */
	public function glpiProjects($thirdPartyId)
	{
		$answer = $this->call('GET', 'quote-projects/projects', array('thirdparty' => (string) ((int) $thirdPartyId)));
		if ($answer === null) {
			return null;
		}

		return is_array($answer['projects'] ?? null) ? array_values($answer['projects']) : array();
	}

	/**
	 * Affair of quoted services of a document, line by line, as i-REST computes it. In mode "push", the decisions
	 * written here and not yet read by i-REST replace the decisions of i-REST in the lines, and the answer adds
	 * "decisions_pending" (true while i-REST has not read them) and "decisions_refused" (code of the refusal of the
	 * last decisions read by i-REST, or null).
	 *
	 * @param  string $type         proposal, order or invoice
	 * @param  int    $documentId   Id of the document
	 * @param  int    $thirdPartyId Id of the third party of the document, read in mode "push" only
	 * @return array<string,mixed>|null Answer, null on failure (see $error; no_affair when the document has none)
	 */
	public function affair($type, $documentId, $thirdPartyId = 0)
	{
		return $this->call('GET', 'quote-projects/affair', array((string) $type => (string) ((int) $documentId)) + $this->pushThirdParty($thirdPartyId));
	}

	/**
	 * Saves the decisions on the overruns of an affair: one entry per line, hours billed again (decimal text, null for
	 * none) or all of the overrun. Nothing is saved when a line is refused. In mode "push", the decisions are written
	 * in the document of the decisions of the third party, which i-REST reads at its next push or billing run.
	 *
	 * @param  int                                                   $affairId     Id of the affair in i-REST
	 * @param  array<int,array{line:int,hours:string|null,all:bool}> $lines        Decisions
	 * @param  int                                                   $thirdPartyId Id of the third party of the
	 *                                                                             document, read in mode "push" only
	 * @return array<string,mixed>|null Affair after the decisions (mode "read"), {"affair", "pending": true} (mode
	 *                                  "push"), null on failure (see $error)
	 */
	public function decideOverruns($affairId, $lines, $thirdPartyId = 0)
	{
		return $this->call('POST', 'quote-projects/affair/decisions', $this->pushThirdParty($thirdPartyId), array('affair' => (int) $affairId, 'lines' => array_values($lines)));
	}

	/**
	 * Third party given to the reading of the documents in mode "push"; i-REST finds it by itself in mode "read".
	 *
	 * @param  int                  $thirdPartyId Id of the third party
	 * @return array<string,string>               Parameter "thirdparty" in mode "push", nothing in mode "read"
	 */
	private function pushThirdParty($thirdPartyId)
	{
		return $this->mode === self::MODE_PUSH ? array('thirdparty' => (string) ((int) $thirdPartyId)) : array();
	}

	/**
	 * Calls the API and decodes its JSON answer.
	 *
	 * @param  string                $method GET or POST
	 * @param  string                $path   Path after /api/v1/
	 * @param  array<string,string>  $query  Parameters of the URL
	 * @param  array<string,mixed>|null $body Body sent as JSON
	 * @return array<string,mixed>|null      Answer, null on failure (see $error)
	 */
	private function call($method, $path, $query = array(), $body = null)
	{
		global $db;

		$this->error = '';
		if ($this->mode === self::MODE_PUSH) {
			return strpos($path, 'quote-projects/') === 0 ? $this->localAffairs($method, $path, $query, $body) : $this->local($method, $path, $query, $body);
		}
		if ($this->url === '' || $this->apiKey === '') {
			$this->error = 'not_configured';
			return null;
		}
		// Sent as the façade sends, not by getURLContent(), which writes the headers sent (the key) and the address
		// with its parameters in the log of Dolibarr; the sending logs a network failure, without the address
		$result = (new ImRstExchange($db, $this->sender))->send($this->url, $this->apiKey, $method, '/api/v1/'.$path, $query, $body, array('X-Irest-Client: irest-dolibarr/'.self::MODULE_VERSION), $this->timeout);
		$code = $result['http_code'];
		$answer = $result['body'];
		if ($code === 0) {
			$this->error = 'unavailable';
			return null;
		}
		if ($code === 401) {
			$this->error = 'unauthorized';
			return null;
		}
		if ($code === 404 && is_array($answer) && ($answer['error'] ?? null) === 'not_linked') {
			$this->error = 'not_linked';
			return null;
		}
		if ($code !== 200 && is_array($answer) && in_array($answer['error'] ?? null, array_merge(self::AFFAIR_ERRORS, self::SERVICE_ERRORS), true)) {
			dol_syslog(__METHOD__.' '.$method.' '.$path.': HTTP '.$code.' '.$answer['error'], LOG_INFO);
			$this->error = (string) $answer['error'];
			return null;
		}
		if ($code === 404 && strpos($path, 'services') === 0) {
			// An i-REST without the services: every other route still answers
			$this->error = 'services_unknown';
			return null;
		}
		if ($code !== 200 || !is_array($answer)) {
			dol_syslog(__METHOD__.' '.$method.' '.$path.': HTTP '.$code, LOG_WARNING);
			$this->error = $code >= 500 ? 'unavailable' : 'invalid_response';
			return null;
		}

		return $answer;
	}

	/**
	 * Answer of a call read in the documents written by i-REST (mode "push"); the report of the prerequisites and
	 * the requests of services are written as documents that i-REST reads back.
	 *
	 * @param  string                   $method GET or POST
	 * @param  string                   $path   Path after /api/v1/
	 * @param  array<string,string>     $query  Parameters of the URL
	 * @param  array<string,mixed>|null $body   Body of the call
	 * @return array<string,mixed>|null         Answer, null on failure (see $error)
	 */
	private function local($method, $path, $query, $body)
	{
		global $db;

		if ($method === 'POST' && $path === 'prerequisites/report') {
			if (ImRstDocument::save($db, ImRstDocument::PREREQUISITES_REPORT, (string) json_encode($body)) < 0) {
				$this->error = 'report_not_written';
				return null;
			}

			return array('recorded' => count((array) $body['prerequisites']));
		}
		if ($method === 'POST' && $path === 'services/requests') {
			// Read and written in one transaction, the row locked: two requests at once do not lose one another
			$db->begin();
			$current = ImRstDocument::fetch($db, ImRstDocument::SERVICE_REQUESTS, true);
			$merged = ImRstServices::merge(is_array($current) ? json_decode($current['content'], true) : null, (array) $body);
			if ($current === -1 || ImRstDocument::save($db, ImRstDocument::SERVICE_REQUESTS, (string) json_encode($merged)) < 0) {
				$db->rollback();
				$this->error = 'request_not_written';
				return null;
			}
			$db->commit();

			return $merged;
		}
		$keys = array('services' => ImRstDocument::SERVICES, 'status' => ImRstDocument::STATUS, 'prerequisites' => ImRstDocument::PREREQUISITES, 'hours-banks/overview' => ImRstDocument::HOURS_BANKS_OVERVIEW);
		$customer = $path === 'hours-banks';
		$key = $customer ? ImRstDocument::HOURS_BANKS_PREFIX.((int) ($query['thirdparty'] ?? 0)) : ($keys[$path] ?? '');
		$document = $key !== '' ? ImRstDocument::fetch($db, $key) : -1;
		if ($document === -1) {
			$this->error = 'invalid_response';
			return null;
		}
		if ($document === null) {
			// i-REST writes one document per linked third party: none means not linked (or not written yet)
			$this->error = $customer && ImRstDocument::lastWrite($db) !== null ? 'not_linked' : 'not_pushed';
			if ($path === 'services' && ImRstDocument::lastWrite($db) !== null) {
				$this->error = 'services_unknown';
			}
			return null;
		}
		$answer = json_decode($document['content'], true);
		if (!is_array($answer)) {
			$this->error = 'invalid_response';
			return null;
		}
		if ($customer && isset($query['contract'])) {
			$answer = self::keepContract($answer, (string) $query['contract']);
		}

		return $answer;
	}

	/**
	 * Answer of a route of the quoted services read in the document of the affairs of the third party written by
	 * i-REST, or decisions written in the document of the decisions of the third party (mode "push").
	 *
	 * @param  string                   $method GET or POST
	 * @param  string                   $path   Path after /api/v1/
	 * @param  array<string,string>     $query  Parameters of the URL, with "thirdparty"
	 * @param  array<string,mixed>|null $body   Body of the call
	 * @return array<string,mixed>|null         Answer, null on failure (see $error)
	 */
	private function localAffairs($method, $path, $query, $body)
	{
		global $db, $user;

		$thirdPartyId = (int) ($query['thirdparty'] ?? 0);
		$document = $thirdPartyId > 0 ? ImRstDocument::fetch($db, ImRstDocument::AFFAIRS_PREFIX.$thirdPartyId) : null;
		if ($document === -1) {
			$this->error = 'invalid_response';
			return null;
		}
		if ($document === null) {
			// i-REST writes one document per linked customer of a workflow of quoted services
			$this->error = ImRstDocument::lastWrite($db) !== null ? 'not_linked' : 'not_pushed';
			return null;
		}
		$affairs = json_decode($document['content'], true);
		if (!is_array($affairs)) {
			$this->error = 'invalid_response';
			return null;
		}

		if ($method === 'GET' && $path === 'quote-projects/projects') {
			if (!is_array($affairs['projects'] ?? null)) {
				$this->error = 'glpi_unavailable';
				return null;
			}

			return array('projects' => $affairs['projects']);
		}

		$decisionsKey = ImRstDocument::AFFAIR_DECISIONS_PREFIX.$thirdPartyId;
		if ($method === 'GET' && $path === 'quote-projects/affair') {
			$type = '';
			foreach (array('proposal', 'order', 'invoice') as $kind) {
				if (isset($query[$kind])) {
					$type = $kind;
				}
			}
			$answer = ImRstAffairs::find($affairs, $type, (int) ($query[$type] ?? 0));
			if ($answer === null) {
				$this->error = 'no_affair';
				return null;
			}
			$decisions = ImRstDocument::fetch($db, $decisionsKey);
			if ($decisions === -1) {
				$this->error = 'invalid_response';
				return null;
			}
			$outcome = ImRstAffairs::outcome($affairs, $decisions === null ? null : $decisions['content'], (int) $answer['affair']['id']);
			foreach ((array) ($answer['lines'] ?? array()) as $index => $line) {
				if (isset($outcome['pending'][(int) $line['id']])) {
					$answer['lines'][$index]['decision'] = $outcome['pending'][(int) $line['id']];
				}
			}
			$answer['decisions_pending'] = $outcome['pending'] !== null;
			$answer['decisions_refused'] = $outcome['refused'];

			return $answer;
		}

		if ($method === 'POST' && $path === 'quote-projects/affair/decisions') {
			$affairId = (int) ($body['affair'] ?? 0);
			$answer = ImRstAffairs::byId($affairs, $affairId);
			if ($answer === null) {
				$this->error = 'no_affair';
				return null;
			}
			if (($answer['affair']['state'] ?? '') === ImRstAffairs::STATE_BILLED) {
				$this->error = 'affair_billed';
				return null;
			}
			// Same checks as i-REST before anything is written: lines of the affair, hours of 0 or more
			$known = array_map('intval', array_column((array) ($answer['lines'] ?? array()), 'id'));
			$lines = (array) ($body['lines'] ?? array());
			foreach ($lines as $line) {
				if (!in_array((int) ($line['line'] ?? 0), $known, true)) {
					$this->error = 'invalid_line';
					return null;
				}
				if (isset($line['hours']) && (!is_numeric($line['hours']) || (float) $line['hours'] < 0)) {
					$this->error = 'invalid_hours';
					return null;
				}
			}
			if (empty($lines)) {
				$this->error = 'invalid_line';
				return null;
			}
			// Read and written in one transaction, the row locked: two decisions at once do not lose one another (the
			// very first write of a third party has no row to lock: a second one at the same time fails on the unique key)
			$db->begin();
			$current = ImRstDocument::fetch($db, $decisionsKey, true);
			$previous = is_array($current) ? json_decode($current['content'], true) : array();
			$merged = ImRstAffairs::merge(is_array($previous) ? $previous : array(), $affairs, $affairId, $lines, (int) $user->id, (string) $user->login, gmdate(DATE_ATOM, dol_now()));
			if ($current === -1 || ImRstDocument::save($db, $decisionsKey, (string) json_encode($merged)) < 0) {
				$db->rollback();
				$this->error = 'decisions_not_written';
				return null;
			}
			$db->commit();

			return array('affair' => $affairId, 'pending' => true);
		}

		$this->error = 'invalid_response';
		return null;
	}

	/**
	 * Banks of hours of one contract and the tasks taken from them, as i-REST answers with the parameter "contract".
	 *
	 * @param  array<string,mixed> $answer     Banks of hours of a third party
	 * @param  string              $contractId Id of the contract
	 * @return array<string,mixed>
	 */
	private static function keepContract($answer, $contractId)
	{
		foreach ((array) ($answer['customers'] ?? array()) as $index => $customer) {
			$banks = array_values(array_filter((array) ($customer['banks'] ?? array()), function ($bank) use ($contractId) {
				return (string) ($bank['contract']['id'] ?? '') === $contractId;
			}));
			$keys = array_column($banks, 'key');
			$answer['customers'][$index]['banks'] = $banks;
			$answer['customers'][$index]['tickets'] = array_values(array_filter((array) ($customer['tickets'] ?? array()), function ($ticket) use ($keys) {
				return in_array($ticket['bank'] ?? null, $keys, true);
			}));
		}

		return $answer;
	}

	/**
	 * Message of the last failure, in the language of the user.
	 *
	 * @param  Translate $langs Translations
	 * @return string
	 */
	public function errorMessage($langs)
	{
		// Every failure shown to a user is also in the log, to be read without a browser (socle:STD-0004, E8)
		dol_syslog(__METHOD__.' shown to the user: '.($this->error !== '' ? $this->error : 'unknown').' (mode '.$this->mode.')', LOG_NOTICE);

		return $langs->trans(self::errorKey($this->error));
	}

	/**
	 * Key of translation of the message of a code of failure, also used for the refusals of decisions read by i-REST.
	 *
	 * @param  string $code Code of failure, see $error; invalid_document for a document of decisions i-REST could not read
	 * @return string       Key of translation
	 */
	public static function errorKey($code)
	{
		$keys = array(
			'not_configured' => 'IM_RST_ErrorNotConfigured',
			'not_pushed' => 'IM_RST_ErrorNotPushed',
			'report_not_written' => 'IM_RST_ErrorReportNotWritten',
			'decisions_not_written' => 'IM_RST_ErrorDecisionsNotWritten',
			'unauthorized' => 'IM_RST_ErrorUnauthorized',
			'unsupported_version' => 'IM_RST_ErrorUnsupportedVersion',
			'not_linked' => 'IM_RST_ErrorNotLinked',
			'unavailable' => 'IM_RST_ErrorUnavailable',
			'no_workflow' => 'IM_RST_ErrorNoQuoteWorkflow',
			'no_affair' => 'IM_RST_ErrorNoAffair',
			'affair_billed' => 'IM_RST_ErrorAffairBilled',
			'invalid_hours' => 'IM_RST_ErrorInvalidHours',
			'invalid_line' => 'IM_RST_ErrorInvalidHours',
			'glpi_unavailable' => 'IM_RST_ErrorGlpiUnavailable',
			'services_unknown' => 'IM_RST_ErrorServicesUnknown',
			'request_not_written' => 'IM_RST_ErrorRequestNotWritten',
			'not_requestable' => 'IM_RST_ErrorNotRequestable',
			'outdated_request' => 'IM_RST_ErrorOutdatedRequest',
			'demonstration_open' => 'IM_RST_ErrorDemonstrationOpen',
			'invalid_request' => 'IM_RST_ErrorInvalidRequest',
			'invalid_document' => 'IM_RST_ErrorDecisionsUnreadable',
		);

		return $keys[$code] ?? 'IM_RST_ErrorInvalidResponse';
	}
}
