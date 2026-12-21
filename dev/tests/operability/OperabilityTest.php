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
 * \file    dev/tests/operability/OperabilityTest.php
 * \brief   Anti-drift test of operability (socle:STD-0004, E8; TODO.md, E8).
 *
 * Every state shown to a user must also be readable without a browser: by the console (JSON output of
 * scripts/irest_install.php) or in the Dolibarr log. These tests read the sources and fail when a screen gains a state
 * that the console or the log does not give.
 */

use PHPUnit\Framework\TestCase;

/**
 * States of the installation and failures of i-REST: screen, console and log in step.
 */
class OperabilityTest extends TestCase
{
	/**
	 * Statuses that ImRstInstaller::states() can give, read in the source of states() and elementState(): the words
	 * given by a condition, an assignment or a return, never the codes of the elements.
	 *
	 * @return array<int,string>
	 */
	private function installerStatuses()
	{
		$source = im_rst_test_source('class/imrstinstaller.class.php');
		$statuses = array();
		foreach (array('states', 'elementState') as $name) {
			$this->assertSame(1, preg_match('/function '.$name.'\(.*?\n\t}\n/s', $source, $method), $name.'() not found');
			preg_match_all("/(?:\\? |: |= |return )'([a-z]+)'/", $method[0], $matches);
			$statuses = array_merge($statuses, $matches[1]);
		}

		return array_values(array_unique($statuses));
	}

	/**
	 * Each status of the installation has a badge on the screen, and the console gives every state with its status.
	 *
	 * @return void
	 */
	public function testInstallationStatesOnScreenAndConsole()
	{
		$statuses = $this->installerStatuses();
		foreach (array('present', 'missing', 'foreign', 'togenerate') as $expected) {
			$this->assertContains($expected, $statuses, 'status not found in ImRstInstaller');
		}
		$screen = im_rst_test_source('admin/install.php');
		$this->assertSame(1, preg_match('/\$badges = array\((.*?)\);/s', $screen, $badges), 'badges of admin/install.php not found');
		preg_match_all("/'([a-z]+)' => array\(/", $badges[1], $shown);
		foreach ($statuses as $status) {
			$this->assertContains($status, $shown[1], 'status "'.$status.'" has no badge in admin/install.php');
		}
		foreach ($shown[1] as $status) {
			$this->assertContains($status, $statuses, 'badge "'.$status.'" of admin/install.php is never given by ImRstInstaller');
		}

		$console = im_rst_test_source('scripts/irest_install.php');
		$this->assertStringContainsString("\$output['states'][\$state['code']] = \$state['status'];", $console, 'the console no longer gives each state');
		$this->assertStringContainsString('$installer->states($langs)', $console, 'the console no longer reads the states of the screen');
		$this->assertStringContainsString('$installer->states($langs)', $screen, 'the screen no longer reads ImRstInstaller::states()');
	}

	/**
	 * The console gives the mode and the last data written by i-REST, as the setup page shows them.
	 *
	 * @return void
	 */
	public function testModeAndLastPushInTheConsole()
	{
		$console = im_rst_test_source('scripts/irest_install.php');
		foreach (array('entity', 'mode', 'last_push', 'states', 'errors') as $key) {
			$this->assertMatchesRegularExpression("/\\\$output(\\['".$key."'\\]| = array\\('".$key."')/", $console, 'key "'.$key.'" missing from the output');
		}
	}

	/**
	 * Every failure of i-REST has its message, and the message is written to the log when it is shown.
	 *
	 * @return void
	 */
	public function testFailuresOfIrestHaveAMessageAndALogLine()
	{
		$source = im_rst_test_source('class/imrstclient.class.php');
		preg_match_all('/\$this->error = ([^;]+);/', $source, $assignments);
		$codes = array_merge(ImRstClient::AFFAIR_ERRORS, ImRstClient::SERVICE_ERRORS);
		foreach ($assignments[1] as $value) {
			// Codes written as literals, not the indexes of an answer such as $answer['error']
			preg_match_all("/(?<!\\[)'([a-z_]+)'/", $value, $literals);
			$codes = array_merge($codes, $literals[1]);
		}
		$codes = array_values(array_diff(array_unique($codes), array('invalid_response')));
		$this->assertNotEmpty($codes);

		$client = new ImRstClient();
		$english = im_rst_test_lang_keys('en_US');
		foreach ($codes as $code) {
			$client->error = $code;
			$key = $client->errorMessage(new ImRstTestLangs());
			$this->assertNotSame('IM_RST_ErrorInvalidResponse', $key, 'failure "'.$code.'" has no message of its own');
			$this->assertContains($key, $english, 'message of "'.$code.'" not translated');
		}
		$this->assertContains('IM_RST_ErrorInvalidResponse', $english);

		$this->assertSame(1, preg_match('/function errorMessage\(.*?\n\t}\n/s', $source, $method), 'errorMessage() not found');
		$calls = array();
		foreach (token_get_all('<?php '.$method[0]) as $token) {
			// Code only: a call left in a comment does not count
			if (is_array($token) && $token[0] === T_STRING) {
				$calls[] = $token[1];
			}
		}
		$this->assertContains('dol_syslog', $calls, 'errorMessage() no longer writes the failure to the log');
	}

	/**
	 * Each state of a service that i-REST or the module gives has a badge, translated, and the console gives it too.
	 *
	 * @return void
	 */
	public function testStatesOfTheServices()
	{
		$this->assertSame(1, preg_match('/function im_rst_service_badge\(.*?\n}\n/s', im_rst_test_source('lib/irest.lib.php'), $function));
		preg_match_all("/'([a-z_]+)' => array\('(IM_RST_[A-Za-z]+)'/", $function[0], $badges);
		$states = array_merge(ImRstServices::REQUESTABLE, array('requested', 'to_activate', 'in_service', ImRstServices::STATE_SENT, ImRstServices::STATE_UNKNOWN));
		sort($states);
		$shown = $badges[1];
		sort($shown);
		$this->assertSame($states, $shown);
		$this->assertSame(array(), array_diff($badges[2], im_rst_test_lang_keys('en_US')));
		$this->assertStringContainsString("\$output['services'][\$row['code']] = \$row['state'];", im_rst_test_source('scripts/irest_install.php'));
	}
}
