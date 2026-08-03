<?php
/* Copyright (C) 2001-2005  Rodolphe Quiedeville    <rodolphe@quiedeville.org>
 * Copyright (C) 2004-2015  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2005-2012  Regis Houssin           <regis.houssin@inodbox.com>
 * Copyright (C) 2015       Jean-Fran ois Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2024       Fr d ric France         <frederic.france@free.fr>
 * Copyright (C) 2026		SuperAdmin
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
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
 *	\file       gestioncheques/gestionchequesindex.php
 *	\ingroup    gestioncheques
 *	\brief      Home page of gestioncheques top menu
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
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}
/**
 * The main.inc.php has been included so the following variable are now defined:
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */
include_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
require_once __DIR__.'/class/cheque.class.php';

// Load translation files required by the page
$langs->loadLangs(array("gestioncheques@gestioncheques", "banks", "bills"));

$action = GETPOST('action', 'aZ09');

$now = dol_now();
$max = getDolGlobalInt('MAIN_SIZE_SHORTLIST_LIMIT', 5);

// Security check - Protection if external user
$socid = GETPOSTINT('socid');
if (!empty($user->socid) && $user->socid > 0) {
	$action = '';
	$socid = $user->socid;
}

// Initialize a technical object to manage hooks. Note that conf->hooks_modules contains array
//$hookmanager->initHooks(array($object->element.'index'));

// Security check (enable the most restrictive one)
if ($user->socid > 0) {
	accessforbidden();
}
if (!isModEnabled('gestioncheques')) {
	accessforbidden('Module gestioncheques not enabled');
}

// Permissions are always checked against what is set for this user in
// Home > Users & Groups > [user] > Permissions tab (module GestionCheques)
$permissiontoread = $user->hasRight('gestioncheques', 'cheque', 'read');
$permissiontoadd  = $user->hasRight('gestioncheques', 'cheque', 'write');
if (!$permissiontoread) {
	accessforbidden();
}


/*
 * Actions
 */

// None


/*
 * View
 */

$form = new Form($db);
$formfile = new FormFile($db);

llxHeader("", $langs->trans("GestionChequesArea"), '', '', 0, 0, '', '', '', 'mod-gestioncheques page-index');

print load_fiche_titre($langs->trans("GestionChequesArea"), '', 'gestioncheques.png@gestioncheques');

$chequestatic = new Cheque($db);
$table = $db->prefix()."gestioncheques_cheque";
$entityfilter = " entity IN (".getEntity('gestioncheques_cheque').")";

print '<div class="fichecenter"><div class="fichethirdleft">';


/*
 * Statistiques par statut : donut + tableau
 */
$statuscount = array();
$statustotal = array();
$graphdata = array();
$totalnb = 0;
$totalmontant = 0;
$sql = "SELECT status, COUNT(*) as nb, SUM(montant) as total";
$sql .= " FROM ".$table;
$sql .= " WHERE".$entityfilter;
$sql .= " GROUP BY status ORDER BY status ASC";
$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$chequestatic->status = $obj->status;
		$statuscount[$obj->status] = $obj->nb;
		$statustotal[$obj->status] = $obj->total;
		$graphdata[] = array(dol_string_nohtmltag($chequestatic->getLibStatut(1)), (int) $obj->nb);
		$totalnb += $obj->nb;
		$totalmontant += $obj->total;
	}
	$db->free($resql);
} else {
	dol_print_error($db);
}

// Graphe donut de repartition par statut (comme /product/stats)
print load_fiche_titre($langs->trans("ChequesByStatus"), '', '');
if (!empty($graphdata)) {
	include_once DOL_DOCUMENT_ROOT.'/core/class/dolgraph.class.php';
	$dolgraph = new DolGraph();
	$dolgraph->SetData($graphdata);
	$dolgraph->SetType(array('pie'));
	$dolgraph->setShowLegend(2);
	$dolgraph->setShowPercent(1);
	$dolgraph->SetWidth(340);
	$dolgraph->SetHeight(280);
	$dolgraph->draw('graph_cheque_status');
	print $dolgraph->show();
} else {
	print '<div class="opacitymedium">'.$langs->trans("None").'</div>';
}
print '<br>';

