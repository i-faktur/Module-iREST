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
 * \file    irest/class/imrstsms.class.php
 * \ingroup irest
 * \brief   Service messages by SMS for the modules of this Dolibarr (irest:ADR-0017).
 */

dol_include_once('/irest/class/imrstexchange.class.php');

/**
 * SMS of i-REST for a module (irest-dolibarr:SPEC-0002, "SMS"): preview, sending, state and consumption, through the
 * point of exchange (ImRstExchange). The module declares the service "sms" in contract 1 in the part "irest" of its
 * descriptor, and the administrator of Dolibarr assigns it the service on the page "Services".
 *
 * The module keeps its message and presents it again, under the same identifier, after a temporary refusal or a
 * failure: the same identifier never makes two SMS. Nothing is presented again here. Neither the number nor the text is
 * kept or logged. The sender is the one of the connection: a message that names one is refused. This class is no SMS
 * engine of Dolibarr (MAIN_SMS_SENDMODE): the native screens send nothing through it.
 */
class ImRstSms
{
	/** Code of the service in i-REST. */
	const SERVICE = 'sms';

	/** Fields of a message, all required but "just_requested". */
	const FIELDS = array('id', 'nature', 'to', 'text', 'deadline', 'just_requested');

	/**
	 * @var string Short code of the last failure, '' when none: a refusal of ImRstExchange, "sender_refused",
	 *             "invalid_message", "unavailable" (present the message again, same identifier), or the error of i-REST
	 */
	public $error = '';

	/**
	 * @var ImRstExchange Point of exchange
	 */
	private $exchange;

	/**
	 * @var string Name of the calling module
	 */
	private $module;

	/**
	 * @param ImRstExchange $exchange Point of exchange
	 * @param string        $module   Name of the calling module, as in $conf->modules_parts ("iavance")
	 */
	public function __construct($exchange, $module)
	{
		$this->exchange = $exchange;
		$this->module = $module;
	}

	/**
	 * What the service allows: service ("active" or "inactive"), sandbox, sender, brand, domains, natures, closed
	 * (night), max_sms, max_per_recipient.
	 *
	 * @return array<string,mixed>|null Null on failure (see $error)
	 */
	public function offer()
	{
		return $this->ask('offer', null, array());
	}

	/**
	 * Number of SMS of a text and the reasons for which it would be refused for good; nothing is sent.
	 *
	 * @param  string $nature Nature of the message, one of offer()
	 * @param  string $text   Text, without the brand name, which i-REST puts at its head
	 * @param  string $to     Mobile number, '' to check the text only
	 * @return array<string,mixed>|null "sms", "text" (as it would leave), "refusals"; null on failure (see $error)
	 */
	public function preview($nature, $text, $to = '')
	{
		$body = array('nature' => $nature, 'text' => $text);
		if ($to !== '') {
			$body['to'] = $to;
		}

		return $this->ask('preview', $body, array());
	}

	/**
	 * Presents a message.
	 *
	 * @param  array<string,mixed> $message "id": stable identifier given by the module (1 to 64 letters, digits, ".",
	 *                                      "_", ":", "-"); "nature"; "to"; "text"; "deadline": timestamp after which
	 *                                      the message is worth nothing; "just_requested": true for a link the person
	 *                                      has just asked for
	 * @return array<string,mixed>|null     "id", "state", "sms" and, when refused, "refusal" and "temporary" (true: the
	 *                                      same message may be presented later); null on failure (see $error)
	 */
	public function send($message)
	{
		$this->error = '';
		if (array_key_exists('sender', $message)) {
			$this->error = 'sender_refused';

			return null;
		}
		$deadline = $message['deadline'] ?? null;
		if (array_diff(array_keys($message), self::FIELDS) || !is_int($deadline)) {
			$this->error = 'invalid_message';

			return null;
		}
		$message['deadline'] = gmdate(DATE_ATOM, $deadline);
		$message['just_requested'] = !empty($message['just_requested']);

		return $this->ask('send', $message, array());
	}

	/**
	 * State of a message presented by this Dolibarr.
	 *
	 * @param  string $id Identifier the module gave
	 * @return array<string,mixed>|null See send(); null on failure ("not_found" when it was never presented)
	 */
	public function state($id)
	{
		return $this->ask('state', null, array('params' => array('id' => $id)));
	}

	/**
	 * Consumption of the month: "month", "client" (sms, cap, remaining, active: the whole customer) and "own" (messages,
	 * sms: this Dolibarr).
	 *
	 * @return array<string,mixed>|null Null on failure (see $error)
	 */
	public function usage()
	{
		return $this->ask('usage', null, array());
	}

	/**
	 * Calls an operation of the service.
	 *
	 * @param  string                   $operation Code of the operation
	 * @param  array<string,mixed>|null $body      Body, null for none
	 * @param  array<string,mixed>      $options   Options of ImRstExchange::call()
	 * @return array<string,mixed>|null
	 */
	private function ask($operation, $body, $options)
	{
		$this->error = '';
		$answer = $this->exchange->call($this->module, self::SERVICE, $operation, $body, $options);
		if ($answer === null) {
			$this->error = $this->exchange->error;

			return null;
		}
		if ($answer['http_code'] !== 200 || !is_array($answer['body'])) {
			$this->error = $answer['error'] !== '' && $answer['http_code'] < 500 ? $answer['error'] : 'unavailable';

			return null;
		}

		return $answer['body'];
	}
}
