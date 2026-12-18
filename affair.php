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
 * \file    affair.php
 * \ingroup irest
 * \brief   Tab "Affair" of a proposal, an order or an invoice: the affair of quoted services i-REST keeps for it
 *          (irest:SPEC-0013), line by line, and the decisions on the overruns. On a proposal or an order without
 *          affair, the GLPI projects of the customer to attach the document to one of them (extra field
 *          irest_glpi_project). Mode "read" only: every figure and rule stays in i-REST.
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
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
dol_include_once('/irest/lib/irest.lib.php');
dol_include_once('/irest/class/imrstclient.class.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('propal', 'orders', 'bills', 'companies', 'irest@irest'));

$element = GETPOST('element', 'aZ09');
$id = GETPOSTINT('id');
$action = GETPOST('action', 'aZ09');

// Document kinds: class, rights module, type in the API of i-REST, header of the tabs, list page
$kinds = array(
	'propal' => array('/comm/propal/class/propal.class.php', 'Propal', 'propal', 'proposal', '/core/lib/propal.lib.php', 'propal_prepare_head', 'Proposal', 'propal', '/comm/propal/list.php'),
	'commande' => array('/commande/class/commande.class.php', 'Commande', 'commande', 'order', '/core/lib/order.lib.php', 'commande_prepare_head', 'CustomerOrder', 'order', '/commande/list.php'),
	'facture' => array('/compta/facture/class/facture.class.php', 'Facture', 'facture', 'invoice', '/core/lib/invoice.lib.php', 'facture_prepare_head', 'InvoiceCustomer', 'bill', '/compta/facture/list.php'),
);
if (!isset($kinds[$element])) {
	accessforbidden();
}
list($classFile, $className, $rightsModule, $apiType, $libFile, $headFunction, $title, $picto, $listUrl) = $kinds[$element];
require_once DOL_DOCUMENT_ROOT.$classFile;
require_once DOL_DOCUMENT_ROOT.$libFile;

$object = new $className($db);
if ($id <= 0 || $object->fetch($id) <= 0) {
	accessforbidden();
}
restrictedArea($user, $rightsModule, $object->id);
$object->fetch_thirdparty();

$client = new ImRstClient();
$canDecide = $user->hasRight('irest', 'affair', 'decide');
// The GLPI project is chosen on a proposal or an order only, by whoever may modify it
$canAttach = $element !== 'facture' && $user->hasRight($rightsModule, 'creer');
$projectField = 'irest_glpi_project';
$url = dol_buildpath('/irest/affair.php', 1).'?element='.urlencode($element).'&id='.((int) $object->id);

// Both actions change data: posted forms of this page only, whatever the CSRF level of the instance
if (in_array($action, array('decide', 'attach'), true) && ($_SERVER['REQUEST_METHOD'] !== 'POST' || GETPOST('token', 'alpha') === '' || GETPOST('token', 'alpha') !== currentToken())) {
	accessforbidden($langs->trans('ErrorBadValueForParameter', 'token', 'action'));
}


/*
 * Actions
 */

if ($action === 'decide' && $canDecide) {
	$lines = array();
	$error = '';
	foreach ((array) GETPOST('hours', 'array') as $lineId => $hours) {
		$all = GETPOSTISSET('all_'.((int) $lineId));
		$hours = trim((string) $hours);
		if ($hours !== '' && !$all) {
			$hours = price2num($hours);
			if (!is_numeric($hours) || $hours < 0) {
				$error = 'IM_RST_ErrorInvalidHours';
				break;
			}
		}
		$lines[] = array('line' => (int) $lineId, 'hours' => ($all || $hours === '') ? null : (string) $hours, 'all' => $all);
	}
	// The affair is the one of this document, as i-REST knows it, never an id taken from the form
	$current = $error === '' ? $client->affair($apiType, $object->id, (int) $object->socid) : null;
	if ($error !== '') {
		setEventMessages($langs->trans($error), null, 'errors');
	} elseif ($current !== null && !empty($lines) && $client->decideOverruns((int) $current['affair']['id'], $lines, (int) $object->socid) !== null) {
		// Mode "push": written here, i-REST reads them at its next push or billing run
		setEventMessages($langs->trans($client->mode() === ImRstClient::MODE_PUSH ? 'IM_RST_OverrunsSavedPush' : 'IM_RST_OverrunsSaved'), null, 'mesgs');
		header('Location: '.$url);
		exit;
	} else {
		setEventMessages($client->errorMessage($langs), null, 'errors');
	}
}

if ($action === 'attach' && $canAttach) {
	$extrafields = new ExtraFields($db);
	$extrafields->fetch_name_optionals_label($object->table_element);
	$project = GETPOST('project', 'alphanohtml');
	if (empty($extrafields->attributes[$object->table_element]['label'][$projectField])) {
		setEventMessages($langs->trans('IM_RST_ErrorGlpiProjectFieldMissing'), null, 'errors');
	} elseif ($project === '' || !in_array($project, array_map('strval', array_column((array) $client->glpiProjects((int) $object->socid), 'id')), true)) {
		// Only a project of the customer, as i-REST lists it
		setEventMessages($langs->trans('IM_RST_ErrorChooseProject'), null, 'errors');
	} else {
		$object->array_options['options_'.$projectField] = $project;
		if ($object->insertExtraFields('', $user) < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		} else {
			setEventMessages($langs->trans('IM_RST_GlpiProjectSaved'), null, 'mesgs');
			header('Location: '.$url);
			exit;
		}
	}
}


/*
 * View
 */

$answer = $client->affair($apiType, $object->id, (int) $object->socid);
$affairError = $answer === null ? $client->error : '';

llxHeader('', $langs->trans('IM_RST_Affair'), '', '', 0, 0, '', '', '', 'mod-irest page-affair');

print dol_get_fiche_head($headFunction($object), 'irest_affair', $langs->trans($title), -1, $picto);
$linkback = '<a href="'.DOL_URL_ROOT.$listUrl.'?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>';
$morehtmlref = '<div class="refidno">'.(is_object($object->thirdparty) ? $object->thirdparty->getNomUrl(1, 'customer') : '').'</div>';
dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);
print '<div class="clearboth"></div>';
print dol_get_fiche_end();