// Tableau detaille par statut
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<th>'.$langs->trans("Status").'</th>';
print '<th class="center">'.$langs->trans("NbOfCheques").'</th>';
print '<th class="right">'.$langs->trans("Amount").'</th>';
print '</tr>';
if ($totalnb > 0) {
	foreach ($statuscount as $st => $nb) {
		$chequestatic->status = $st;
		print '<tr class="oddeven">';
		print '<td>'.$chequestatic->getLibStatut(2).'</td>';
		print '<td class="center">'.$nb.'</td>';
		print '<td class="right">'.price($statustotal[$st]).'</td>';
		print '</tr>';
	}
	print '<tr class="liste_total"><td>'.$langs->trans("Total").'</td>';
	print '<td class="center">'.$totalnb.'</td>';
	print '<td class="right">'.price($totalmontant).'</td></tr>';
} else {
	print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans("None").'</td></tr>';
}
print '</table><br>';


/*
 * Compteurs : cheques recus vs emis (nombre + total)
 */
$counters = array(0 => array('nb' => 0, 'total' => 0), 1 => array('nb' => 0, 'total' => 0));
$sql = "SELECT type, COUNT(*) as nb, SUM(montant) as total";
$sql .= " FROM ".$table;
$sql .= " WHERE".$entityfilter;
$sql .= " GROUP BY type";
$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$counters[(int) $obj->type] = array('nb' => (int) $obj->nb, 'total' => (float) $obj->total);
	}
	$db->free($resql);
}
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<th>'.$langs->trans("ChequeType").'</th>';
print '<th class="center">'.$langs->trans("NbOfCheques").'</th>';
print '<th class="right">'.$langs->trans("Amount").'</th>';
print '</tr>';
print '<tr class="oddeven"><td>'.$langs->trans("ChequeTypeRecu").'</td><td class="center">'.$counters[0]['nb'].'</td><td class="right">'.price($counters[0]['total']).'</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans("ChequeTypeEmis").'</td><td class="center">'.$counters[1]['nb'].'</td><td class="right">'.price($counters[1]['total']).'</td></tr>';
print '</table><br>';


/* BEGIN MODULEBUILDER DRAFT MYOBJECT
// Draft MyObject
if (isModEnabled('gestioncheques') && $user->hasRight('gestioncheques', 'read')) {
	$langs->load("orders");

	$sql = "SELECT c.rowid, c.ref, c.ref_client, c.total_ht, c.tva as total_tva, c.total_ttc, s.rowid as socid, s.nom as name, s.client, s.canvas";
	$sql.= ", s.code_client";
	$sql.= " FROM ".$db->prefix()."commande as c";
	$sql.= ", ".$db->prefix()."societe as s";
	$sql.= " WHERE c.fk_soc = s.rowid";
	$sql.= " AND c.fk_statut = 0";
	$sql.= " AND c.entity IN (".getEntity('commande').")";
	if ($socid)	$sql.= " AND c.fk_soc = ".((int) $socid);

	$resql = $db->query($sql);
	if ($resql)
	{
		$total = 0;
		$num = $db->num_rows($resql);

		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<th colspan="3">'.$langs->trans("DraftMyObjects").($num?'<span class="badge marginleftonlyshort">'.$num.'</span>':'').'</th></tr>';

		$var = true;
		if ($num > 0)
		{
			$i = 0;
			while ($i < $num)
			{

				$obj = $db->fetch_object($resql);
				print '<tr class="oddeven"><td class="nowrap">';

				$myobjectstatic->id=$obj->rowid;
				$myobjectstatic->ref=$obj->ref;
				$myobjectstatic->ref_client=$obj->ref_client;
				$myobjectstatic->total_ht = $obj->total_ht;
				$myobjectstatic->total_tva = $obj->total_tva;
				$myobjectstatic->total_ttc = $obj->total_ttc;

				print $myobjectstatic->getNomUrl(1);
				print '</td>';
				print '<td class="nowrap">';
				print '</td>';
				print '<td class="right" class="nowrap">'.price($obj->total_ttc).'</td></tr>';
				$i++;
				$total += $obj->total_ttc;
			}
			if ($total>0)
			{

				print '<tr class="liste_total"><td>'.$langs->trans("Total").'</td><td colspan="2" class="right">'.price($total)."</td></tr>";
			}
		}
		else
		{

			print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans("NoOrder").'</td></tr>';
		}
		print "</table><br>";

		$db->free($resql);
	}
	else
	{
		dol_print_error($db);
	}
}
END MODULEBUILDER DRAFT MYOBJECT */


