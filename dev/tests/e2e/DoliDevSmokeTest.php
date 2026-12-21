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
 * \file    dev/tests/e2e/DoliDevSmokeTest.php
 * \brief   Smoke run of the module deployed in a test Dolibarr, DoliDev by default (TODO.md, E4).
 *
 * Address: environment variable IM_RST_E2E_URL (default http://dolidev.i-motion.syno). Never a production instance
 * (local:STD-0002, G7). Without key, the run checks that the pages and the API of the module are deployed. With the
 * variable IM_RST_E2E_KEY_FILE, path of a file outside the repository that holds the API key of a user with the right
 * "Write the data sent by i-REST", it also writes, reads and deletes a document of test (key e2e-smoke).
 */

use PHPUnit\Framework\TestCase;

/**
 * Pages and API of the module, seen from outside as i-REST sees them.
 */
class DoliDevSmokeTest extends TestCase
{
	/**
	 * Key of the document written by the run with a key.
	 */
	const DOCUMENT_KEY = 'e2e-smoke';

	/**
	 * Address of the Dolibarr under test, without the final slash.
	 *
	 * @return string
	 */
	private function baseUrl()
	{
		$url = rtrim(getenv('IM_RST_E2E_URL') ?: 'http://dolidev.i-motion.syno', '/');
		// The production instances of I-Motion are refused, whatever the variable says (local:STD-0002, G7)
		$host = strtolower((string) parse_url($url, PHP_URL_HOST));
		if (preg_match('/(^|\.)i-motion\.(fr|cloud)$/', $host)) {
			$this->fail('Production instance refused: '.$host);
		}

		return $url;
	}

	/**
	 * One HTTP call to the Dolibarr under test.
	 *
	 * @param  string      $method  GET, PUT or DELETE
	 * @param  string      $path    Path after the address
	 * @param  string|null $apiKey  API key sent in the header DOLAPIKEY
	 * @param  string|null $body    Body (JSON)
	 * @return array{code:int,body:string}
	 */
	private function request($method, $path, $apiKey = null, $body = null)
	{
		$headers = array('Accept: application/json');
		if ($apiKey !== null) {
			$headers[] = 'DOLAPIKEY: '.$apiKey;
		}
		if ($body !== null) {
			$headers[] = 'Content-Type: application/json';
		}
		$curl = curl_init($this->baseUrl().$path);
		curl_setopt_array($curl, array(
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => $headers,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
		));
		if ($body !== null) {
			curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
		}
		$answer = curl_exec($curl);
		$code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$error = curl_error($curl);
		$this->assertNotFalse($answer, 'no answer from '.$this->baseUrl().': '.$error);

		return array('code' => $code, 'body' => (string) $answer);
	}

	/**
	 * The pages of the module are deployed (a missing page answers 404).
	 *
	 * @return void
	 */
	public function testPagesAreDeployed()
	{
		foreach (array('admin/setup.php', 'admin/install.php', 'admin/prerequisites.php', 'admin/services.php', 'hoursbanks.php', 'overview.php', 'affair.php') as $page) {
			$this->assertSame(200, $this->request('GET', '/custom/irest/'.$page)['code'], $page);
		}
	}

	/**
	 * The API of the module is registered: without key it answers 401; a module without API answers 501.
	 *
	 * @return void
	 */
	public function testApiIsRegisteredAndProtected()
	{
		$this->assertSame(401, $this->request('GET', '/api/index.php/irest/documents/status')['code']);
		$this->assertSame(401, $this->request('GET', '/api/index.php/irest/documents/status', 'invalid-e2e-key')['code']);
	}

	/**
	 * With a key, a document written through the API is read back, then deleted.
	 *
	 * @return void
	 */
	public function testDocumentRoundTrip()
	{
		$file = getenv('IM_RST_E2E_KEY_FILE');
		if (!$file) {
			$this->markTestSkipped('IM_RST_E2E_KEY_FILE not set: run without key');
		}
		$this->assertFileIsReadable($file);
		$key = trim((string) file_get_contents($file));
		$path = '/api/index.php/irest/documents/'.self::DOCUMENT_KEY;
		$content = json_encode(array('smoke' => gmdate('c')));

		$written = $this->request('PUT', $path, $key, (string) json_encode(array('content' => $content)));
		$this->assertContains($written['code'], array(200, 201), 'PUT answered '.$written['code']);
		try {
			$read = $this->request('GET', $path, $key);
			$this->assertSame(200, $read['code']);
			$this->assertStringContainsString('smoke', $read['body']);
		} finally {
			// Deleted even when the reading fails, so that no document of test stays in the Dolibarr
			$deleted = $this->request('DELETE', $path, $key);
		}
		$this->assertContains($deleted['code'], array(200, 204), 'DELETE answered '.$deleted['code']);
	}
}