print '<span class="opacitymedium">'.$langs->trans('IM_RST_AffairHelp').'</span><br><br>';

if ($answer === null && $affairError === 'no_affair') {
	print '<span class="opacitymedium">'.$langs->trans('IM_RST_NoAffair').'</span><br><br>';
	if ($canAttach) {
		$projects = $client->glpiProjects((int) $object->socid);
		print load_fiche_titre($langs->trans('IM_RST_AttachToProject'), '', '');
		if ($projects === null) {
			print info_admin($client->errorMessage($langs), 0, 0, 'warning');
		} elseif (empty($projects)) {
			print '<span class="opacitymedium">'.$langs->trans('IM_RST_NoGlpiProject').'</span><br>';
		} else {
			$current = (string) ($object->array_options['options_'.$projectField] ?? '');
			$choices = array();
			foreach ($projects as $project) {
				$choices[(string) $project['id']] = '#'.$project['id'].' – '.$project['name'];
			}
			$form = new Form($db);
			print '<form method="POST" action="'.$url.'">';
			print '<input type="hidden" name="token" value="'.newToken().'">';
			print '<input type="hidden" name="action" value="attach">';
			print '<span class="opacitymedium">'.$langs->trans('IM_RST_AttachToProjectHelp').'</span><br>';
			print $form->selectarray('project', $choices, $current, 1, 0, 0, '', 0, 0, 0, '', 'minwidth300').' ';
			print '<input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('Save')).'">';
			print '</form>';
		}
	}
} elseif ($answer === null) {
	print info_admin($client->errorMessage($langs), 0, 0, 'warning');
} else {
	$affair = (array) $answer['affair'];
	$billed = ($affair['state'] ?? '') === 'billed';
	$states = array('billed' => 'IM_RST_AffairStateBilled', 'invoice_draft' => 'IM_RST_AffairStateInvoiceDraft', 'no_invoice' => 'IM_RST_AffairStateNoInvoice');
	$documents = array();
	foreach ((array) ($affair['documents'] ?? array()) as $document) {
		$documents[] = dol_escape_htmltag((string) $document['ref']);
	}

	print '<div class="fichecenter"><table class="border centpercent tableforfield">';
	print '<tr><td class="titlefield">'.$langs->trans('IM_RST_GlpiProject').'</td><td>#'.dol_escape_htmltag((string) $affair['project']).'</td></tr>';
	print '<tr><td>'.$langs->trans('IM_RST_AffairDocuments').'</td><td>'.implode(', ', $documents).'</td></tr>';
	print '<tr><td>'.$langs->trans('IM_RST_AffairState').'</td><td>'.$langs->trans($states[$affair['state'] ?? ''] ?? 'IM_RST_AffairStateNoInvoice').'</td></tr>';
	print '</table></div><br>';

	if (!empty($answer['error'])) {
		print info_admin($langs->trans('IM_RST_ErrorAffairTimeUnread'), 0, 0, 'warning');
	}
	// Mode "push" only: decisions written here and not read by i-REST yet, or refused at its last reading
	if (!empty($answer['decisions_pending'])) {
		print info_admin($langs->trans('IM_RST_DecisionsPending'), 0, 0, 'info');
	} elseif (!empty($answer['decisions_refused'])) {
		print info_admin($langs->trans('IM_RST_DecisionsRefused', $langs->transnoentitiesnoconv(ImRstClient::errorKey((string) $answer['decisions_refused']))), 0, 0, 'warning');
	}

	$editable = $canDecide && !$billed;
	if ($editable) {
		print '<form method="POST" action="'.$url.'">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="decide">';
	}
	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>'.$langs->trans('Description').'</td>';
	print '<td class="right">'.$langs->trans('IM_RST_Planned').'</td><td class="right">'.$langs->trans('IM_RST_Spent').'</td>';
	print '<td class="right">'.$langs->trans('IM_RST_Overrun').'</td><td class="right">'.$langs->trans('IM_RST_Supplements').'</td>';
	print '<td class="right">'.$langs->trans('IM_RST_RebilledHours').'</td>';
	print '</tr>';
	foreach ((array) $answer['lines'] as $line) {
		$lineId = (int) $line['id'];
		$decision = (array) ($line['decision'] ?? array());
		print '<tr class="oddeven'.(!empty($line['cancelled']) ? ' opacitymedium' : '').'">';
		print '<td>'.dol_escape_htmltag(dol_trunc((string) $line['description'], 80));
		if (!empty($line['ticket'])) {
			print ' <span class="small opacitymedium">('.$langs->trans('IM_RST_Ticket').' #'.dol_escape_htmltag((string) $line['ticket']).')</span>';
		}
		if (!empty($line['cancelled'])) {
			print ' <span class="small">('.$langs->trans('IM_RST_LineCancelled').')</span>';
		}
		print '</td>';
		print '<td class="right">'.($line['planned'] === null ? '–' : im_rst_format_hours($line['planned'])).'</td>';
		print '<td class="right">'.im_rst_format_hours($line['spent']).'</td>';
		print '<td class="right">'.im_rst_format_hours($line['overrun']).'</td>';
		print '<td class="right">'.im_rst_format_hours($line['supplements']).'</td>';
		print '<td class="right nowraponall">';
		if ($editable) {
			print '<input type="text" class="width50 right" name="hours['.$lineId.']" value="'.dol_escape_htmltag(empty($decision['all']) && $decision['hours'] !== null ? im_rst_format_hours($decision['hours']) : '').'">';
			print ' <label><input type="checkbox" name="all_'.$lineId.'" value="1"'.(!empty($decision['all']) ? ' checked' : '').'> '.$langs->trans('IM_RST_RebillAll').'</label>';
			print '<br><span class="small opacitymedium">'.$langs->trans('IM_RST_RebilledNow', im_rst_format_hours($line['rebilled'])).'</span>';
		} else {
			print im_rst_format_hours($line['rebilled']);
		}
		print '</td>';
		print '</tr>';
	}
	print '<tr class="oddeven">';
	print '<td>'.$langs->trans('IM_RST_MiscTask').'</td><td></td><td></td><td></td>';
	print '<td class="right">'.im_rst_format_hours($answer['misc']['supplements']).'</td><td></td>';
	print '</tr>';
	$totals = (array) $answer['totals'];
	print '<tr class="liste_total">';
	print '<td>'.$langs->trans('Total').'</td>';
	print '<td class="right">'.im_rst_format_hours($totals['planned']).'</td><td class="right">'.im_rst_format_hours($totals['spent']).'</td>';
	print '<td class="right">'.im_rst_format_hours($totals['overrun']).'</td><td class="right">'.im_rst_format_hours($totals['supplements']).'</td>';
	print '<td class="right">'.im_rst_format_hours($totals['rebilled']).'</td>';
	print '</tr>';
	print '</table>';
	print '</div>';
	if ($editable) {
		print '<div class="center"><input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('IM_RST_SaveOverruns')).'"></div>';
		print '</form>';
		print '<br><span class="opacitymedium">'.$langs->trans('IM_RST_OverrunsHelp').'</span>';
	} elseif ($billed) {
		print '<br><span class="opacitymedium">'.$langs->trans('IM_RST_ErrorAffairBilled').'</span>';
	}
}

llxFooter();
$db->close();