print '</div><div class="fichetwothirdright">';


/*
 * Cheques a echeance proche (30 prochains jours) non encore encaisses/rejetes
 */
$limitdate = dol_time_plus_duree($now, 30, 'd');
$sql = "SELECT rowid, ref, numero_cheque, montant, date_echeance, status, fk_soc";
$sql .= " FROM ".$table;
$sql .= " WHERE".$entityfilter;
$sql .= " AND date_echeance <= '".$db->idate($limitdate)."'";
$sql .= " AND status IN (".Cheque::STATUS_PORTEFEUILLE.", ".Cheque::STATUS_REMIS_ENCAISSEMENT.", ".Cheque::STATUS_RELANCE.", ".Cheque::STATUS_EMIS.")";
$sql .= " ORDER BY date_echeance ASC";
$sql .= $db->plimit(10, 0);
$resql = $db->query($sql);
if ($resql) {
	$num = $db->num_rows($resql);
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<th colspan="2">'.$langs->trans("ChequesDueSoon").($num ? '<span class="badge marginleftonlyshort">'.$num.'</span>' : '').'</th>';
	print '<th class="center">'.$langs->trans("DateEcheance").'</th>';
	print '<th class="right">'.$langs->trans("Amount").'</th>';
	print '<th class="right">'.$langs->trans("Status").'</th>';
	print '</tr>';
	if ($num > 0) {
		while ($obj = $db->fetch_object($resql)) {
			$chequestatic->id = $obj->rowid;
			$chequestatic->ref = $obj->ref;
			$chequestatic->status = $obj->status;
			$overdue = ($obj->date_echeance && $db->jdate($obj->date_echeance) < $now);
			print '<tr class="oddeven">';
			print '<td class="nowrap" colspan="2">'.$chequestatic->getNomUrl(1).' <span class="opacitymedium">'.dol_escape_htmltag($obj->numero_cheque).'</span></td>';
			print '<td class="center nowrap'.($overdue ? ' error' : '').'">'.dol_print_date($db->jdate($obj->date_echeance), 'day').'</td>';
			print '<td class="right nowrap">'.price($obj->montant).'</td>';
			print '<td class="right nowrap">'.$chequestatic->getLibStatut(3).'</td>';
			print '</tr>';
		}
	} else {
		print '<tr class="oddeven"><td colspan="5" class="opacitymedium">'.$langs->trans("None").'</td></tr>';
	}
	print '</table><br>';
	$db->free($resql);
}


/*
 * Derniers cheques modifies
 */
$sql = "SELECT rowid, ref, numero_cheque, montant, status, tms";
$sql .= " FROM ".$table;
$sql .= " WHERE".$entityfilter;
$sql .= " ORDER BY tms DESC";
$sql .= $db->plimit($max, 0);
$resql = $db->query($sql);
if ($resql) {
	$num = $db->num_rows($resql);
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<th colspan="2">'.$langs->trans("BoxTitleLatestModified", $max).'</th>';
	print '<th class="right">'.$langs->trans("Amount").'</th>';
	print '<th class="right">'.$langs->trans("Status").'</th>';
	print '<th class="right">'.$langs->trans("DateModificationShort").'</th>';
	print '</tr>';
	if ($num > 0) {
		while ($objp = $db->fetch_object($resql)) {
			$chequestatic->id = $objp->rowid;
			$chequestatic->ref = $objp->ref;
			$chequestatic->status = $objp->status;
			print '<tr class="oddeven">';
			print '<td class="nowrap" colspan="2">'.$chequestatic->getNomUrl(1).' <span class="opacitymedium">'.dol_escape_htmltag($objp->numero_cheque).'</span></td>';
			print '<td class="right nowrap">'.price($objp->montant).'</td>';
			print '<td class="right nowrap">'.$chequestatic->getLibStatut(3).'</td>';
			print '<td class="right nowrap">'.dol_print_date($db->jdate($objp->tms), 'day').'</td>';
			print '</tr>';
		}
	} else {
		print '<tr class="oddeven"><td colspan="5" class="opacitymedium">'.$langs->trans("None").'</td></tr>';
	}
	print '</table><br>';
	$db->free($resql);
}


