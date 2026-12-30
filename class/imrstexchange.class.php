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
 * \file    irest/class/imrstexchange.class.php
 * \ingroup irest
 * \brief   Single point of exchange between the modules of this Dolibarr and i-REST.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
// Only for its checks of the address (resolveDns(), isIPAllowed()): getURLContent() itself is not used
require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';
dol_include_once('/irest/class/imrstclient.class.php');
dol_include_once('/irest/class/imrstkeyring.class.php');
dol_include_once('/irest/class/imrstservices.class.php');

/**
 * Façade of the companion (irest:ADR-0014; irest-dolibarr:SPEC-0002, "Point d'échange unique"): in this Dolibarr, the
 * companion is the only client of i-REST. A module declares the services it uses in the part "irest" of its descriptor
 * (local:STD-0003, D16), then loads this class with dol_include_once('/irest/class/imrstexchange.class.php') and calls:
 *
 * - offer($service): whether the service is offered, under which contract, in which state, with which operations;
 * - call($module, $service, $operation, $body, $options): the call, answered with the HTTP code, the decoded body,
 *   the duration and the sandbox mode of the call, nothing transformed. An error of i-REST comes back as it is
 *   ("error", "message").
 *
 * Relay without memory: the body sent and the body received are never logged, kept in a cache nor written in the
 * database; only the offer of i-REST, which carries no data of a customer nor a key, is kept OFFER_TTL seconds per
 * entity. The key of each call is chosen from the offer (the connection that serves the service), never from what the
 * calling module passes, and no module reads a key. A call is accepted only for a service the calling module declares
 * and that is assigned to it: the check protects from errors, not from a hostile module (irest:ADR-0014, point 13).
 *
 * The sandbox mode is the one of i-REST, per connection: the façade sets X-Irest-Sandbox from it. Before an operation
 * that writes, the mode is read fresh (GET /api/v1/sandbox), never in the cached offer; after a "sandbox_mismatch",
 * the offer is read again and the error is given back, the call is not sent again (irest:ADR-0014, point 12).
 */
class ImRstExchange
{
	/** Contract of the offer read by this version of the companion. */
	const CONTRACT = 2;

	/** Seconds the offer is kept per entity. */
	const OFFER_TTL = 300;

	/** Longest time-out a module may ask for one call, in seconds (the bound of the setup of the companion). */
	const MAX_TIMEOUT = 120;

	/** Name of the companion in the header X-Irest-Relay. */
	const RELAY_NAME = 'irest-dolibarr';

	/** Header of the sandbox mode. */
	const SANDBOX_HEADER = 'X-Irest-Sandbox';

	/** State of i-REST of a service that can be called. */
	const IN_SERVICE = 'in_service';

	/** Methods of the operations. */
	const METHODS = array('GET' => 'GET', 'POST' => 'POST', 'PUT' => 'PUT', 'PATCH' => 'PATCH', 'DELETE' => 'DELETE');

	/**
	 * Services whose operations that write nothing this module reads itself, for its page "Services", without declaring
	 * them: code => contract. The SMS belong to the modules that declare them (irest:ADR-0017).
	 */
	const OWN_READINGS = array('sms' => 1);

	/** States of the sandbox of a connection in i-REST. */
	const SANDBOX_STATES = array('active', 'inactive', 'suspended');

	/**
	 * @var string Short code of the last refusal of the façade itself, '' when the last call was sent: not_configured,
	 *             unavailable, invalid_response, contract_unsupported (of the offer), not_offered, not_in_service,
	 *             unknown_operation, invalid_module, not_declared, not_assigned, operation_contract, missing_parameter,
	 *             invalid_parameter, invalid_body, sender_refused, no_key, sandbox_unknown, sandbox_suspended, sandbox_required
	 */
	public $error = '';

	/**
	 * @var array<int,array<string,mixed>> Offer read during this request and its date, per entity
	 */
	private static $offers = array();

	/**
	 * @var DoliDB Database handler
	 */
	private $db;

