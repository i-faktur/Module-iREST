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
 * \file    core/modules/modIrest.class.php
 * \ingroup irest
 * \brief   Descriptor of the module i-REST, companion of the i-REST application.
 */

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Descriptor of the module i-REST, number 407006, prefix IM_RST: tab "Banks of hours" of the third
 * parties and contracts, filled from the API of i-REST (mode "read") or from the documents i-REST writes through the
 * API of the module (mode "push"), and preparation of Dolibarr for the workflows of i-REST. The module computes
 * nothing: what it shows and what it creates comes from i-REST.
 */
class modIrest extends DolibarrModules
{
	/**
	 * Declares the module.
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		$this->numero = 407006;
		$this->rights_class = 'irest';
		$this->family = 'I-Motion';
		$this->module_position = '90';
		$this->name = 'iRest';
		$this->description = 'IM_RST_ModuleDescription';
		$this->descriptionlong = 'IM_RST_ModuleDescription';
		$this->editor_name = 'I-Motion SARL';
		$this->editor_url = 'https://www.i-motion.fr';
		$this->version = '1.4.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'fa-hourglass-half';

		$this->module_parts = array(
			'triggers' => 0,
			'login' => 0,
			'substitutions' => 0,
			'menus' => 0,
			'theme' => 0,
			'tpl' => 0,
			'barcode' => 0,
			'models' => 0,
			'printing' => 0,
			'css' => array(),
			'js' => array(),
			'hooks' => array(),
			'moduleforexternal' => 0,
			// Registers the module with i-Context (i-context:RFC-0001, P1; local:STD-0003, D15): its component and its
			// relations are read in knowledge/screens.json; passive, no dependency either way
			'icontext' => array('contract' => 1, 'source' => 'imweb'),
			// Data set offered to the module iDemo, which reads MAIN_MODULE_IREST_IMDEMO (iDemo:SPEC-0001, M8): no object,
			// the sandbox of the connections this module relays (irest:ADR-0014, point 12); no dependency either way
			'imdemo' => '/irest/class/imrstdemo.class.php',
			// Services of i-REST this module uses, shown on its page "Services" (irest:RFC-0006, P1): any module declares
			// its own the same way, passive, no dependency either way
			'irest' => array('contract' => 1, 'services' => array('ticket_billing', 'entity_sync', 'quote_projects', 'public_registers')),
		);

		$this->dirs = array();
		$this->config_page_url = array('setup.php@irest');

		$this->hidden = false;
		$this->depends = array('modSociete', 'modContrat', 'modApi');
		$this->requiredby = array();
		$this->conflictwith = array();

		$this->langfiles = array('irest@irest');
		$this->phpmin = array(8, 1);
		$this->need_dolibarr_version = array(23, 0);
		$this->need_javascript_ajax = 0;

		// Configuration (setup page): address of i-REST, key of its API (encrypted), time-out
		$this->const = array();

		// Tab "Banks of hours" of the third parties and contracts, for the users allowed to see them
		$this->tabs = array(
			array('data' => 'thirdparty:+irest:IM_RST_HoursBanks:irest@irest:$user->hasRight("irest", "hoursbank", "read"):/irest/hoursbanks.php?socid=__ID__'),
			array('data' => 'contract:+irest:IM_RST_HoursBanks:irest@irest:$user->hasRight("irest", "hoursbank", "read"):/irest/hoursbanks.php?id=__ID__'),
			// Tab "Affair" of the quoted services (irest:SPEC-0013), seen by whoever reads the document
			array('data' => 'propal:+irest_affair:IM_RST_Affair:irest@irest:$user->hasRight("propal", "lire"):/irest/affair.php?element=propal&id=__ID__'),
			array('data' => 'order:+irest_affair:IM_RST_Affair:irest@irest:$user->hasRight("commande", "lire"):/irest/affair.php?element=commande&id=__ID__'),
			array('data' => 'invoice:+irest_affair:IM_RST_Affair:irest@irest:$user->hasRight("facture", "lire"):/irest/affair.php?element=facture&id=__ID__'),
		);

		$this->dictionaries = array();
		$this->boxes = array();
		// Does nothing until the administrator has filled the dictionary, and only in the entity that filled it
		$this->cronjobs = array(
			0 => array(
				'label' => 'IM_RST_RegisterJob',
				'jobtype' => 'method',
				'class' => '/irest/class/imrstregisters.class.php',
				'objectname' => 'ImRstRegisters',
				'method' => 'refresh',
				'parameters' => '',
				'comment' => 'IM_RST_RegisterJobComment',
				'frequency' => 1,
				'unitfrequency' => 3600 * 24 * 7,
				'priority' => 60,
				'status' => 1,
				'test' => 'isModEnabled("irest")',
			),
		);

		$this->rights = array();
		$r = 0;
		$this->rights[$r][0] = $this->numero.sprintf('%02d', 1);
		$this->rights[$r][1] = 'IM_RST_RightReadHoursBanks';
		$this->rights[$r][4] = 'hoursbank';
		$this->rights[$r][5] = 'read';
		$r++;
		$this->rights[$r][0] = $this->numero.sprintf('%02d', 2);
		$this->rights[$r][1] = 'IM_RST_RightReadAllHoursBanks';
		$this->rights[$r][4] = 'hoursbank';
		$this->rights[$r][5] = 'readall';
		$r++;
		// Mode "push": given to the API user of i-REST only, which writes the documents (class/api_irest.class.php)
		$this->rights[$r][0] = $this->numero.sprintf('%02d', 3);
		$this->rights[$r][1] = 'IM_RST_RightWriteDocuments';
		$this->rights[$r][4] = 'document';
		$this->rights[$r][5] = 'write';
		$r++;
		$this->rights[$r][0] = $this->numero.sprintf('%02d', 4);
		$this->rights[$r][1] = 'IM_RST_RightDecideOverruns';
		$this->rights[$r][4] = 'affair';
		$this->rights[$r][5] = 'decide';
		$r++;

		// Entry "Banks of hours" of the menu of the third parties: banks of hours of all the customers
		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=companies',
			'type' => 'left',
			'titre' => 'IM_RST_HoursBanks',
			'prefix' => img_picto('', $this->picto, 'class="paddingright pictofixedwidth"'),
			'mainmenu' => 'companies',
			'leftmenu' => 'irest_hoursbanks',
			'url' => '/irest/overview.php',
			'langs' => 'irest@irest',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("irest")',
			'perms' => '$user->hasRight("irest", "hoursbank", "readall")',
			'target' => '',
			'user' => 0,
		);
	}

	/**
	 * Enables the module: table of the documents of the mode "push" (sql/), rights and constants, then the base of
	 * the installation of i-REST (class/imrstinstaller.class.php). A failure of that base never blocks the activation:
	 * the tab "Installation" shows what is missing.
	 *
	 * @param  string $options Options when enabling module ('', 'noboxes')
	 * @return int             1 if OK, <= 0 if KO
	 */
	public function init($options = '')
	{
		$result = $this->_load_tables('/irest/sql/');
		// _load_tables() answers 0 when a table could not be created
		if ($result <= 0) {
			return -1;
		}

		// Not $this->remove(): enabling the module must not disable the API user
		$this->_remove(array(), $options);

		$result = $this->_init(array(), $options);
		if ($result > 0) {
			$this->installBase();
		}

		return $result;
	}

