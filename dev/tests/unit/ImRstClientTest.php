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
 * \file    dev/tests/unit/ImRstClientTest.php
 * \brief   Unit tests of ImRstClient without network nor database (TODO.md, E3).
 */

use PHPUnit\Framework\TestCase;

/**
 * Client of i-REST: version of the module, versions of the API, mode, filtering of a contract.
 */
class ImRstClientTest extends TestCase
{
	/**
	 * Clears the constants a test has set.
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		$conf->global = new stdClass();
	}

	/**
	 * The version sent to i-REST is the one of the module descriptor.
	 *
	 * @return void
	 */
	public function testModuleVersionIsTheOneOfTheDescriptor()
	{
		$this->assertMatchesRegularExpression('/\$this->version = \''.preg_quote(ImRstClient::MODULE_VERSION, '/').'\';/', im_rst_test_source('core/modules/modIrest.class.php'));
	}

	/**
	 * The module speaks the version 1 of the API of i-REST (irest-dolibarr:SPEC-0002, Q9).
	 *
	 * @return void
	 */
	public function testSupportedApiVersions()
	{
		$this->assertSame(array(1), ImRstClient::SUPPORTED_API_VERSIONS);
	}

	/**
	 * The mode is read by default, push only when the constant says so, read for any other value.
	 *
	 * @return void
	 */
	public function testModeOfTheSetup()
	{
		global $conf;

		$this->assertSame(ImRstClient::MODE_READ, (new ImRstClient())->mode());
		$conf->global->IM_RST_MODE = 'push';
		$this->assertSame(ImRstClient::MODE_PUSH, (new ImRstClient())->mode());
		$conf->global->IM_RST_MODE = 'other';
		$this->assertSame(ImRstClient::MODE_READ, (new ImRstClient())->mode());
	}

	/**
	 * An unknown mode is refused before anything is written.
	 *
	 * @return void
	 */
	public function testSaveModeRefusesAnUnknownMode()
	{
		$this->assertSame(-1, ImRstClient::saveMode(null, 'other'));
	}

	/**
	 * Without a key in the setup, the client says so, and a call fails as "not configured" without any network.
	 *
	 * @return void
	 */
	public function testNotConfigured()
	{
		$client = new ImRstClient();
		$this->assertFalse($client->hasKey());
		$this->assertNull($client->prerequisites());
		$this->assertSame('not_configured', $client->error);
	}

	/**
	 * In mode "read", a call goes by the sending of the façade, with the key of this Dolibarr and the version of the
	 * module, never by getURLContent(), which writes the key and the address in the log of Dolibarr.
	 *
	 * @return void
	 */
	public function testACallGoesByTheSendingOfTheFacade()
	{
		global $conf;

		$conf->global->IM_RST_API_URL = 'https://irest.test/';
		$conf->global->IM_RST_API_KEY = 'key-of-dolibarr';
		$sent = array();
		$client = new ImRstClient(function ($url, $key, $method, $path, $query, $body, $headers, $timeout) use (&$sent) {
			$sent[] = array('url' => $url, 'key' => $key, 'method' => $method, 'path' => $path, 'query' => $query, 'body' => $body, 'headers' => $headers, 'timeout' => $timeout);

			return array('http_code' => 200, 'body' => $path === '/api/v1/status' ? array('api' => 1) : array('services' => array()), 'duration' => 1);
		});

		$this->assertSame(array('api' => 1), $client->status());
		$this->assertSame(array('url' => 'https://irest.test', 'key' => 'key-of-dolibarr', 'method' => 'GET', 'path' => '/api/v1/status', 'query' => array(), 'body' => null, 'headers' => array('X-Irest-Client: irest-dolibarr/'.ImRstClient::MODULE_VERSION), 'timeout' => ImRstClient::DEFAULT_TIMEOUT), $sent[0]);
		$this->assertTrue($client->requestService(array('service' => 'product_sheets')));
		$this->assertSame('POST', $sent[1]['method']);
		$this->assertSame(array('service' => 'product_sheets'), $sent[1]['body']);

		$source = (string) file_get_contents(IM_RST_TEST_ROOT.'/class/imrstclient.class.php');
		$this->assertDoesNotMatchRegularExpression('/getURLContent\s*\(\s*[^)\s]|geturl\.lib/', $source);
	}

	/**
	 * Without an answer of i-REST, the client fails as "unavailable".
	 *
	 * @return void
	 */
	public function testNoAnswerIsUnavailable()
	{
		global $conf;

		$conf->global->IM_RST_API_URL = 'https://irest.test';
		$conf->global->IM_RST_API_KEY = 'key-of-dolibarr';
		$client = new ImRstClient(function () {
			return array('http_code' => 0, 'body' => null, 'duration' => 1);
		});

		$this->assertNull($client->status());
		$this->assertSame('unavailable', $client->error);
	}

	/**
	 * The banks of hours of one contract keep only its banks and the tickets taken from them.
	 *
	 * @return void
	 */
	public function testKeepContract()
	{
		$answer = array('customers' => array(array(
			'banks' => array(
				array('key' => 'b1', 'contract' => array('id' => '10')),
				array('key' => 'b2', 'contract' => array('id' => '11')),
			),
			'tickets' => array(array('id' => 1, 'bank' => 'b1'), array('id' => 2, 'bank' => 'b2'), array('id' => 3)),
		)));
		$method = new ReflectionMethod('ImRstClient', 'keepContract');
		$kept = $method->invoke(null, $answer, '10');

		$this->assertSame(array('b1'), array_column($kept['customers'][0]['banks'], 'key'));
		$this->assertSame(array(1), array_column($kept['customers'][0]['tickets'], 'id'));
	}

	/**
	 * A failure of i-REST is shown with the key of its message, and an unknown one as an invalid answer.
	 *
	 * @return void
	 */
	public function testErrorMessage()
	{
		$client = new ImRstClient();
		$client->error = 'unauthorized';
		$this->assertSame('IM_RST_ErrorUnauthorized', $client->errorMessage(new ImRstTestLangs()));
		$client->error = 'something_else';
		$this->assertSame('IM_RST_ErrorInvalidResponse', $client->errorMessage(new ImRstTestLangs()));
	}
}
