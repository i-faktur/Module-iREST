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
 * \file    admin/services.php
 * \ingroup irest
 * \brief   Services of i-REST used by the modules of this Dolibarr: state, request.
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/irest/lib/irest.lib.php');
dol_include_once('/irest/class/imrstclient.class.php');
dol_include_once('/irest/class/imrstdocument.class.php');
dol_include_once('/irest/class/imrstservices.class.php');
dol_include_once('/irest/class/imrstexchange.class.php');
dol_include_once('/irest/class/imrstimport.class.php');
dol_include_once('/irest/class/imrstkeyring.class.php');
dol_include_once('/irest/class/imrstsms.class.php');
dol_include_once('/irest/class/imrstregisters.class.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('admin', 'dict', 'irest@irest'));

if (!$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$client = new ImRstClient();
$services = new ImRstServices($db, $client);

// The actions change data: posted form of this page only, whatever the CSRF level of the instance
if (in_array($action, array('request', 'assign', 'import', 'register_fill', 'register_release', 'register_use'), true) && ($_SERVER['REQUEST_METHOD'] !== 'POST' || GETPOST('token', 'alpha') === '' || GETPOST('token', 'alpha') !== currentToken())) {
	accessforbidden($langs->trans('ErrorBadValueForParameter', 'token', 'action'));
}


/*
 * Actions
 */

if ($action == 'request') {
	if ($services->request(GETPOST('service', 'aZ09'), $user)) {
		setEventMessages($langs->trans($client->mode() === ImRstClient::MODE_PUSH ? 'IM_RST_ServiceRequestedPush' : 'IM_RST_ServiceRequested'), null, 'mesgs');
	} else {
		setEventMessages($client->errorMessage($langs), null, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

// Assignment of a service to the modules that declare it (irest:ADR-0014, point 13)
if ($action == 'assign') {
	$modules = array_values(array_filter((array) GETPOST('modules', 'array'), function ($module) {
		return preg_match('/^[a-z][a-z0-9_]{0,31}$/', (string) $module) === 1;
	}));
	if (ImRstServices::assign($db, GETPOST('service', 'aZ09'), $modules) > 0) {
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	} else {
		setEventMessages($langs->trans('IM_RST_ErrorAssignment'), null, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

// Import of the settings of iAvance and i-Catalog into the keyring (irest:ADR-0014, point 8): nothing is removed
if ($action == 'import') {
	$import = new ImRstImport($db, new ImRstExchange($db));
	$import->run($import->entitiesFor($user));
	setEventMessages($langs->trans('IM_RST_ImportDone'), null, 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

// Public register that fills the dictionary of the postal codes (irest:ADR-0015, point 11)
if (in_array($action, array('register_fill', 'register_release', 'register_use'), true)) {
	$registers = new ImRstRegisters($db);
	$message = $langs->trans('SetupSaved');
	if ($action == 'register_fill') {
		$done = $registers->fill(true);
		$message = $done === null ? '' : $langs->trans('IM_RST_RegisterFilled', (string) $done['added'], (string) $done['corrected'], (string) $done['ended']);
	} elseif ($action == 'register_release') {
		$message = $registers->release() ? $message : '';
	} else {
		$message = $registers->useDictionary(GETPOSTINT('use') === 1) ? $message : '';
	}
	if ($message === '') {
		setEventMessages(im_rst_register_error($registers->error, $langs), null, 'errors');
	} else {
		setEventMessages($message, null, 'mesgs');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}


/*
 * View
 */

$rows = $services->overview($langs->defaultlang);
$error = $client->error;
$ignored = ImRstServices::declarations()['ignored'];
// Offer of i-REST in contract 2, read by the point of exchange in both modes when its address and key are set
$exchange = new ImRstExchange($db);
$offer = $exchange->readOffer();
$operating = false;
foreach ((array) ($offer['services'] ?? array()) as $service) {
	$operating = $operating || (is_array($service) && !empty($service['operations']) && ($service['state'] ?? null) === ImRstExchange::IN_SERVICE);
}

llxHeader('', $langs->trans('IM_RST_SetupTitle'), '', '', 0, 0, '', '', '', 'mod-irest page-admin');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('IM_RST_SetupTitle'), $linkback, 'title_setup');

print dol_get_fiche_head(im_rst_admin_prepare_head(), 'services', '', -1, 'fa-hourglass-half');

print '<span class="opacitymedium">'.$langs->trans('IM_RST_ServicesHelp').'</span><br><br>';

if ($error !== '') {
	print info_admin($client->errorMessage($langs), 0, 0, 'warning');
} elseif ($services->context['requests'] !== 'open') {
	print info_admin($langs->trans('IM_RST_ErrorDemonstrationOpen'), 0, 0, 'warning');
}
if (!empty($ignored)) {
	print info_admin($langs->trans('IM_RST_DeclarationsIgnored', dol_escape_htmltag(implode(', ', $ignored))), 0, 0, 'warning');
}

// Connection of this Dolibarr, and its screen in i-REST where the address of i-REST is known here: in mode "read", and
// in mode "push" once a service with operations is in service (irest:ADR-0014, point 11)
$connection = $services->context['connection'];
if ($connection !== null) {
	print $langs->trans('IM_RST_ServicesConnection').' <strong>'.dol_escape_htmltag($connection['label']).'</strong>';
	if (($client->mode() === ImRstClient::MODE_READ || $operating) && $connection['id'] > 0 && ImRstKeyring::url() !== '') {
		print ' &ndash; <a href="'.dol_escape_htmltag(ImRstKeyring::url().'/connections/'.$connection['id'].'/services').'" target="_blank" rel="noopener noreferrer">'.$langs->trans('IM_RST_OpenInIrest').'</a>';
	}
	// In mode "push" the state is the one of the last writing: a demonstration opened since is not known here
	$lastWrite = $client->mode() === ImRstClient::MODE_PUSH ? ImRstDocument::lastWrite($db) : null;
	if ($lastWrite !== null) {
		print '<br><span class="opacitymedium">'.$langs->trans('IM_RST_ServicesAsOf', dol_print_date($lastWrite, 'dayhour', 'tzuserrel')).'</span>';
	}
	print '<br><br>';
}

print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('IM_RST_Service').'</td><td>'.$langs->trans('Module').'</td><td>'.$langs->trans('Status').'</td>';
print '<td>'.$langs->trans('IM_RST_ServiceConnection').'</td><td>'.$langs->trans('IM_RST_ServiceLastRun').'</td><td>'.$langs->trans('IM_RST_ServiceLastCall').'</td><td></td></tr>';
foreach ($rows as $row) {
	foreach (empty($row['lines']) ? array(null) : $row['lines'] as $index => $line) {
		print '<tr class="oddeven"><td>'.($index === 0 ? dol_escape_htmltag($row['label']) : '').'</td>';
		print '<td>';
		if ($index === 0) {
			print dol_escape_htmltag($row['module']);
			if ($row['module_state'] !== ImRstServices::MODULE_DECLARED) {
				print '<br><span class="warning">'.$langs->trans($row['module_state'] === ImRstServices::MODULE_DISABLED ? 'IM_RST_ServiceModuleDisabled' : 'IM_RST_ServiceModuleUndeclared').'</span>';
			}
		}
		print '</td>';
		print '<td>'.im_rst_service_badge($line === null ? $row['state'] : (string) ($line['state'] ?? ''), $langs);
		if ($line === null && $row['requested_at'] !== '' && in_array($row['state'], array('requested', ImRstServices::STATE_SENT), true)) {
			print ' <span class="opacitymedium">'.im_rst_format_date($row['requested_at']).'</span>';
		}
		if ($line === null && $row['reason'] !== '') {
			print '<br>'.dol_escape_htmltag($langs->transnoentitiesnoconv('IM_RST_ServiceReason', $row['reason']));
		}
		if ((int) ($line['missing'] ?? 0) > 0) {
			$missing = $langs->trans('IM_RST_ServiceMissing', (string) ((int) $line['missing']));
			// Those of GLPI are created in GLPI
			print '<br>'.((int) ($line['missing_here'] ?? 0) > 0 ? '<a href="'.dol_buildpath('/irest/admin/prerequisites.php', 1).'">'.$missing.'</a>' : $missing);
		}
		print '</td>';
		print '<td>'.dol_escape_htmltag((string) ($line['connection'] ?? ''));
		if ($line !== null && empty($line['connected'])) {
			print '<br><span class="warning">'.$langs->trans('IM_RST_ServiceNotConnected').'</span>';
		}
		if (!empty($line['demonstration'])) {
			print '<br><span class="warning">'.$langs->trans('IM_RST_ServiceDemonstration').'</span>';
		}
		print '</td>';
		$run = is_array($line['last_run'] ?? null) ? $line['last_run'] : null;
		print '<td>'.($run === null ? '' : im_rst_format_date((string) ($run['at'] ?? '')).' '.im_rst_run_badge((string) ($run['status'] ?? ''), $langs, (int) ($run['anomalies'] ?? 0))).'</td>';
		print '<td>'.im_rst_format_date((string) ($line['last_call'] ?? '')).(empty($line['client']) ? '' : '<br><span class="opacitymedium">'.dol_escape_htmltag((string) $line['client']).'</span>').'</td>';
		print '<td class="right">';
		if ($index === 0 && $row['requestable']) {
			print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
			print '<input type="hidden" name="token" value="'.newToken().'">';
			print '<input type="hidden" name="action" value="request">';
			print '<input type="hidden" name="service" value="'.dol_escape_htmltag($row['code']).'">';
			print '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('IM_RST_ServiceAsk')).'">';
			print '</form>';
		}
		print '</td></tr>';
	}
}
print '</table></div>';

// Point of exchange: the offer of i-REST under contract 2, the keyring and the assignments (irest:ADR-0014)
$declared = ImRstServices::declarations();
print '<br>'.load_fiche_titre($langs->trans('IM_RST_ExchangeTitle'), '', '');
print '<span class="opacitymedium">'.$langs->trans('IM_RST_ExchangeHelp').'</span><br><br>';
if ($offer === null) {
	print info_admin($langs->trans('IM_RST_ExchangeError_'.$exchange->error), 0, 0, 'warning');
} else {
	$modes = array();
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans('IM_RST_Service').'</td><td>'.$langs->trans('IM_RST_ExchangeConnection').'</td><td>'.$langs->trans('IM_RST_ExchangeSandbox').'</td>';
	print '<td>'.$langs->trans('IM_RST_ExchangeOperations').'</td><td>'.$langs->trans('IM_RST_ExchangeAssigned').'</td></tr>';
	foreach ((array) ($offer['services'] ?? array()) as $service) {
		$operations = is_array($service) ? array_values(array_filter((array) ($service['operations'] ?? array()), 'is_array')) : array();
		if (empty($operations)) {
			continue;
		}
		$code = (string) ($service['code'] ?? '');
		$serving = is_array($service['connection'] ?? null) ? $service['connection'] : null;
		$labels = is_array($service['labels'] ?? null) ? $service['labels'] : array();
		print '<tr class="oddeven"><td>'.dol_escape_htmltag((string) ($labels[substr($langs->defaultlang, 0, 2)] ?? $labels['en'] ?? $code)).'</td>';
		print '<td>';
		if ($serving === null) {
			print '<span class="opacitymedium">'.$langs->trans('IM_RST_ExchangeNoConnection').'</span>';
		} else {
			$type = (string) ($serving['type'] ?? '');
			print dol_escape_htmltag($type).' <span class="opacitymedium">('.$langs->trans('IM_RST_ExchangeRole_'.((string) ($serving['role'] ?? '') === 'host' ? 'host' : 'attached')).')</span>';
			print '<br><span class="'.(ImRstKeyring::has($type) ? 'opacitymedium' : 'warning').'">'.$langs->trans(ImRstKeyring::has($type) ? 'IM_RST_KeySaved' : 'IM_RST_NoKey').'</span>';
			$modes[] = (string) ($serving['sandbox'] ?? '');
		}
		print '</td>';
		print '<td>'.($serving === null ? '' : $langs->trans('IM_RST_Sandbox_'.(in_array($serving['sandbox'] ?? '', array('active', 'suspended'), true) ? $serving['sandbox'] : 'inactive'))).'</td>';
		print '<td class="small">';
		foreach ($operations as $operation) {
			print dol_escape_htmltag((string) ($operation['code'] ?? '')).(!empty($operation['writes']) ? ' <span class="opacitymedium">('.$langs->trans('IM_RST_ExchangeWrites').')</span>' : '').'<br>';
		}
		print '</td>';
		// The modules that declare the service, those it is assigned to checked
		$declaring = array_keys($declared['contracts'][$code] ?? array());
		$assigned = ImRstServices::assignedModules($code, $declared, (string) ($service['module'] ?? ''));
		print '<td>';
		if (empty($declaring)) {
			print '<span class="opacitymedium">'.$langs->trans('IM_RST_ExchangeNotDeclared').'</span>';
		} else {
			print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
			print '<input type="hidden" name="token" value="'.newToken().'">';
			print '<input type="hidden" name="action" value="assign">';
			print '<input type="hidden" name="service" value="'.dol_escape_htmltag($code).'">';
			foreach ($declaring as $module) {
				$id = 'im_rst_assign_'.dol_escape_htmltag($code.'_'.$module);
				print '<input type="checkbox" id="'.$id.'" name="modules[]" value="'.dol_escape_htmltag($module).'"'.(in_array($module, $assigned, true) ? ' checked' : '').'> ';
				print '<label for="'.$id.'">'.dol_escape_htmltag($module).'</label><br>';
			}
			print '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Save')).'">';
			print '</form>';
		}
		print '</td></tr>';
	}
	print '</table></div>';
	// One demonstration for all the services of the entity: a session open on one connection only is shown
	if (count(array_unique($modes)) > 1) {
		print info_admin($langs->trans('IM_RST_ExchangeSandboxSplit'), 0, 0, 'warning');
	}
}

// SMS: sender, consumption of the month and cap, once their connection is in service and its key is saved here
if ($offer !== null && ImRstKeyring::has('sms')) {
	$sms = new ImRstSms($exchange, 'irest');
	$smsOffer = $sms->offer();
	$smsUsage = $smsOffer === null ? null : $sms->usage();
	print '<br>'.load_fiche_titre($langs->trans('IM_RST_SmsTitle'), '', '');
	print '<span class="opacitymedium">'.$langs->trans('IM_RST_SmsHelp').'</span><br><br>';
	if ($smsOffer === null) {
		print info_admin($langs->trans('IM_RST_SmsUnavailable', dol_escape_htmltag($sms->error)), 0, 0, 'warning');
	} else {
		$smsClient = is_array($smsUsage['client'] ?? null) ? $smsUsage['client'] : null;
		$smsActive = ($smsOffer['service'] ?? null) === 'active' && ($smsClient === null || !empty($smsClient['active']));
		print '<table class="noborder centpercent">';
		print '<tr class="oddeven"><td class="width25">'.$langs->trans('Status').'</td><td>'.$langs->trans($smsActive ? 'IM_RST_SmsActive' : 'IM_RST_SmsInactive').(!empty($smsOffer['sandbox']) ? ' <span class="warning">'.$langs->trans('IM_RST_ServiceDemonstration').'</span>' : '').'</td></tr>';
		print '<tr class="oddeven"><td>'.$langs->trans('IM_RST_SmsSender').'</td><td>'.dol_escape_htmltag((string) ($smsOffer['sender'] ?? '')).' <span class="opacitymedium">'.dol_escape_htmltag((string) ($smsOffer['brand'] ?? '')).'</span></td></tr>';
		print '<tr class="oddeven"><td>'.$langs->trans('IM_RST_SmsMonth').'</td><td>';
		if ($smsClient === null) {
			print '<span class="opacitymedium">'.$langs->trans('IM_RST_SmsNoUsage').'</span>';
		} else {
			print $langs->trans('IM_RST_SmsMonthUsage', (string) ((int) ($smsClient['sms'] ?? 0)), (string) ((int) ($smsClient['cap'] ?? 0)));
			print '<br><span class="opacitymedium">'.$langs->trans('IM_RST_SmsMonthOwn', (string) ((int) ($smsUsage['own']['sms'] ?? 0))).'</span>';
		}
		print '</td></tr></table>';
	}
}

// Public register of the postal codes: what it fills, who keeps it up to date, and whether the forms read it
$register = ImRstRegisters::state();
$registers = new ImRstRegisters($db, $exchange);
$served = $offer === null ? null : $registers->served();
if ($register !== null || $served !== null || !in_array($registers->error, array('', 'not_offered', 'not_in_service'), true)) {
	$keeps = $register !== null && $register['entity'] === (int) $conf->entity;
	$free = $register === null || $register['entity'] === 0;
	$reads = getDolGlobalInt(ImRstRegisters::USE_DICTIONARY) === 1;
	print '<br>'.load_fiche_titre($langs->trans('IM_RST_RegisterTitle'), '', '');
	print '<span class="opacitymedium">'.$langs->trans('IM_RST_RegisterHelp').'</span><br><br>';
	if ($served === null && $registers->error !== '') {
		print info_admin(im_rst_register_error($registers->error, $langs), 0, 0, 'warning');
	}
	$shown = $served ?? $register;
	print '<table class="noborder centpercent">';
	if ($shown !== null) {
		print '<tr class="oddeven"><td class="width25">'.$langs->trans('IM_RST_RegisterSource').'</td><td>'.dol_escape_htmltag($shown['source']).'</td></tr>';
		print '<tr class="oddeven"><td>'.$langs->trans('IM_RST_RegisterCountries').'</td><td>'.dol_escape_htmltag(implode(', ', array_map(function ($code) use ($langs) {
			return $langs->transnoentitiesnoconv('Country'.$code);
		}, $shown['countries']))).'</td></tr>';
	}
	print '<tr class="oddeven"><td>'.$langs->trans('Status').'</td><td>';
	if ($register === null) {
		print $langs->trans('IM_RST_RegisterNotFilled');
	} else {
		print $langs->trans('IM_RST_RegisterFilledOn', dol_print_date($register['filled_at'], 'dayhour', 'tzuserrel'), (string) $register['lines']);
		if ($served !== null && $served['version'] !== $register['version']) {
			print '<br><span class="warning">'.$langs->trans('IM_RST_RegisterNewVersion').'</span>';
		}
		if (!$keeps) {
			print '<br><span class="opacitymedium">'.($free ? $langs->trans('IM_RST_RegisterReleased') : $langs->trans('IM_RST_RegisterOtherEntity', (string) $register['entity'])).'</span>';
		}
	}
	print '</td></tr>';
	print '<tr class="oddeven"><td>'.$langs->trans('IM_RST_RegisterForms').'</td><td>'.$langs->trans($reads ? 'IM_RST_RegisterFormsDictionary' : 'IM_RST_RegisterFormsThirdParties').'</td></tr>';
	print '</table>';
	$buttons = array();
	if ($served !== null && ($keeps || $free)) {
		$buttons[] = array('register_fill', $keeps ? 'IM_RST_RegisterUpdate' : 'IM_RST_RegisterFill', '');
	}
	if ($register !== null) {
		$buttons[] = array('register_use', $reads ? 'IM_RST_RegisterDoNotUse' : 'IM_RST_RegisterUse', $reads ? '0' : '1');
	}
	if ($keeps) {
		$buttons[] = array('register_release', 'IM_RST_RegisterRelease', '');
	}
	print '<div class="center">';
	foreach ($buttons as $button) {
		print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'" class="inline-block">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="'.$button[0].'">';
		print $button[2] === '' ? '' : '<input type="hidden" name="use" value="'.$button[2].'">';
		print '<input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans($button[1])).'">';
		print '</form> ';
	}
	print '</div>';
}

// Import of the settings of iAvance and i-Catalog, and its last result (no key is shown)
print '<br>'.load_fiche_titre($langs->trans('IM_RST_ImportTitle'), '', '');
print '<span class="opacitymedium">'.$langs->trans('IM_RST_ImportHelp').'</span><br><br>';
$last = ImRstImport::lastResult();
if ($last !== null) {
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans('IM_RST_ImportSource').'</td><td>'.$langs->trans('Status').'</td><td>'.$langs->trans('IM_RST_ExchangeSandbox').'</td></tr>';
	if ($last['state'] !== ImRstImport::DONE) {
		print '<tr class="oddeven"><td colspan="3">'.$langs->trans('IM_RST_Import_'.($last['state'] === ImRstImport::ADDRESS_MISMATCH ? 'address_mismatch' : 'nothing')).'</td></tr>';
	}
	foreach ((array) ($last['sources'] ?? array()) as $source => $item) {
		$state = is_array($item) ? (string) ($item['state'] ?? '') : '';
		print '<tr class="oddeven"><td>'.dol_escape_htmltag((string) $source).'</td>';
		print '<td>'.$langs->trans('IM_RST_ImportState_'.(preg_match('/^[a-z_]{1,32}$/', $state) ? $state : 'unavailable')).'</td>';
		print '<td>'.(($item['sandbox'] ?? null) === 'mismatch' ? '<span class="warning">'.$langs->trans('IM_RST_ImportSandboxMismatch').'</span>' : '').'</td></tr>';
	}
	print '</table>';
	print '<span class="opacitymedium">'.$langs->trans('IM_RST_ImportAsOf', im_rst_format_date((string) ($last['date'] ?? ''))).'</span><br>';
}
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'" class="center">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="import">';
print '<input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('IM_RST_ImportRun')).'">';
print '</form>';

print dol_get_fiche_end();

llxFooter();
$db->close();