	/**
	 * Disables the module (the configuration is kept) and its API user; nothing is deleted. The reload of the modules
	 * by a migration of Dolibarr (option "noboxes") leaves the API user as it is.
	 *
	 * @param  string $options Options when disabling module ('', 'noboxes')
	 * @return int             1 if OK, <= 0 if KO
	 */
	public function remove($options = '')
	{
		if ($options !== 'noboxes') {
			try {
				dol_include_once('/irest/class/imrstinstaller.class.php');
				(new ImRstInstaller($this->db))->disableUser();
			} catch (\Throwable $exception) {
				dol_syslog('modIrest::remove '.$exception->getMessage(), LOG_ERR);
			}
		}

		return $this->_remove(array(), $options);
	}

	/**
	 * Creates or completes the base of the installation, on a Dolibarr not yet configured for i-REST. The modules the
	 * module depends on are enabled first, since their rights must exist to be given.
	 *
	 * @return void
	 */
	private function installBase()
	{
		try {
			require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
			dol_include_once('/irest/class/imrstinstaller.class.php');
			$installer = new ImRstInstaller($this->db);
			$installer->enableUser();
			if (!$installer->mayInstallAutomatically()) {
				return;
			}
			foreach ($this->depends as $module) {
				activateModule($module);
			}
			if (!$installer->install((bool) getDolGlobalInt(ImRstInstaller::CONST_READ_ONLY))) {
				dol_syslog('modIrest::installBase '.implode(', ', $installer->errors), LOG_WARNING);
			}
		} catch (\Throwable $exception) {
			dol_syslog('modIrest::installBase '.$exception->getMessage(), LOG_ERR);
		}
	}
}