	/**
	 * @var callable|null Sender of the HTTP calls, for the tests: same arguments and answer as send()
	 */
	private $sender;

	/**
	 * @param DoliDB        $db     Database handler
	 * @param callable|null $sender Sender of the HTTP calls, for the tests only
	 */
	public function __construct($db, $sender = null)
	{
		$this->db = $db;
		$this->sender = $sender;
	}

	/**
	 * Offer of a service to this Dolibarr, as i-REST gives it under contract 2 (irest:SPEC-0009, section 3).
	 *
	 * @param  string                   $service Code of the service
	 * @param  bool                     $fresh   True to read the offer again from i-REST
	 * @return array<string,mixed>|null          The service: code, module, state, lines, operations, connection
	 *                                           (type, role, sandbox) or null, module_minimum; null when i-REST does
	 *                                           not offer it or the offer cannot be read (see $error)
	 */
	public function offer($service, $fresh = false)
	{
		$offer = $this->readOffer($fresh);
		if ($offer === null) {
			return null;
		}
		foreach ((array) ($offer['services'] ?? array()) as $entry) {
			if (is_array($entry) && ($entry['code'] ?? null) === $service) {
				return $entry;
			}
		}
		$this->error = 'not_offered';

		return null;
	}

	/**
	 * Whole offer of i-REST to this Dolibarr, from the cache when it is recent.
	 *
	 * @param  bool                     $fresh True to read it again from i-REST
	 * @return array<string,mixed>|null        Answer of GET /api/v1/services?contract=2, null on failure (see $error)
	 */
	public function readOffer($fresh = false)
	{
		global $conf;

		$this->error = '';
		$entity = (int) $conf->entity;
		if (!$fresh) {
			$cached = self::$offers[$entity] ?? $this->cachedOffer();
			if (is_array($cached) && (int) ($cached['read_at'] ?? 0) > dol_now() - self::OFFER_TTL) {
				self::$offers[$entity] = $cached;

				return $cached['offer'];
			}
		}
		$url = ImRstKeyring::url();
		$key = ImRstKeyring::key(ImRstKeyring::DOLIBARR);
		if ($url === '' || $key === '') {
			$this->error = 'not_configured';

			return null;
		}
		$result = $this->send($url, $key, 'GET', '/api/v1/services', array('contract' => (string) self::CONTRACT), null, array('X-Irest-Client: '.self::RELAY_NAME.'/'.ImRstClient::MODULE_VERSION), self::timeout(null));
		$answer = $result['body'];
		if ($result['http_code'] === 400 && is_array($answer) && ($answer['error'] ?? null) === 'contract_unsupported') {
			$this->error = 'contract_unsupported';
		} elseif ($result['http_code'] === 0 || $result['http_code'] >= 500) {
			$this->error = 'unavailable';
		} elseif ($result['http_code'] !== 200 || !is_array($answer) || (int) ($answer['contract'] ?? 0) !== self::CONTRACT) {
			$this->error = 'invalid_response';
		}
		if ($this->error !== '') {
			dol_syslog(__METHOD__.' offer of entity '.$entity.': HTTP '.$result['http_code'].' '.$this->error, LOG_WARNING);
			$this->forget();

			return null;
		}
		self::$offers[$entity] = array('read_at' => dol_now(), 'offer' => $answer);
		$this->keepOffer(self::$offers[$entity]);

		return $answer;
	}

	/**
	 * Forgets the offer of the current entity: the next call reads it again.
	 *
	 * @return void
	 */
	public function forget()
	{
		global $conf;

		unset(self::$offers[(int) $conf->entity]);
		$file = self::offerFile();
		if ($file !== '' && file_exists($file)) {
			dol_delete_file($file, 0, 0, 0, null, false, 0);
		}
	}

