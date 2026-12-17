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
 * \file    dev/tests/unit/ImRstInstallerTest.php
 * \brief   Unit tests of ImRstInstaller without database (TODO.md, E3).
 */

use PHPUnit\Framework\TestCase;

/**
 * Installation of i-REST: manifest, state of an element, rights expected.
 */
class ImRstInstallerTest extends TestCase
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
	 * Manifest of the repository, as install/manifest.json.
	 *
	 * @return array<string,mixed>
	 */
	private function manifest()
	{
		$manifest = json_decode(im_rst_test_source('install/manifest.json'), true);
		$this->assertIsArray($manifest);

		return $manifest;
	}

	/**
	 * The manifest has the schema the installer reads, the names of the group and user, and well formed rights.
	 *
	 * @return void
	 */
	public function testManifest()
	{
		$manifest = $this->manifest();
		$this->assertSame(ImRstInstaller::MANIFEST_SCHEMA, $manifest['schema']);
		$this->assertSame('dolibarr', $manifest['application']);
		$this->assertNotEmpty($manifest['names']['group']);
		$this->assertNotEmpty($manifest['names']['user']);
		$this->assertNotEmpty($manifest['rights']);
		$keys = array();
		foreach ($manifest['rights'] as $right) {
			$this->assertMatchesRegularExpression('/^[a-z_]+(\.[a-z_]+){1,2}$/', $right['key']);
			$this->assertIsInt($right['bits']);
			$this->assertIsBool($right['write']);
			$keys[] = $right['key'];
		}
		$this->assertSame(count($keys), count(array_unique($keys)), 'a right is declared twice');
	}

	/**
	 * An element is present when the module keeps its id, foreign when only one of the same name exists.
	 *
	 * @return void
	 */
	public function testElementState()
	{
		$installer = new ImRstInstaller(null);
		$method = new ReflectionMethod('ImRstInstaller', 'elementState');
		$this->assertSame('present', $method->invoke($installer, 5, 5));
		$this->assertSame('present', $method->invoke($installer, 5, 0));
		$this->assertSame('foreign', $method->invoke($installer, 0, 7));
		$this->assertSame('missing', $method->invoke($installer, 0, 0));
	}

	/**
	 * An installation limited to reading expects the read rights only.
	 *
	 * @return void
	 */
	public function testExpectedRights()
	{
		global $conf;

		$manifest = $this->manifest();
		$installer = new ImRstInstaller(null);
		$method = new ReflectionMethod('ImRstInstaller', 'expectedRights');
		$this->assertCount(count($manifest['rights']), $method->invoke($installer, $manifest));
		$conf->global->{ImRstInstaller::CONST_READ_ONLY} = 1;
		$readOnly = $method->invoke($installer, $manifest);
		$this->assertNotEmpty($readOnly);
		foreach ($readOnly as $right) {
			$this->assertFalse($right['write'], $right['key']);
		}
	}

	/**
	 * The module creates its base only on a Dolibarr not yet set up for i-REST.
	 *
	 * @return void
	 */
	public function testMayInstallAutomatically()
	{
		global $conf;

		$installer = new ImRstInstaller(null);
		$this->assertFalse($installer->isManaged());
		$this->assertTrue($installer->mayInstallAutomatically());
		$conf->global->IM_RST_API_URL = 'https://irest.example';
		$this->assertFalse($installer->mayInstallAutomatically());
		$conf->global->{ImRstInstaller::CONST_GROUP} = 3;
		$this->assertTrue($installer->isManaged());
	}
}
