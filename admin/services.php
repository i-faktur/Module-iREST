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

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('admin', 'irest@irest'));

if (!$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$client = new ImRstClient();
$services = new ImRstServices($db, $client);

// The action changes data: posted form of this page only, whatever the CSRF level of the instance
if ($action == 'request' && ($_SERVER['REQUEST_METHOD'] !== 'POST' || GETPOST('token', 'alpha') === '' || GETPOST('token', 'alpha') !== currentToken())) {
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


/*
 * View
 */

$rows = $services->overview($langs->defaultlang);
$error = $client->error;
$ignored = ImRstServices::declarations()['ignored'];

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

// Connection of this Dolibarr, and its screen in i-REST in mode "read", where the address of i-REST is known here
$connection = $services->context['connection'];
if ($connection !== null) {
	print $langs->trans('IM_RST_ServicesConnection').' <strong>'.dol_escape_htmltag($connection['label']).'</strong>';
	if ($client->mode() === ImRstClient::MODE_READ && $connection['id'] > 0) {
		print ' &ndash; <a href="'.dol_escape_htmltag(rtrim(getDolGlobalString('IM_RST_API_URL'), '/').'/connections/'.$connection['id'].'/services').'" target="_blank" rel="noopener noreferrer">'.$langs->trans('IM_RST_OpenInIrest').'</a>';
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

print dol_get_fiche_end();

llxFooter();
$db->close();