	/**
	 * Calls an operation of a service of i-REST for a module of this Dolibarr.
	 *
	 * @param  string                   $module    Name of the calling module, as in $conf->modules_parts ("iavance")
	 * @param  string                   $service   Code of the service ("immediate_advance")
	 * @param  string                   $operation Code of the operation in the offer ("payment_request")
	 * @param  mixed                    $body      Body sent as JSON (an array), null for none
	 * @param  array<string,mixed>      $options   "params": values of the {names} of the path; "query": parameters of
	 *                                             the URL; "timeout": seconds, MAX_TIMEOUT at most, the one of the
	 *                                             setup by default; "version": version of the calling module, the one
	 *                                             of its last activation by default; "if_none_match": version held;
	 *                                             "sandbox_required": true to send only to the simulation (data
	 *                                             of a demonstration): the mode is read fresh, and the call is
	 *                                             refused unless a simulation session is open
	 * @return array{http_code:int,body:mixed,content:string,duration:int,sandbox:bool,error:string,message:string}|null
	 *                                             Answer of i-REST as it is: code (0 when i-REST cannot be reached),
	 *                                             decoded body, raw text of the answer (kept even when it is not
	 *                                             JSON), duration in milliseconds, sandbox mode of the call,
	 *                                             "error" and "message" of i-REST ('' when none); null when the façade
	 *                                             refuses the call before sending it (see $error)
	 */
	public function call($module, $service, $operation, $body = null, $options = array())
	{
		$this->error = '';
		$target = $this->target($module, $service, $operation, $options);
		if ($target === null) {
			return null;
		}
		$sent = $body;
		if ($sent !== null && !is_array($sent)) {
			$this->error = 'invalid_body';

			return null;
		}
		// The sender of an SMS is the one of the connection, never one a module names (irest:ADR-0017)
		if ($service === 'sms' && $sent !== null && array_key_exists('sender', $sent)) {
			$this->error = 'sender_refused';

			return null;
		}
		// The mode of a writing operation is read fresh: a session closed meanwhile would otherwise let a real
		// sending be simulated, or a simulated one be refused (irest:ADR-0014, point 12). So is the mode of any call
		// the kept offer gives in simulation: a session closed meanwhile would otherwise give simulated answers taken
		// for real ones (a product sheet filling a real product)
		$sandbox = $target['sandbox'];
		$required = !empty($options['sandbox_required']);
		$writes = $target['writes'] || $required;
		if ($writes || $sandbox) {
			$mode = $this->readMode($target);
			if ($mode === null) {
				dol_syslog(__METHOD__.' '.$module.' '.$service.' '.$operation.': sandbox mode unknown', LOG_WARNING);
				$this->error = 'sandbox_unknown';

				return null;
			}
			// A suspended connection serves nothing (a demonstration is open): nothing that writes is sent; it keeps
			// reading
			if ($mode === 'suspended' && $writes) {
				$this->error = 'sandbox_suspended';

				return null;
			}
			// Asked for the simulation only: a session closed since the caller checked it is not sent for real
			if ($required && $mode !== 'active') {
				$this->error = 'sandbox_required';

				return null;
			}
			$sandbox = $mode === 'active';
		}
		$headers = $target['headers'];
		$headers[] = self::SANDBOX_HEADER.': '.($sandbox ? '1' : '0');
		if (is_string($options['if_none_match'] ?? null) && $options['if_none_match'] !== '') {
			$headers[] = 'If-None-Match: "'.str_replace(array('"', "\r", "\n"), '', $options['if_none_match']).'"';
		}
		$result = $this->send($target['url'], $target['key'], $target['method'], $target['path'], is_array($options['query'] ?? null) ? $options['query'] : array(), $sent, $headers, $target['timeout']);
		$answer = $result['body'];
		$error = is_array($answer) && is_string($answer['error'] ?? null) ? $answer['error'] : '';
		if ($result['http_code'] === 409 && $error === 'sandbox_mismatch') {
			// The mode changed in i-REST: the offer is read again, the call is not sent again
			$this->forget();
			$this->readOffer(true);
		} elseif (in_array($result['http_code'], array(403, 409), true)) {
			$this->forget();
		}
		// Never the body: it may carry personal data
		dol_syslog(__METHOD__.' '.$module.' '.$service.' '.$operation.': HTTP '.$result['http_code'].($error !== '' ? ' '.$error : ''), $result['http_code'] >= 200 && $result['http_code'] < 400 ? LOG_DEBUG : LOG_INFO);

		return array(
			'http_code' => $result['http_code'],
			'body' => $answer,
			'content' => is_string($result['content'] ?? null) ? $result['content'] : '',
			'duration' => $result['duration'],
			'sandbox' => $sandbox,
			'error' => $error,
			'message' => is_array($answer) && is_string($answer['message'] ?? null) ? $answer['message'] : '',
		);
	}