/* BEGIN MODULEBUILDER LASTMODIFIED MYOBJECT
// Last modified myobject
if (isModEnabled('gestioncheques') && $user->hasRight('gestioncheques', 'read')) {
	$sql = "SELECT s.rowid, s.ref, s.label, s.date_creation, s.tms";
	$sql.= " FROM ".$db->prefix()."gestioncheques_myobject as s";
	$sql.= " WHERE s.entity IN (".getEntity($myobjectstatic->element).")";
	//if ($socid)	$sql.= " AND s.rowid = $socid";
	$sql .= " ORDER BY s.tms DESC";
	$sql .= $db->plimit($max, 0);

	$resql = $db->query($sql);
	if ($resql)
	{
		$num = $db->num_rows($resql);
		$i = 0;

		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<th colspan="2">';
		print $langs->trans("BoxTitleLatestModifiedMyObjects", $max);
		print '</th>';
		print '<th class="right">'.$langs->trans("DateModificationShort").'</th>';
		print '</tr>';
		if ($num)
		{
			while ($i < $num)
			{
				$objp = $db->fetch_object($resql);

				$myobjectstatic->id=$objp->rowid;
				$myobjectstatic->ref=$objp->ref;
				$myobjectstatic->label=$objp->label;
				$myobjectstatic->status = $objp->status;

				print '<tr class="oddeven">';
				print '<td class="nowrap">'.$myobjectstatic->getNomUrl(1).'</td>';
				print '<td class="right nowrap">';
				print "</td>";
				print '<td class="right nowrap">'.dol_print_date($db->jdate($objp->tms), 'day')."</td>";
				print '</tr>';
				$i++;
			}

			$db->free($resql);
		} else {
			print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans("None").'</td></tr>';
		}
		print "</table><br>";
	}
}
*/

print '</div></div>';


/*
 * Historique des cheques remis (recus) et emis
 */
print '<div class="fichecenter"><div class="twocolumns">';

// --- Colonne gauche : cheques RECUS (cycle remis a l'encaissement) ---
print '<div class="firstcolumn fichehalfleft boxhalfleft">';
$whereRecu = $entityfilter." AND type = 0 AND status IN (".Cheque::STATUS_REMIS_ENCAISSEMENT.", ".Cheque::STATUS_ENCAISSE.", ".Cheque::STATUS_REJETE.", ".Cheque::STATUS_RELANCE.", ".Cheque::STATUS_IMPAYE.")";
$aggNb = 0; $aggTotal = 0;
$aggr = $db->query("SELECT COUNT(*) as nb, SUM(montant) as total FROM ".$table." WHERE".$whereRecu);
if ($aggr) { $a = $db->fetch_object($aggr); $aggNb = (int) $a->nb; $aggTotal = (float) $a->total; $db->free($aggr); }
$sql = "SELECT rowid, ref, numero_cheque, montant, date_reception, date_echeance, status, tms";
$sql .= " FROM ".$table;
$sql .= " WHERE".$whereRecu;
$sql .= " ORDER BY tms DESC";
$sql .= $db->plimit(15, 0);
$resql = $db->query($sql);
if ($resql) {
	$num = $db->num_rows($resql);
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<th colspan="2">'.$langs->trans("HistoryReceivedCheques").'<span class="badge marginleftonlyshort">'.$aggNb.'</span></th>';
	print '<th class="center">'.$langs->trans("DateEcheance").'</th>';
	print '<th class="right">'.$langs->trans("Amount").'</th>';
	print '<th class="right">'.$langs->trans("Status").'</th>';
	print '</tr>';
	if ($num > 0) {
		while ($obj = $db->fetch_object($resql)) {
			$chequestatic->id = $obj->rowid;
			$chequestatic->ref = $obj->ref;
			$chequestatic->status = $obj->status;
			print '<tr class="oddeven">';
			print '<td class="nowrap" colspan="2">'.$chequestatic->getNomUrl(1).' <span class="opacitymedium">'.dol_escape_htmltag($obj->numero_cheque).'</span></td>';
			print '<td class="center nowrap">'.dol_print_date($db->jdate($obj->date_echeance), 'day').'</td>';
			print '<td class="right nowrap">'.price($obj->montant).'</td>';
			print '<td class="right nowrap">'.$chequestatic->getLibStatut(3).'</td>';
			print '</tr>';
		}
		print '<tr class="liste_total"><td colspan="3">'.$langs->trans("Total").'</td><td class="right">'.price($aggTotal).'</td><td></td></tr>';
	} else {
		print '<tr class="oddeven"><td colspan="5" class="opacitymedium">'.$langs->trans("None").'</td></tr>';
	}
	print '</table>';
	$db->free($resql);
}
print '</div>';

