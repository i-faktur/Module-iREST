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
 * \file    class/imrstaffairs.class.php
 * \ingroup irest
 * \brief   Affairs of the quoted services in mode "push": the documents written by i-REST and the decisions written here.
 */

/**
 * Reading and writing of the affairs of the quoted services in mode "push" (irest:ADR-0011, irest-dolibarr:SPEC-0005),
 * without database: the client reads and writes the documents, this class only works on their content.
 *
 * i-REST writes "affairs-<third party>": {"version": 1, "affairs": [answer of GET quote-projects/affair, ...],
 * "projects": [{"id", "name"}] or null with "projects_error", "decisions": outcome of the last reading of the decisions
 * or null}. The outcome is {"hash": sha256 of the document of the decisions read, "read_at", "error": null or
 * "invalid_document", "affairs": [{"affair", "state": "applied" or "refused", "error"}]}.
 *
 * The module writes "affair-decisions-<third party>": {"version": 1, "affairs": [{"affair": id, "lines": [{"line": id,
 * "hours": "1.5" or null, "all": false}], "user": {"id", "login"}, "decided_at": ISO 8601}]}: for each open affair, the
 * last decision of each line, in absolute value. i-REST reads it again each time its fingerprint changes, and applies
 * every affair of it; an affair is thus dropped from it as soon as the document of the affairs shows it billed (or no
 * longer has it), so that i-REST does not refuse it at each later decision.
 */
class ImRstAffairs
{
	/** Version of the document of the decisions, as i-REST reads it. */
	const DECISIONS_VERSION = 1;

	/** State of an affair whose invoice is validated. */
	const STATE_BILLED = 'billed';

	/** State, in the outcome of a reading, of an affair whose decisions i-REST refused. */
	const REFUSED = 'refused';

	/**
	 * Affair of a commercial document in the document of the affairs of its third party: by the type and the id of the
	 * proposal or the order among the documents of the affair, by the invoice of the affair for an invoice.
	 *
	 * @param  array<string,mixed> $affairs    Document of the affairs of the third party
	 * @param  string              $type       proposal, order or invoice
	 * @param  int                 $documentId Id of the document
	 * @return array<string,mixed>|null        Affair as GET quote-projects/affair answers it, null if none
	 */
	public static function find($affairs, $type, $documentId)
	{
		$id = (string) ((int) $documentId);
		foreach ((array) ($affairs['affairs'] ?? array()) as $answer) {
			$affair = (array) ($answer['affair'] ?? array());
			if ($type === 'invoice') {
				if ((string) ($affair['invoice'] ?? '') === $id) {
					return (array) $answer;
				}
				continue;
			}
			foreach ((array) ($affair['documents'] ?? array()) as $document) {
				if (($document['type'] ?? '') === $type && (string) ($document['id'] ?? '') === $id) {
					return (array) $answer;
				}
			}
		}

		return null;
	}

	/**
	 * Affair of the document of the affairs by its id in i-REST.
	 *
	 * @param  array<string,mixed> $affairs  Document of the affairs of the third party
	 * @param  int                 $affairId Id of the affair in i-REST
	 * @return array<string,mixed>|null      Affair, null if none
	 */
	public static function byId($affairs, $affairId)
	{
		foreach ((array) ($affairs['affairs'] ?? array()) as $answer) {
			if ((int) ($answer['affair']['id'] ?? 0) === (int) $affairId) {
				return (array) $answer;
			}
		}

		return null;
	}

	/**
	 * What became of the decisions written here on one affair: still waiting for i-REST (the fingerprint of the
	 * document of the decisions differs from the one i-REST last read), or refused by i-REST at its last reading.
	 *
	 * @param  array<string,mixed> $affairs   Document of the affairs of the third party
	 * @param  string|null         $decisions Text of the document of the decisions, null when none was written
	 * @param  int                 $affairId  Id of the affair in i-REST
	 * @return array{pending:array<int,array{hours:string|null,all:bool}>|null,refused:string|null} Lines waiting, by
	 *                                         id of line (null when nothing waits), and code of the refusal
	 */
	public static function outcome($affairs, $decisions, $affairId)
	{
		$outcome = array('pending' => null, 'refused' => null);
		if ($decisions === null) {
			return $outcome;
		}
		$read = is_array($affairs['decisions'] ?? null) ? $affairs['decisions'] : null;
		if ($read === null || (string) ($read['hash'] ?? '') !== hash('sha256', $decisions)) {
			$document = json_decode($decisions, true);
			foreach (is_array($document) ? (array) ($document['affairs'] ?? array()) : array() as $entry) {
				if ((int) ($entry['affair'] ?? 0) !== (int) $affairId) {
					continue;
				}
				$outcome['pending'] = array();
				foreach ((array) ($entry['lines'] ?? array()) as $line) {
					$outcome['pending'][(int) $line['line']] = array('hours' => isset($line['hours']) ? (string) $line['hours'] : null, 'all' => !empty($line['all']));
				}
			}

			return $outcome;
		}
		if (!empty($read['error'])) {
			$outcome['refused'] = (string) $read['error'];
			return $outcome;
		}
		foreach ((array) ($read['affairs'] ?? array()) as $entry) {
			if ((int) ($entry['affair'] ?? 0) === (int) $affairId && ($entry['state'] ?? '') === self::REFUSED) {
				$outcome['refused'] = (string) ($entry['error'] ?? '');
			}
		}

		return $outcome;
	}

	/**
	 * Document of the decisions with the decisions on one affair merged in: each line decided takes its new value, the
	 * other lines of the affair keep theirs, and the affairs billed or no longer in the document of the affairs are
	 * dropped.
	 *
	 * @param  array<string,mixed>                                   $decisions Document of the decisions, empty if none
	 * @param  array<string,mixed>                                   $affairs   Document of the affairs of the third party
	 * @param  int                                                   $affairId  Id of the affair decided
	 * @param  array<int,array{line:int,hours:string|null,all:bool}> $lines     Decisions on its lines
	 * @param  int                                                   $userId    Id of the user who decides
	 * @param  string                                                $login     Login of the user who decides
	 * @param  string                                                $decidedAt Date of the decision, ISO 8601
	 * @return array<string,mixed>                                              Document of the decisions to write
	 */
	public static function merge($decisions, $affairs, $affairId, $lines, $userId, $login, $decidedAt)
	{
		$open = array();
		foreach ((array) ($affairs['affairs'] ?? array()) as $answer) {
			if (($answer['affair']['state'] ?? '') !== self::STATE_BILLED) {
				$open[(int) ($answer['affair']['id'] ?? 0)] = true;
			}
		}
		$entries = array();
		$previous = array();
		foreach ((array) ($decisions['affairs'] ?? array()) as $entry) {
			$id = (int) ($entry['affair'] ?? 0);
			if ($id === (int) $affairId) {
				$previous = (array) ($entry['lines'] ?? array());
			} elseif (isset($open[$id])) {
				$entries[] = $entry;
			}
		}
		$byLine = array();
		foreach (array_merge($previous, $lines) as $line) {
			$byLine[(int) $line['line']] = array('line' => (int) $line['line'], 'hours' => isset($line['hours']) ? (string) $line['hours'] : null, 'all' => !empty($line['all']));
		}
		$entries[] = array('affair' => (int) $affairId, 'lines' => array_values($byLine), 'user' => array('id' => (int) $userId, 'login' => (string) $login), 'decided_at' => (string) $decidedAt);

		return array('version' => self::DECISIONS_VERSION, 'affairs' => $entries);
	}
}