	/**
	 * Mode of the sandbox of the connection that serves an operation, read fresh from i-REST (GET /api/v1/sandbox),
	 * never in the cached offer: for what is shown to the user about where the sendings go.
	 *
	 * @param  string              $module    See call()
	 * @param  string              $service   See call()
	 * @param  string              $operation See call()
	 * @param  array<string,mixed> $options   See call(): "timeout", "version"
	 * @return string|null                    active, inactive or suspended; null when unknown (see $error)
	 */
	public function sandboxMode($module, $service, $operation, $options = array())
	{
		$this->error = '';
		$target = $this->target($module, $service, $operation, $options);
		if ($target === null) {
			return null;
		}
		$mode = $this->readMode($target);
		if ($mode === null) {
			$this->error = 'sandbox_unknown';
		}

		return $mode;
	}

	/**
	 * Reads the mode of the sandbox of the connection of a target from i-REST.
	 *
	 * @param  array{url:string,key:string,headers:array<int,string>,timeout:int} $target See target()
	 * @return string|null One of SANDBOX_STATES, null when i-REST does not give one
	 */
	private function readMode($target)
	{
		$state = $this->send($target['url'], $target['key'], 'GET', '/api/v1/sandbox', array(), null, $target['headers'], $target['timeout']);
		$mode = is_array($state['body']) ? ($state['body']['state'] ?? null) : null;

		return $state['http_code'] === 200 && is_string($mode) && in_array($mode, self::SANDBOX_STATES, true) ? $mode : null;
	}

	/**
	 * Where and how a call goes, once the façade accepts it.
	 *
	 * @param  string              $module    See call()
	 * @param  string              $service   See call()
	 * @param  string              $operation See call()
	 * @param  array<string,mixed> $options   See call()
	 * @return array{url:string,key:string,method:string,path:string,writes:bool,sandbox:bool,headers:array<int,string>,timeout:int}|null
	 *                                        Null when refused (see $error)
	 */
	private function target($module, $service, $operation, $options)
	{
		if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/', $module) || !isModEnabled($module)) {
			$this->error = 'invalid_module';

			return null;
		}
		$declared = ImRstServices::declarations();
		$contract = $declared['contracts'][$service][$module] ?? null;
		$own = $contract === null && $module === 'irest' && isset(self::OWN_READINGS[$service]);
		if ($own) {
			$contract = self::OWN_READINGS[$service];
		}
		if ($contract === null) {
			$this->error = 'not_declared';

			return null;
		}
		$offered = $this->offer($service);
		if ($offered === null) {
			return null;
		}
		if (!$own && !in_array($module, ImRstServices::assignedModules($service, $declared, (string) ($offered['module'] ?? '')), true)) {
			$this->error = 'not_assigned';

			return null;
		}
		if (($offered['state'] ?? null) !== self::IN_SERVICE || !is_array($offered['connection'] ?? null)) {
			$this->error = 'not_in_service';

			return null;
		}
		$found = null;
		foreach ((array) ($offered['operations'] ?? array()) as $entry) {
			if (is_array($entry) && ($entry['code'] ?? null) === $operation) {
				$found = $entry;
				break;
			}
		}
		$method = strtoupper((string) ($found['method'] ?? ''));
		$path = (string) ($found['path'] ?? '');
		if ($found === null || !isset(self::METHODS[$method]) || strpos($path, '/api/v1/') !== 0) {
			$this->error = 'unknown_operation';

			return null;
		}
		if ($own && !empty($found['writes'])) {
			$this->error = 'not_declared';

			return null;
		}
		// A module speaks the contract of the operations it was written for: a change of contract is not guessed
		if ((int) ($found['contract'] ?? 0) !== (int) $contract) {
			$this->error = 'operation_contract';

			return null;
		}
		$params = is_array($options['params'] ?? null) ? $options['params'] : array();
		$filled = self::fill($path, $params);
		if ($filled === null) {
			$this->error = self::refusal($path, $params);

			return null;
		}
		$path = $filled;
		// The key is the one of the connection that serves the service in the offer, never one the module names
		$type = (string) ($offered['connection']['type'] ?? '');
		$key = ImRstKeyring::key($type);
		$url = ImRstKeyring::url();
		if ($url === '' || $key === '') {
			$this->error = $url === '' ? 'not_configured' : 'no_key';

			return null;
		}