// --- Colonne droite : cheques EMIS (cycle emission / debit) ---
print '<div class="secondcolumn fichehalfright boxhalfright">';
$whereEmis = $entityfilter." AND type = 1 AND status IN (".Cheque::STATUS_EMIS.", ".Cheque::STATUS_DEBITE.", ".Cheque::STATUS_REJETE_ANNULE.")";
$aggNb = 0; $aggTotal = 0;
$aggr = $db->query("SELECT COUNT(*) as nb, SUM(montant) as total FROM ".$table." WHERE".$whereEmis);
if ($aggr) { $a = $db->fetch_object($aggr); $aggNb = (int) $a->nb; $aggTotal = (float) $a->total; $db->free($aggr); }
$sql = "SELECT rowid, ref, numero_cheque, montant, date_emission, date_echeance, status, tms";
$sql .= " FROM ".$table;
$sql .= " WHERE".$whereEmis;
$sql .= " ORDER BY tms DESC";
$sql .= $db->plimit(15, 0);
$resql = $db->query($sql);
if ($resql) {
	$num = $db->num_rows($resql);
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<th colspan="2">'.$langs->trans("HistoryIssuedCheques").'<span class="badge marginleftonlyshort">'.$aggNb.'</span></th>';
	print '<th class="center">'.$langs->trans("DateEcheance").'</th>';
	print '<th class="right">'.$langs->trans("Amount").'</th>';
	print '<th class="right">'.$langs->trans("Status").'</th>';
	print '</tr>';
	if ($num > 0) {
		while ($obj = $db->fetch_object($resql)) {
			$chequestatic->id = $obj->rowid;
			$chequestatic->ref = $obj->ref;
			$chequestatic->status = $obj->status;
			print '<tr class="oddeven">';
			print '<td class="nowrap" colspan="2">'.$chequestatic->getNomUrl(1).' <span class="opacitymedium">'.dol_escape_htmltag($obj->numero_cheque).'</span></td>';
			print '<td class="center nowrap">'.dol_print_date($db->jdate($obj->date_echeance), 'day').'</td>';
			print '<td class="right nowrap">'.price($obj->montant).'</td>';
			print '<td class="right nowrap">'.$chequestatic->getLibStatut(3).'</td>';
			print '</tr>';
		}
		print '<tr class="liste_total"><td colspan="3">'.$langs->trans("Total").'</td><td class="right">'.price($aggTotal).'</td><td></td></tr>';
	} else {
		print '<tr class="oddeven"><td colspan="5" class="opacitymedium">'.$langs->trans("None").'</td></tr>';
	}
	print '</table>';
	$db->free($resql);
}
print '</div>';

print '</div></div>';

// End of page
llxFooter();
$db->close();