		return array(
			'url' => $url,
			'key' => $key,
			'method' => $method,
			'path' => $path,
			'writes' => !empty($found['writes']),
			'sandbox' => ($offered['connection']['sandbox'] ?? null) === 'active',
			'headers' => array(
				'X-Irest-Client: '.$module.'/'.$this->versionOf($module, $options['version'] ?? null),
				'X-Irest-Relay: '.self::RELAY_NAME.'/'.ImRstClient::MODULE_VERSION,
			),
			'timeout' => self::timeout($options['timeout'] ?? null),
		);
	}

	/**
	 * Path of an operation with the values of its parameters, each one encoded. A value "." or ".." is refused: the
	 * client would resolve it, and the call would reach another route than the operation.
	 *
	 * @param  string              $path   Path of the offer, with {names}
	 * @param  array<string,mixed> $params Values by name
	 * @return string|null                 Null when a parameter has no value or a value that is refused
	 */
	public static function fill($path, $params)
	{
		$missing = false;
		$filled = preg_replace_callback('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', function ($match) use ($params, &$missing) {
			$value = $params[$match[1]] ?? null;
			if (!is_scalar($value) || in_array((string) $value, array('', '.', '..'), true)) {
				$missing = true;

				return '';
			}

			return rawurlencode((string) $value);
		}, $path);

		return $missing || !is_string($filled) ? null : $filled;
	}

	/**
	 * Why fill() refuses the values of a path: "invalid_parameter" for "." or "..", else "missing_parameter".
	 *
	 * @param  string              $path   Path of the offer, with {names}
	 * @param  array<string,mixed> $params Values by name
	 * @return string
	 */
	public static function refusal($path, $params)
	{
		preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $path, $names);
		foreach ($names[1] as $name) {
			if (in_array($params[$name] ?? null, array('.', '..'), true)) {
				return 'invalid_parameter';
			}
		}

		return 'missing_parameter';
	}

	/**
	 * Time-out of a call: the one asked for, bounded, or the one of the setup.
	 *
	 * @param  mixed $asked Seconds asked for by the module, null for the setup
	 * @return int
	 */
	public static function timeout($asked)
	{
		$timeout = is_int($asked) ? $asked : max(1, getDolGlobalInt('IM_RST_TIMEOUT', ImRstClient::DEFAULT_TIMEOUT));

		return max(1, min(self::MAX_TIMEOUT, $timeout));
	}

	/**
	 * Version of the calling module: the one it gives, or the one of its last activation.
	 *
	 * @param  string $module Name of the module
	 * @param  mixed  $given  Version given by the module
	 * @return string
	 */
	private function versionOf($module, $given)
	{
		if (is_string($given) && preg_match('/^\d+(\.\d+){0,2}([-+][0-9A-Za-z.-]{1,32})?$/', $given)) {
			return $given;
		}
		$version = ImRstServices::lastActivationVersion($this->db, $module);

		return $version !== null && preg_match('/^\d+(\.\d+){0,2}([-+][0-9A-Za-z.-]{1,32})?$/', $version) ? $version : '0';
	}

	/**
	 * Sends a call to i-REST. Kept apart for the tests, which give their own sender.
	 *
	 * @param  string               $url     Address of i-REST, without trailing slash
	 * @param  string               $key     Key of the connection
	 * @param  string               $method  Method, a key of METHODS
	 * @param  string               $path    Path, from /api/v1/
	 * @param  array<string,mixed>  $query   Parameters of the URL
	 * @param  array<mixed>|null    $body    Body sent as JSON
	 * @param  array<int,string>    $headers More headers ("Name: value")
	 * @param  int                  $timeout Seconds
	 * @return array{http_code:int,body:mixed,content?:string,duration:int}
	 */
	public function send($url, $key, $method, $path, $query, $body, $headers, $timeout)
	{
		if ($this->sender !== null) {
			return call_user_func($this->sender, $url, $key, $method, $path, $query, $body, $headers, $timeout);
		}
		$all = array_merge(array('Authorization: Bearer '.$key, 'Accept: application/json'), $headers);
		if ($body !== null) {
			$all[] = 'Content-Type: application/json';
		}
		$started = microtime(true);
		$result = self::curl($url.$path.(empty($query) ? '' : '?'.http_build_query($query)), self::METHODS[$method] ?? 'GET', $body !== null ? (string) json_encode($body) : null, $all, $timeout);
		$duration = (int) round((microtime(true) - $started) * 1000);
		if ($result['http_code'] === 0) {
			dol_syslog(__METHOD__.' '.$method.' '.$path.': '.$result['error'], LOG_WARNING);
		}

		return array('http_code' => $result['http_code'], 'body' => json_decode($result['content'], true), 'content' => $result['content'], 'duration' => $duration);
	}

	/**
	 * Address of i-REST checked as getURLContent() checks it, a local or external address allowed: host name of a
	 * metadata server or all in digits refused, address resolved once and checked by isIPAllowed(), link-local
	 * range refused.
	 *
	 * @param  string $url Full address
	 * @return array{ip:string,refused:string} Address to connect to, and the reason of a refusal ('' when allowed)
	 */
	public static function checkedAddress($url)
	{
		$parts = parse_url($url);
		$host = is_array($parts) ? str_replace(array('[', ']'), '', (string) ($parts['host'] ?? '')) : '';
		if ($host === '' || $host === 'metadata.google.internal' || preg_match('/^[x0-9a-f]+$/i', $host)) {
			return array('ip' => '', 'refused' => 'host name of i-REST not allowed');
		}
		if (in_array($host, array('localhost', 'localhost.domain'), true)) {
			$ip = '127.0.0.1';
		} elseif (in_array($host, array('ip6-localhost', 'ip6-loopback'), true)) {
			$ip = '::1';
		} else {
			$ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : (string) resolveDns($host);
		}
		if (!filter_var($ip, FILTER_VALIDATE_IP)) {
			return array('ip' => '', 'refused' => 'host of i-REST not resolved');
		}
		$refused = isIPAllowed($ip, 2);
		if ($refused === '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && (ip2long($ip) & 0xFFFF0000) === (int) ip2long('169.254.0.0')) {
			$refused = 'link-local address refused';
		}

		return array('ip' => $refused === '' ? $ip : '', 'refused' => $refused === '' ? '' : 'address of i-REST not allowed: '.$refused);
	}

	/**
	 * One HTTP call, made with curl here rather than getURLContent(): getURLContent() writes the headers sent in the
	 * log of Dolibarr, and so the key (Authorization), and the URL with its parameters. Same protections as
	 * getURLContent() with a local or external address allowed (i-REST may be on the local network in development,
	 * or on Internet when hosted): http and https only, no redirection; a host name of a metadata server or all in
	 * digits refused; the address resolved once, checked by isIPAllowed() (metadata servers of the clouds), then
	 * used for the connection (no second resolution); bounded time-outs; the version of TLS, the proxy and the check
	 * of the certificate of the setup of Dolibarr. The link-local range (169.254.0.0/16, metadata servers) is refused
	 * too. Nothing is logged here.
	 *
	 * @param  string            $url     Full address
	 * @param  string            $method  Method
	 * @param  string|null       $body    Body, null for none
	 * @param  array<int,string> $headers Headers ("Name: value")
	 * @param  int               $timeout Seconds
	 * @return array{http_code:int,content:string,error:string}
	 */
	private static function curl($url, $method, $body, $headers, $timeout)
	{
		global $dolibarr_main_prod;

		if (!function_exists('curl_init') || !preg_match('#^https?://#i', $url)) {
			return array('http_code' => 0, 'content' => '', 'error' => 'curl or address not usable');
		}
		$target = self::checkedAddress($url);
		if ($target['refused'] !== '') {
			return array('http_code' => 0, 'content' => '', 'error' => $target['refused']);
		}
		$parts = (array) parse_url($url);
		$ip = $target['ip'];
		$verify = !empty($dolibarr_main_prod) && !getDolGlobalString('MAIN_CURL_DISABLE_VERIFYPEER');
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
		curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_USERAGENT, 'Dolibarr irest');
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
		curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verify);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verify ? 2 : 0);
		if (getDolGlobalString('MAIN_CURL_SSLVERSION')) {
			$version = getDolGlobalString('MAIN_CURL_SSLVERSION');
			curl_setopt($ch, CURLOPT_SSLVERSION, is_numeric($version) ? (int) $version : (defined($version) ? (int) constant($version) : 0));
		}
		// The address checked is the one used: no second resolution between the check and the connection
		if (defined('CURLOPT_CONNECT_TO')) {
			$port = isset($parts['port']) ? (string) $parts['port'] : '';
			curl_setopt($ch, CURLOPT_CONNECT_TO, array($parts['host'].':'.$port.':'.(strpos($ip, ':') !== false ? '['.$ip.']' : $ip).':'.$port));
		}
		if ($method !== 'GET') {
			curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
		}
		if ($body !== null) {
			curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
		}
		if (getDolGlobalInt('MAIN_PROXY_USE')) {
			curl_setopt($ch, CURLOPT_PROXY, getDolGlobalString('MAIN_PROXY_HOST').':'.getDolGlobalInt('MAIN_PROXY_PORT'));
			if (getDolGlobalString('MAIN_PROXY_USER')) {
				curl_setopt($ch, CURLOPT_PROXYUSERPWD, getDolGlobalString('MAIN_PROXY_USER').':'.getDolGlobalString('MAIN_PROXY_PASS'));
			}
		}
		$content = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$error = curl_error($ch);
		curl_close($ch);

		return array('http_code' => is_string($content) ? $code : 0, 'content' => is_string($content) ? $content : '', 'error' => $error);
	}


	/**
	 * File of the offer of the current entity, '' when the module has no temporary directory.
	 *
	 * @return string
	 */
	private static function offerFile()
	{
		global $conf;

		$dir = isset($conf->irest) && !empty($conf->irest->dir_temp) ? (string) $conf->irest->dir_temp : '';

		return $dir !== '' ? $dir.'/offer.json' : '';
	}

	/**
	 * Offer kept in the file of the entity.
	 *
	 * @return array<string,mixed>|null
	 */
	private function cachedOffer()
	{
		$file = self::offerFile();
		if ($file === '' || !is_readable($file)) {
			return null;
		}
		$kept = json_decode((string) file_get_contents($file), true);

		return is_array($kept) && is_array($kept['offer'] ?? null) ? $kept : null;
	}

	/**
	 * Keeps the offer in the file of the entity; a failure only costs a new reading.
	 *
	 * @param  array<string,mixed> $kept Offer and date of reading
	 * @return void
	 */
	private function keepOffer($kept)
	{
		$file = self::offerFile();
		if ($file === '' || dol_mkdir(dirname($file)) < 0) {
			return;
		}
		if (file_put_contents($file, (string) json_encode($kept), LOCK_EX) !== false) {
			dolChmod($file);
		}
	}
}
