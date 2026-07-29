<?php
/* Copyright (C) 2017       Laurent Destailleur      <eldy@users.sourceforge.net>
 * Copyright (C) 2023-2025  Frédéric France          <frederic.france@free.fr>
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
 * \file        class/cheque.class.php
 * \ingroup     gestioncheques
 * \brief       This file is a CRUD class file for Cheque (Create/Read/Update/Delete)
 */

// Put here all includes required by your class file
require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
//require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
//require_once DOL_DOCUMENT_ROOT . '/product/class/product.class.php';

/**
 * Class for Cheque
 */
class Cheque extends CommonObject
{
	/**
	 * @var string 		ID of module.
	 */
	public $module = 'gestioncheques';

	/**
	 * @var string 		ID to identify managed object.
	 */
	public $element = 'cheque';

	/**
	 * @var string		Prefix to check for any trigger code of any business class to prevent bad value for trigger code.
	 * @see CommonTrigger::call_trigger()
	 */
	public $TRIGGER_PREFIX = 'GESTIONCHEQUES_MYOBJECT';	// Will be used to build trgiger keys 'GESTIONCHEQUES_MYOBJECT_MODIFY', ...

	/**
	 * @var string 		Name of table without prefix where object is stored. This is also the key used for extrafields management (so extrafields know the link to the parent table).
	 */
	public $table_element = 'gestioncheques_cheque';

	/**
	 * @var string 		If permission must be checked with hasRight('gestioncheques', 'read') and not hasright('gestioncheques', 'cheque', 'read'), you can uncomment this line
	 */
	//public $element_for_permission = 'gestioncheques';

	/**
	 * @var string 		String with name of icon for cheque. Must be a 'fa-xxx' fontawesome code (or 'fa-xxx_fa_color_size') or 'cheque@gestioncheques' if picto is file 'img/object_cheque.png'.
	 */
	public $picto = 'fa-file';

	/**
	 * @var int<0,1>	Does object support extrafields ? 0=No, 1=Yes
	 */
	public $isextrafieldmanaged = 0;

	/**
	 * @var int<0,1>|string		Does this object support multicompany module ?
	 * 							0=No test on entity, 1=Test with field entity in local table, 'field@table'=Test entity into the field@table (example 'fk_soc@societe')
	 */
	public $ismultientitymanaged = 0;


	// Cycle de vie du cheque recu (encaissement) : DRAFT -> PORTEFEUILLE -> REMIS_ENCAISSEMENT -> ENCAISSE ou REJETE -> RELANCE ou IMPAYE
	// Cycle de vie du cheque emis (decaissement) : DRAFT -> EMIS -> DEBITE ou REJETE_ANNULE
	const STATUS_DRAFT = 0;
	const STATUS_PORTEFEUILLE = 1;
	const STATUS_VALIDATED = 1; // alias conserve pour compatibilite avec les methodes generiques validate()/setDraft()/reopen()
	const STATUS_REMIS_ENCAISSEMENT = 2;
	const STATUS_ENCAISSE = 3;
	const STATUS_REJETE = 4;
	const STATUS_RELANCE = 5;
	const STATUS_IMPAYE = 6;
	const STATUS_CANCELED = 9;
	const STATUS_EMIS = 10;
	const STATUS_DEBITE = 11;
	const STATUS_REJETE_ANNULE = 12;

	/**
	 * Reference de montant utilisee pour autoriser l'encaissement/le debit d'un cheque.
	 * Le montant du cheque doit etre EGAL a ce montant (a 0.01 pres) pour passer a Encaisse/Debite.
	 *   'remain' : reste a payer TTC de la/des facture(s) liee(s)   (defaut, recommande)
	 *   'ttc'    : total TTC de la/des facture(s) liee(s)
	 *   'ht'     : total HT  de la/des facture(s) liee(s)
	 * Pour changer la regle, modifie simplement la valeur ci-dessous.
	 */
	const ENCAISSE_AMOUNT_MODE = 'remain';

	/**
	 *  'type' field format:
	 *  	'integer', 'integer:ObjectClass:PathToClass[:AddCreateButtonOrNot[:Filter[:Sortfield]]]',
	 *  	'select' (list of values are in 'options'. for integer list of values are in 'arrayofkeyval'),
	 *  	'sellist:TableName:LabelFieldName[:KeyFieldName[:KeyFieldParent[:Filter[:CategoryIdType[:CategoryIdList[:SortField]]]]]]',
	 *  	'chkbxlst:...',
	 *  	'varchar(x)',
	 *  	'text', 'text:none', 'html',
	 *   	'double(24,8)', 'real', 'price', 'stock',
	 *  	'date', 'datetime', 'timestamp', 'duration',
	 *  	'boolean', 'checkbox', 'radio', 'array',
	 *  	'email', 'phone', 'url', 'password', 'ip'
	 *		Note: Filter must be a Dolibarr Universal Filter syntax string. Example: "(t.ref:like:'SO-%') or (t.date_creation:<:'20160101') or (t.status:!=:0) or (t.nature:is:NULL)"
	 *  'length' the length of field. Example: 255, '24,8'
	 *  'label' the translation key.
	 *  'langfile' the key of the language file for translation.
	 *  'alias' the alias used into some old hard coded SQL requests
	 *  'picto' is code of a picto to show before value in forms
	 *  'enabled' is a condition when the field must be managed (Example: 1 or 'getDolGlobalInt("MY_SETUP_PARAM")' or 'isModEnabled("multicurrency")' ...)
	 *  'position' is the sort order of field.
	 *  'notnull' is set to 1 if not null in database. Set to -1 if we must set data to null if empty ('' or 0).
	 *  'visible' says if field is visible in list (Examples: 0=Not visible, 1=Visible on list and create/update/view forms, 2=Visible on list only, 3=Visible on create/update/view form only (not list), 4=Visible on list and update/view form (not create). 5=Visible on list and view form (not create/not update). 6=visible on list and update/view form (not update). Using a negative value means field is not shown by default on list but can be selected for viewing)
	 *  'noteditable' says if field is not editable (1 or 0)
	 *  'alwayseditable' says if field can be modified also when status is not draft ('1' or '0')
	 *  'default' is a default value for creation (can still be overwritten by the Setup of Default Values if the field is editable in creation form). Note: If default is set to '(PROV)' and field is 'ref', the default value will be set to '(PROVid)' where id is rowid when a new record is created.
	 *  'index' if we want an index in database.
	 *  'foreignkey'=>'tablename.field' if the field is a foreign key (it is recommended to name the field fk_...).
	 *  'searchall' is 1 if we want to search in this field when making a search from the quick search button.
	 *  'isameasure' must be set to 1 or 2 if field can be used for measure. Field type must be summable like integer or double(24,8). Use 1 in most cases, or 2 if you don't want to see the column total into list (for example for percentage)
	 *  'css' and 'cssview' and 'csslist' is the CSS style to use on field. 'css' is used in creation and update. 'cssview' is used in view mode. 'csslist' is used for columns in lists. For example: 'css'=>'minwidth300 maxwidth500 widthcentpercentminusx', 'cssview'=>'wordbreak', 'csslist'=>'tdoverflowmax200'
	 *  'placeholder' to set the placeholder of a varchar field.
	 *  'help' and 'helplist' is a 'TranslationString' to use to show a tooltip on field. You can also use 'TranslationString:keyfortooltiponlick' for a tooltip on click.
	 *  'showoncombobox' if value of the field must be visible into the label of the combobox that list record
	 *  'disabled' is 1 if we want to have the field locked by a 'disabled' attribute. In most cases, this is never set into the definition of $fields into class, but is set dynamically by some part of code like the constructor of the class.
	 *  'arrayofkeyval' to set a list of values if type is a list of predefined values. For example: array("0"=>"Draft","1"=>"Active","-1"=>"Cancel"). Note that type can be 'integer' or 'varchar'
	 *  'autofocusoncreate' to have field having the focus on a create form. Only 1 field should have this property set to 1.
	 *  'comment' is not used. You can store here any text of your choice. It is not used by application.
	 *	'validate' is 1 if you need to validate the field with $this->validateField(). Need MAIN_ACTIVATE_VALIDATION_RESULT.
	 *  'copytoclipboard' is 1 or 2 to allow to add a picto to copy value into clipboard (1=picto after label, 2=picto after value)
	 *
	 *  Note: To have value dynamic, you can set value to 0 in definition and edit the value on the fly into the constructor.
	 */

	// BEGIN MODULEBUILDER PROPERTIES
	/**
	 * @inheritdoc
	 * Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
	 */
	public $fields = array(
		"rowid" => array("type" => "integer", "label" => "TechnicalID", "enabled" => "1", 'position' => 1, 'notnull' => 1, "visible" => "0", "noteditable" => "1", "index" => "1", "css" => "left", "comment" => "Id"),
		"ref" => array("type" => "varchar(128)", "label" => "Ref", "enabled" => "1", 'position' => 20, 'notnull' => 1, "visible" => "1", "noteditable" => "1", "index" => "1", "searchall" => "1", "validate" => "1", "comment" => "Reference of object"),
		"fk_soc" => array("type" => "integer:Societe:societe/class/societe.class.php:1:((status:=:1) AND (entity:IN:__SHARED_ENTITIES__))", "label" => "ThirdParty", "picto" => "company", "enabled" => "isModEnabled('societe')", 'position' => 50, 'notnull' => -1, "visible" => "1", "index" => "1", "css" => "maxwidth500 widthcentpercentminusxx", "csslist" => "tdoverflowmax150", "help" => "OrganizationEventLinkToThirdParty", "validate" => "1",),
		"tms" => array("type" => "timestamp", "label" => "DateModification", "enabled" => "1", 'position' => 501, 'notnull' => 0, "visible" => "-2",),
		"fk_user_creat" => array("type" => "integer:User:user/class/user.class.php", "label" => "UserAuthor", "picto" => "user", "enabled" => "1", 'position' => 510, 'notnull' => 1, "visible" => "-2", "csslist" => "tdoverflowmax150",),
		"fk_user_modif" => array("type" => "integer:User:user/class/user.class.php", "label" => "UserModif", "picto" => "user", "enabled" => "1", 'position' => 511, 'notnull' => -1, "visible" => "-2", "csslist" => "tdoverflowmax150",),
		"status" => array("type" => "integer", "label" => "Status", "enabled" => "1", 'position' => 2000, 'notnull' => 1, "visible" => "2", "index" => "1", "arrayofkeyval" => array("0" => "ChequeStatusDraft", "1" => "ChequeStatusPortefeuille", "2" => "ChequeStatusRemisEncaissement", "3" => "ChequeStatusEncaisse", "4" => "ChequeStatusRejete", "5" => "ChequeStatusRelance", "6" => "ChequeStatusImpaye", "10" => "ChequeStatusEmis", "11" => "ChequeStatusDebite", "12" => "ChequeStatusRejeteAnnule"), "searchmulti" => 1, "validate" => "1",),
		"type" => array("type" => "integer", "label" => "ChequeType", "enabled" => "1", 'position' => 0, 'notnull' => 1, "visible" => "1", "arrayofkeyval" => array("0" => "ChequeTypeRecu", "1" => "ChequeTypeEmis"),),
		"numero_cheque" => array("type" => "varchar(128)", "label" => "numero_cheque", "enabled" => "1", 'position' => 0, 'notnull' => 1, "visible" => "1",),
		"montant" => array("type" => "double(28,4)", "label" => "montant", "enabled" => "1", 'position' => 0, 'notnull' => 1, "visible" => "1",),
		"date_reception" => array("type" => "date", "label" => "date_reception", "enabled" => "1", 'position' => 0, 'notnull' => 0, "visible" => "1",),
		"banque_emettrice" => array("type" => "varchar(128)", "label" => "banque_emettrice", "enabled" => "1", 'position' => 0, 'notnull' => 0, "visible" => "0",),
		"date_emission" => array("type" => "date", "label" => "date_emission", "enabled" => "1", 'position' => 0, 'notnull' => 0, "visible" => "0",),
		"date_echeance" => array("type" => "date", "label" => "date_echeance", "enabled" => "1", 'position' => 0, 'notnull' => 1, "visible" => "1",),
		"fk_facture" => array("type" => "integer:Facture:compta/facture/class/facture.class.php", "label" => "ChequeFactureClient", "enabled" => "1", 'position' => 60, 'notnull' => 0, "visible" => "0", "help" => "ChequeFactureClientHelp",),
		"fk_facture_fourn" => array("type" => "integer:FactureFournisseur:fourn/class/fournisseur.facture.class.php", "label" => "ChequeFactureFournisseur", "enabled" => "1", 'position' => 61, 'notnull' => 0, "visible" => "0", "help" => "ChequeFactureFournisseurHelp",),
		"fk_account" => array("type" => "integer:account:compta/bank/class/account.class.php", "label" => "fk_account", "enabled" => "1", 'position' => 0, 'notnull' => 0, "visible" => "1",),
		"note_private" => array("type" => "text", "label" => "note_private", "enabled" => "1", 'position' => 0, 'notnull' => 0, "visible" => "0",),
		"date_creation" => array("type" => "datetime", "label" => "date_creation", "enabled" => "1", 'position' => 0, 'notnull' => 1, "visible" => "0", "default" => "now",),
                "entity" => array("type" => "integer", "label" => "Entity", "enabled" => "1", "position" => 1000, "notnull" => 1, "visible" => "0", "default" => "1", "index" => "1"),
	);
	public $rowid;
	public $ref;
	public $fk_soc;
	public $tms;
	public $fk_user_creat;
	public $fk_user_modif;
	public $status;
	public $type;
	public $numero_cheque;
	public $montant;
	public $date_reception;
	public $banque_emettrice;
	public $date_emission;
	public $date_echeance;
	public $fk_facture;
	public $fk_facture_fourn;
	public $fk_account;
	public $note_private;
	public $date_creation;
	// END MODULEBUILDER PROPERTIES


	// If this object has a subtable with lines

	// /**
	//  * @var string    Name of subtable line
	//  */
	// public $table_element_line = 'gestioncheques_chequeline';

	// /**
	//  * @var string    Field name with ID of parent key if this object has a parent, Or Field name of in child tables to link to this record.
	//  */
	// public $fk_element = 'fk_cheque';

	// /**
	//  * @var string    Name of subtable class that manage subtable lines
	//  */
	// public $class_element_line = 'Chequeline';

	// /**
	//  * @var array	List of child tables. To test if we can delete object.
	//  */
	// protected $childtables = array('mychildtable' => array('name'=>'Cheque', 'fk_element'=>'fk_cheque'));

	// /**
	//  * @var array    List of child tables. To know object to delete on cascade.
	//  *               If name matches '@ClassName:FilePathClass:ParentFkFieldName' (the recommended mode) it will
	//  *               call method ClassName->deleteByParentField(parentId, 'ParentFkFieldName') to fetch and delete child object.
	//  *               Using an array like childtables should not be implemented because a child may have other child, so we must only use the method that call deleteByParentField().
	//  */
	// protected $childtablesoncascade = array('gestioncheques_chequedet');

	// /**
	//  * @var ChequeLine[]     Array of subtable lines
	//  */
	// public $lines = array();



	/**
	 * Constructor
	 *
	 * @param	DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		global $langs;

		$this->db = $db;

		if (!getDolGlobalInt('MAIN_SHOW_TECHNICAL_ID') && isset($this->fields['rowid']) && !empty($this->fields['ref'])) {
			$this->fields['rowid']['visible'] = 0;
		}
		if (!isModEnabled('multicompany') && isset($this->fields['entity'])) {
			$this->fields['entity']['enabled'] = 0;
		}

		// Example to show how to set values of fields definition dynamically
		/*if ($user->hasRight('gestioncheques', 'cheque', 'read')) {
			$this->fields['myfield']['visible'] = 1;
			$this->fields['myfield']['noteditable'] = 0;
		}*/

		// Unset fields that are disabled
		foreach ($this->fields as $key => $val) {
			if (isset($val['enabled']) && empty($val['enabled'])) {
				unset($this->fields[$key]);
			}
		}

		// Translate some data of arrayofkeyval
		if (is_object($langs)) {
			foreach ($this->fields as $key => $val) {
				if (!empty($val['arrayofkeyval']) && is_array($val['arrayofkeyval'])) {
					foreach ($val['arrayofkeyval'] as $key2 => $val2) {
						$this->fields[$key]['arrayofkeyval'][$key2] = $langs->trans($val2);
					}
				}
			}
		}
	}

	/**
	 * Create object into database
	 *
	 * @param	User		$user		User that creates
	 * @param	int<0,1> 	$notrigger	0=launch triggers after, 1=disable triggers
	 * @return	int<-1,max>				Return integer <0 if KO, Id of created object if OK
	 */
	public function create(User $user, $notrigger = 0)
{
    global $conf, $langs;

    // G n ration automatique de la r f rence
    if (empty($this->ref)) {

        require_once DOL_DOCUMENT_ROOT.'/custom/gestioncheques/core/modules/gestioncheques/mod_cheque_standard.php';

        $mod = new mod_cheque_standard();

        $this->ref = $mod->getNextValue(null, $this);

        if (empty($this->ref)) {
            $this->error = 'Impossible de g n rer la r f rence du ch que.';
            return -1;
        }
    }

    // Cr ation en base
    $result = $this->createCommon($user, $notrigger);

    if ($result <= 0) {
        return -1;
    }

    return $result;
}
	/**
	 * Clone an object into another one
	 *
	 * @param	User 	$user		User that creates
	 * @param	int 	$fromid		Id of object to clone
	 * @return	self|int<-1,-1>		New object created, <0 if KO
	 */
	public function createFromClone(User $user, $fromid)
	{
		global $langs, $extrafields;
		$error = 0;

		dol_syslog(__METHOD__, LOG_DEBUG);

		$object = new self($this->db);

		$this->db->begin();

		// Load source object
		$result = $object->fetchCommon($fromid);
		if ($result > 0 && !empty($object->table_element_line)) {
			$object->fetchLines();
		}

		// get lines so they will be clone
		//foreach($this->lines as $line)
		//	$line->fetch_optionals();

		// Reset some properties
		unset($object->id);
		unset($object->fk_user_creat);
		unset($object->import_key);

		// Clear fields
		if (property_exists($object, 'ref')) {
			$object->ref = empty($this->fields['ref']['default']) ? "Copy_Of_".$object->ref : $this->fields['ref']['default'];
		}
		if (property_exists($object, 'label')) {
			$object->label = empty($this->fields['label']['default']) ? $langs->trans("CopyOf")." ".$object->label : $this->fields['label']['default'];
		}
		if (property_exists($object, 'status')) {
			$object->status = self::STATUS_DRAFT;
		}
		if (property_exists($object, 'date_creation')) {
			$object->date_creation = dol_now();
		}
		if (property_exists($object, 'date_modification')) {
			$object->date_modification = null;
		}
		// ...
		// Clear extrafields that are unique
		if (is_array($object->array_options) && count($object->array_options) > 0) {
			$extrafields->fetch_name_optionals_label($this->table_element);
			foreach ($object->array_options as $key => $option) {
				$shortkey = preg_replace('/options_/', '', $key);
				if (!empty($extrafields->attributes[$this->table_element]['unique'][$shortkey])) {
					//var_dump($key);
					//var_dump($clonedObj->array_options[$key]); exit;
					unset($object->array_options[$key]);
				}
			}
		}

		// Create clone
		$object->context['createfromclone'] = 'createfromclone';
		$result = $object->createCommon($user);
		if ($result < 0) {
			$error++;
			$this->setErrorsFromObject($object);
		}

		if (!$error) {
			// copy internal contacts
			if ($this->copy_linked_contact($object, 'internal') < 0) {
				$error++;
			}
		}

		if (!$error) {
			// copy external contacts if same company
			if (!empty($object->socid) && ((property_exists($this, 'fk_soc') && ($this->fk_soc == $object->socid)) || (property_exists($this, 'socid') && ($this->socid == $object->socid)))) {	// @phpstan-ignore-line
				if ($this->copy_linked_contact($object, 'external') < 0) {
					$error++;
				}
			}
		}

		unset($object->context['createfromclone']);

		// End
		if (!$error) {
			$this->db->commit();
			return $object;
		} else {
			$this->db->rollback();
			return -1;
		}
	}

	/**
	 * Load object in memory from the database
	 *
	 * @param	int    		$id   			Id object
	 * @param	string 		$ref  			Ref
	 * @param	int<0,1>	$noextrafields	0=Default to load extrafields, 1=No extrafields
	 * @param	int<0,1>	$nolines		0=Default to load lines, 1=No lines
	 * @return	int<-1,1>					Return integer <0 if KO, 0 if not found, >0 if OK
	 */
	public function fetch($id, $ref = null, $noextrafields = 0, $nolines = 0)
	{
		$result = $this->fetchCommon($id, $ref, '', $noextrafields);
		if ($result > 0 && !empty($this->table_element_line) && empty($nolines)) {
			$this->fetchLines($noextrafields);
		}
		return $result;
	}

	/**
	 * Load object lines in memory from the database
	 *
	 * @param	int<0,1>	$noextrafields	0=Default to load extrafields, 1=No extrafields
	 * @return 	int<-1,1>					Return integer <0 if KO, 0 if not found, >0 if OK
	 */
	public function fetchLines($noextrafields = 0)
	{
		$this->lines = array();

		$result = $this->fetchLinesCommon('', $noextrafields);
		return $result;
	}


	/**
	 * Load list of objects in memory from the database.
	 * Using a fetchAll() with limit = 0 is a very bad practice. Instead try to forge yourself an optimized SQL request with
	 * your own loop with start and stop pagination.
	 *
	 * @param	string		$sortorder	Sort Order
	 * @param	string		$sortfield	Sort field
	 * @param	int<0,max>	$limit		Limit the number of lines returned
	 * @param	int<0,max>	$offset		Offset
	 * @param	string		$filter		Filter as an Universal Search string.
	 *                                  Example: '((client:=:1) OR ((client:>=:2) AND (client:<=:3))) AND (client:!=:8) AND (nom:like:'a%')'
	 * @param	string		$filtermode	No longer used
	 * @return	array<int,self>|int<-1,-1>	 <0 if KO, array of pages if OK
	 */
	public function fetchAll($sortorder = '', $sortfield = '', $limit = 1000, $offset = 0, string $filter = '', $filtermode = 'AND')
	{
		dol_syslog(__METHOD__, LOG_DEBUG);

		$records = array();

		$sql = "SELECT ";
		$sql .= $this->getFieldList('t');
		$sql .= " FROM ".$this->db->prefix().$this->table_element." as t";
		if (!empty($this->isextrafieldmanaged) && $this->isextrafieldmanaged == 1) {
			$sql .= " LEFT JOIN ".$this->db->prefix().$this->table_element."_extrafields as te ON te.fk_object = t.rowid";
		}
		if (!empty($this->ismultientitymanaged) && (int) $this->ismultientitymanaged == 1) {
			$sql .= " WHERE t.entity IN (".getEntity($this->element).")";
		} elseif (preg_match('/^\w+@\w+$/', (string) $this->ismultientitymanaged)) {
			$tmparray = explode('@', (string) $this->ismultientitymanaged);
			$sql .= " LEFT JOIN ".$this->db->prefix().$tmparray[1]." as pt ON t.".$this->db->sanitize($tmparray[0])." = pt.rowid";
			$sql .= " WHERE pt.entity IN (".getEntity($this->element).")";
		} else {
			$sql .= " WHERE 1 = 1";
		}

		// Manage filter
		$errormessage = '';
		$sql .= forgeSQLFromUniversalSearchCriteria($filter, $errormessage);
		if ($errormessage) {
			$this->errors[] = $errormessage;
			dol_syslog(__METHOD__.' '.implode(',', $this->errors), LOG_ERR);
			return -1;
		}

		if (!empty($sortfield)) {
			$sql .= $this->db->order($sortfield, $sortorder);
		}
		if (!empty($limit)) {
			$sql .= $this->db->plimit($limit, $offset);
		}

		$resql = $this->db->query($sql);
		if ($resql) {
			$num = $this->db->num_rows($resql);
			$i = 0;
			while ($i < ($limit ? min($limit, $num) : $num)) {
				$obj = $this->db->fetch_object($resql);

				$record = new self($this->db);
				$record->setVarsFromFetchObj($obj);

				if (!empty($record->isextrafieldmanaged)) {
					$record->fetch_optionals();
				}

				$records[$record->id] = $record;

				$i++;
			}
			$this->db->free($resql);

			return $records;
		} else {
			$this->errors[] = 'Error '.$this->db->lasterror();
			dol_syslog(__METHOD__.' '.implode(',', $this->errors), LOG_ERR);

			return -1;
		}
	}

	/**
	 * Update object into database
	 *
	 * @param	User		$user		User that modifies
	 * @param	int<0,1>	$notrigger	0=launch triggers after, 1=disable triggers
	 * @return	int<-1,1>				Return integer <0 if KO, >0 if OK
	 */
	public function update(User $user, $notrigger = 0)
	{
		return $this->updateCommon($user, $notrigger);
	}

	/**
	 * Delete object in database
	 *
	 * @param	User		$user		User that deletes
	 * @param	int<0,1> 	$notrigger	0=launch triggers, 1=disable triggers
	 * @return	int<-1,1>				Return integer <0 if KO, >0 if OK
	 */
	public function delete(User $user, $notrigger = 0)
	{
		return $this->deleteCommon($user, $notrigger);
		//return $this->deleteCommon($user, $notrigger, 1);
	}

	/**
	 *  Delete a line of object in database
	 *
	 *	@param	User		$user		User that delete
	 *  @param	int			$idline		Id of line to delete
	 *  @param	int<0,1>	$notrigger	0=launch triggers after, 1=disable triggers
	 *  @return	int<-2,1>				>0 if OK, <0 if KO
	 */
	public function deleteLine(User $user, $idline, $notrigger = 0)
	{
		if ($this->status < 0) {
			$this->error = 'ErrorDeleteLineNotAllowedByObjectStatus';
			return -2;
		}

		return $this->deleteLineCommon($user, $idline, $notrigger);
	}


	/**
	 *	Validate object
	 *
	 *	@param	User		$user		User making status change
	 *  @param	int<0,1>	$notrigger	1=Does not execute triggers, 0= execute triggers
	 *	@return	int<-1,1>				Return integer <=0 if OK, 0=Nothing done, >0 if KO
	 */
	public function validate($user, $notrigger = 0)
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		$error = 0;

		// Protection
		if ($this->status == self::STATUS_VALIDATED) {
			dol_syslog(get_class($this)."::validate action abandoned: already validated", LOG_WARNING);
			return 0;
		}

		/* if (! ((!getDolGlobalInt('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('gestioncheques', 'cheque', 'write'))
		 || (getDolGlobalInt('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('gestioncheques', 'cheque_advance', 'validate')))
		 {
		 $this->error='NotEnoughPermissions';
		 dol_syslog(get_class($this)."::valid ".$this->error, LOG_ERR);
		 return -1;
		 }*/

		$now = dol_now();

		$this->db->begin();

		// Define new ref
		if (preg_match('/^[\(]?PROV/i', $this->ref) || empty($this->ref)) { // empty should not happened, but when it occurs, the test save life
			$num = $this->getNextNumRef();
		} else {
			$num = (string) $this->ref;
		}
		$this->newref = $num;

		if (!empty($num)) {
			// Validate
			$sql = "UPDATE ".$this->db->prefix().$this->table_element;
			$sql .= " SET ";
			if (!empty($this->fields['ref'])) {
				$sql .= " ref = '".$this->db->escape($num)."',";
			}
			$sql .= " status = ".self::STATUS_VALIDATED;
			if (!empty($this->fields['date_validation'])) {
				$sql .= ", date_validation = '".$this->db->idate($now)."'";
			}
			if (!empty($this->fields['fk_user_valid'])) {
				$sql .= ", fk_user_valid = ".((int) $user->id);
			}
			$sql .= " WHERE rowid = ".((int) $this->id);

			dol_syslog(get_class($this)."::validate()", LOG_DEBUG);
			$resql = $this->db->query($sql);
			if (!$resql) {
				dol_print_error($this->db);
				$this->error = $this->db->lasterror();
				$error++;
			}

			if (!$error && !$notrigger) {
				// Call trigger
				$result = $this->call_trigger('MYOBJECT_VALIDATE', $user);
				if ($result < 0) {
					$error++;
				}
				// End call triggers
			}
		}

		if (!$error) {
			$this->oldref = $this->ref;

			// Rename directory if dir was a temporary ref
			if (preg_match('/^[\(]?PROV/i', $this->ref)) {
				// Now we rename also files into index
				$sql = 'UPDATE '.$this->db->prefix()."ecm_files set filename = CONCAT('".$this->db->escape($this->newref)."', SUBSTR(filename, ".(strlen($this->ref) + 1).")), filepath = 'cheque/".$this->db->escape($this->newref)."'";
				$sql .= " WHERE filename LIKE '".$this->db->escape($this->ref)."%' AND filepath = 'cheque/".$this->db->escape($this->ref)."' and entity = ".$conf->entity;
				$resql = $this->db->query($sql);
				if (!$resql) {
					$error++;
					$this->error = $this->db->lasterror();
				}
				$sql = 'UPDATE '.$this->db->prefix()."ecm_files set filepath = 'cheque/".$this->db->escape($this->newref)."'";
				$sql .= " WHERE filepath = 'cheque/".$this->db->escape($this->ref)."' and entity = ".$conf->entity;
				$resql = $this->db->query($sql);
				if (!$resql) {
					$error++;
					$this->error = $this->db->lasterror();
				}

				// We rename directory ($this->ref = old ref, $num = new ref) in order not to lose the attachments
				$oldref = dol_sanitizeFileName($this->ref);
				$newref = dol_sanitizeFileName($num);
				$dirsource = $conf->gestioncheques->dir_output.'/cheque/'.$oldref;
				$dirdest = $conf->gestioncheques->dir_output.'/cheque/'.$newref;
				if (!$error && file_exists($dirsource)) {
					dol_syslog(get_class($this)."::validate() rename dir ".$dirsource." into ".$dirdest);

					if (@rename($dirsource, $dirdest)) {
						dol_syslog("Rename ok");
						// Rename docs starting with $oldref with $newref
						$listoffiles = dol_dir_list($conf->gestioncheques->dir_output.'/cheque/'.$newref, 'files', 1, '^'.preg_quote($oldref, '/'));
						foreach ($listoffiles as $fileentry) {
							$dirsource = $fileentry['name'];
							$dirdest = preg_replace('/^'.preg_quote($oldref, '/').'/', $newref, $dirsource);
							$dirsource = $fileentry['path'].'/'.$dirsource;
							$dirdest = $fileentry['path'].'/'.$dirdest;
							@rename($dirsource, $dirdest);
						}
					}
				}
			}
		}

		// Set new ref and current status
		if (!$error) {
			$this->ref = $num;
			$this->status = self::STATUS_VALIDATED;
		}

		if (!$error) {
			$this->db->commit();
			return 1;
		} else {
			$this->db->rollback();
			return -1;
		}
	}


	/**
	 *	Set draft status
	 *
	 *	@param	User		$user		Object user that modify
	 *  @param	int<0,1>	$notrigger	1=Does not execute triggers, 0=Execute triggers
	 *	@return	int<0,1>				Return integer <0 if KO, >0 if OK
	 */
	public function setDraft($user, $notrigger = 0)
	{
		// Protection
		if ($this->status <= self::STATUS_DRAFT) {
			return 0;
		}

		/* if (! ((!getDolGlobalInt('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('gestioncheques','write'))
		 || (getDolGlobalInt('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('gestioncheques','gestioncheques_advance','validate'))))
		 {
		 $this->error='Permission denied';
		 return -1;
		 }*/

		return $this->setStatusCommon($user, self::STATUS_DRAFT, $notrigger, 'GESTIONCHEQUES_MYOBJECT_UNVALIDATE');
	}

	/**
	 *	Set cancel status
	 *
	 *	@param	User		$user		Object user that modify
	 *  @param	int<0,1>	$notrigger	1=Does not execute triggers, 0=Execute triggers
	 *	@return	int<-1,1>				Return integer <0 if KO, 0=Nothing done, >0 if OK
	 */
	public function cancel($user, $notrigger = 0)
	{
		// Protection
		if ($this->status != self::STATUS_VALIDATED) {
			return 0;
		}

		/* if (! ((!getDolGlobalInt('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('gestioncheques','write'))
		 || (getDolGlobalInt('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('gestioncheques','gestioncheques_advance','validate'))))
		 {
		 $this->error='Permission denied';
		 return -1;
		 }*/

		return $this->setStatusCommon($user, self::STATUS_CANCELED, $notrigger, 'GESTIONCHEQUES_MYOBJECT_CANCEL');
	}

	/**
	 *	Set back to validated status
	 *
	 *	@param	User		$user			Object user that modify
	 *  @param	int<0,1>	$notrigger		1=Does not execute triggers, 0=Execute triggers
	 *	@return	int<-1,1>					Return integer <0 if KO, 0=Nothing done, >0 if OK
	 */
	public function reopen($user, $notrigger = 0)
	{
		// Protection
		if ($this->status == self::STATUS_VALIDATED) {
			return 0;
		}

		/*if (! ((!getDolGlobalInt('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('gestioncheques','write'))
		 || (getDolGlobalInt('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('gestioncheques','gestioncheques_advance','validate'))))
		 {
		 $this->error='Permission denied';
		 return -1;
		 }*/

		return $this->setStatusCommon($user, self::STATUS_VALIDATED, $notrigger, 'GESTIONCHEQUES_MYOBJECT_REOPEN');
	}

	/**
	 * Verifie les regles metier avant un changement de statut (independant du cycle de vie)
	 *
	 * @param	int	$newStatus	Nouveau statut demande
	 * @return	bool			true si OK, false si une regle bloque (motif dans $this->error)
	 */
	protected function checkBusinessRules($newStatus)
	{
		// Le montant doit toujours etre superieur a 0
		if ((float) $this->montant <= 0) {
			$this->error = "Le montant du cheque doit etre superieur a 0";
			return false;
		}

		// Avant remise a l'encaissement (cheque recu) ou emission (cheque emis) : numero et compte obligatoires
		if ($newStatus == self::STATUS_REMIS_ENCAISSEMENT || $newStatus == self::STATUS_EMIS) {
			if (empty($this->numero_cheque)) {
				$this->error = "Le numero de cheque est obligatoire pour cette action";
				return false;
			}
			if (empty($this->fk_account) || (int) $this->fk_account <= 0) {
				$this->error = "Le compte bancaire est obligatoire pour cette action";
				return false;
			}
		}

		// Impossible d'encaisser ou de debiter avant la date d'echeance
		if ($newStatus == self::STATUS_ENCAISSE || $newStatus == self::STATUS_DEBITE) {
			if (!empty($this->date_echeance) && $this->date_echeance > dol_now()) {
				$this->error = "Impossible d'encaisser/debiter avant la date d'echeance (".dol_print_date($this->date_echeance, 'day').")";
				return false;
			}

			// Regle metier : on ne peut encaisser/debiter que si le montant du cheque
			// est EXACTEMENT egal au montant de reference des factures liees (voir ENCAISSE_AMOUNT_MODE).
			$invoices = $this->getLinkedInvoices();
			if (empty($invoices['customer']) && empty($invoices['supplier'])) {
				$this->error = "Aucune facture liee a ce cheque. Liez une facture avant l'encaissement/debit.";
				return false;
			}

			// Controle de l'etat de chaque facture liee (brouillon / deja payee / mauvais tiers)
			foreach (array_merge(array_values($invoices['customer']), array_values($invoices['supplier'])) as $fac) {
				// Facture non validee (brouillon) : impossible d'enregistrer un paiement
				if (isset($fac->statut) && (int) $fac->statut == 0) {
					$this->error = "La facture liee ".$fac->ref." est en brouillon. Validez-la avant l'encaissement.";
					return false;
				}
				// Facture deja reglee integralement
				$remain = method_exists($fac, 'getRemainToPay') ? (float) $fac->getRemainToPay() : null;
				if ($remain !== null && $remain <= 0) {
					$this->error = "La facture liee ".$fac->ref." est deja reglee integralement.";
					return false;
				}
				// La facture doit appartenir au tiers du cheque (si un tiers est renseigne)
				if (!empty($this->fk_soc) && (int) $this->fk_soc > 0 && !empty($fac->socid) && (int) $fac->socid != (int) $this->fk_soc) {
					$this->error = "La facture liee ".$fac->ref." n'appartient pas au tiers du cheque.";
					return false;
				}
			}

			$invoiceAmount = $this->getLinkedInvoiceAmount();
			// Comparaison a 0.01 pres pour eviter les erreurs d'arrondi sur les doubles
			if (abs((float) price2num($this->montant) - (float) price2num($invoiceAmount)) >= 0.01) {
				$this->error = "Le montant du cheque (".price($this->montant).") doit etre egal au montant attendu des factures liees (".price($invoiceAmount).")";
				return false;
			}
		}

		return true;
	}

	/**
	 * Retourne la liste des factures liees au cheque via le bloc de liaison natif ("Lie a",
	 * table llx_element_element), avec repli sur les colonnes fk_facture / fk_facture_fourn.
	 * Cle 'customer'   : factures client   (element 'facture')
	 * Cle 'supplier'   : factures fournisseur (element 'invoice_supplier')
	 *
	 * @return	array	array('customer' => array(Facture...), 'supplier' => array(FactureFournisseur...))
	 */
	public function getLinkedInvoices()
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';

		$result = array('customer' => array(), 'supplier' => array());

		// 1. Liens natifs (element_element)
		$this->fetchObjectLinked();
		if (!empty($this->linkedObjects['facture'])) {
			foreach ($this->linkedObjects['facture'] as $fac) {
				$result['customer'][$fac->id] = $fac;
			}
		}
		if (!empty($this->linkedObjects['invoice_supplier'])) {
			foreach ($this->linkedObjects['invoice_supplier'] as $fac) {
				$result['supplier'][$fac->id] = $fac;
			}
		}

		// 2. Repli sur les anciennes colonnes si aucun lien natif
		if (empty($result['customer']) && !empty($this->fk_facture) && (int) $this->fk_facture > 0) {
			$facture = new Facture($this->db);
			if ($facture->fetch((int) $this->fk_facture) > 0) {
				$result['customer'][$facture->id] = $facture;
			}
		}
		if (empty($result['supplier']) && !empty($this->fk_facture_fourn) && (int) $this->fk_facture_fourn > 0) {
			$facfourn = new FactureFournisseur($this->db);
			if ($facfourn->fetch((int) $this->fk_facture_fourn) > 0) {
				$result['supplier'][$facfourn->id] = $facfourn;
			}
		}

		return $result;
	}

	/**
	 * Retourne le montant d'une facture selon le mode de reference configure (ENCAISSE_AMOUNT_MODE).
	 *
	 * @param	Facture|FactureFournisseur	$fac	Facture (client ou fournisseur)
	 * @return	float								Montant HT, TTC ou reste a payer
	 */
	protected function getInvoiceReferenceAmount($fac)
	{
		switch (self::ENCAISSE_AMOUNT_MODE) {
			case 'ht':
				return (float) $fac->total_ht;
			case 'ttc':
				return (float) $fac->total_ttc;
			case 'remain':
			default:
				// Reste a payer TTC (total TTC - paiements deja enregistres)
				if (method_exists($fac, 'getRemainToPay')) {
					$remain = $fac->getRemainToPay();
					if ($remain !== '' && $remain !== null) {
						return (float) $remain;
					}
				}
				// Repli : total TTC - somme des paiements
				$paid = 0;
				if (method_exists($fac, 'getSommePaiement')) {
					$paid = (float) $fac->getSommePaiement();
				}
				return (float) $fac->total_ttc - $paid;
		}
	}

	/**
	 * Retourne le montant attendu du cheque (somme des montants de reference des factures liees,
	 * client + fournisseur), ou null si aucune facture n'est liee.
	 *
	 * @return	float|null	Montant attendu, ou null si aucune facture liee
	 */
	public function getLinkedInvoiceAmount()
	{
		$invoices = $this->getLinkedInvoices();
		if (empty($invoices['customer']) && empty($invoices['supplier'])) {
			return null;
		}
		$total = 0;
		foreach ($invoices['customer'] as $fac) {
			$total += $this->getInvoiceReferenceAmount($fac);
		}
		foreach ($invoices['supplier'] as $fac) {
			$total += $this->getInvoiceReferenceAmount($fac);
		}
		return $total;
	}

	/**
	 * Enregistre un vrai paiement Dolibarr sur la facture liee lors de l'encaissement/debit,
	 * et cree l'ecriture bancaire correspondante sur le compte du cheque (fk_account).
	 * Cheque recu (type=0)  -> paiement client   (Paiement)     sur la facture client
	 * Cheque emis  (type=1) -> paiement fournisseur (PaiementFourn) sur la facture fournisseur
	 *
	 * A appeler APRES le passage au statut Encaisse/Debite (les regles metier ont deja
	 * garanti que la facture existe et que les montants sont egaux).
	 *
	 * @param	User	$user	Utilisateur qui fait l'action
	 * @return	int				>0 = id du paiement cree, 0 = rien a faire, <0 = erreur (motif dans $this->error)
	 */
	public function recordInvoicePayment($user)
	{
		global $conf, $langs;

		$amount = (float) price2num($this->montant);
		if ($amount <= 0) {
			$this->error = "Montant du cheque invalide pour l'enregistrement du paiement";
			return -1;
		}
		if (empty($this->fk_account) || (int) $this->fk_account <= 0) {
			$this->error = "Compte bancaire manquant pour l'enregistrement du paiement";
			return -1;
		}

		$invoices = $this->getLinkedInvoices();
		if (empty($invoices['customer']) && empty($invoices['supplier'])) {
			$this->error = "Aucune facture liee a ce cheque";
			return -1;
		}

		$now = dol_now();
		$datepaye = !empty($this->date_echeance) ? $this->date_echeance : $now;
		$paymentTypeId = dol_getIdFromCode($this->db, 'CHQ', 'c_paiement', 'code', 'id');
		$createdPayments = 0;

		$this->db->begin();

		// -------- Factures client : paiement client (Paiement) --------
		if (!empty($invoices['customer'])) {
			require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';

			$amounts = array();
			foreach ($invoices['customer'] as $fac) {
				$amounts[$fac->id] = (float) price2num($fac->total_ttc);
			}

			$paiement = new Paiement($this->db);
			$paiement->datepaye     = $datepaye;
			$paiement->amounts      = $amounts;
			$paiement->paiementid   = $paymentTypeId;
			$paiement->paiementcode = 'CHQ';
			$paiement->num_payment  = $this->numero_cheque;
			$paiement->note_private = "Encaissement automatique du cheque ".$this->ref;

			$paymentId = $paiement->create($user, 1);
			if ($paymentId < 0) {
				$this->error = $paiement->error ? $paiement->error : "Echec creation du paiement client";
				$this->db->rollback();
				return -1;
			}
			if (isModEnabled('banque')) {
				$resbank = $paiement->addPaymentToBank($user, 'payment', '(CustomerInvoicePayment)', (int) $this->fk_account, '', '');
				if ($resbank < 0) {
					$this->error = $paiement->error ? $paiement->error : "Echec de l'ecriture bancaire";
					$this->db->rollback();
					return -1;
				}
			}
			$createdPayments++;
		}

		// -------- Factures fournisseur : paiement fournisseur (PaiementFourn) --------
		if (!empty($invoices['supplier'])) {
			require_once DOL_DOCUMENT_ROOT.'/fourn/class/paiementfourn.class.php';

			$amounts = array();
			foreach ($invoices['supplier'] as $fac) {
				$amounts[$fac->id] = (float) price2num($fac->total_ttc);
			}

			$paiementfourn = new PaiementFourn($this->db);
			$paiementfourn->datepaye     = $datepaye;
			$paiementfourn->amounts      = $amounts;
			$paiementfourn->paiementid   = $paymentTypeId;
			$paiementfourn->paiementcode = 'CHQ';
			$paiementfourn->num_payment  = $this->numero_cheque;
			$paiementfourn->note_private = "Decaissement automatique du cheque ".$this->ref;

			$paymentId = $paiementfourn->create($user);
			if ($paymentId < 0) {
				$this->error = $paiementfourn->error ? $paiementfourn->error : "Echec creation du paiement fournisseur";
				$this->db->rollback();
				return -1;
			}
			if (isModEnabled('banque')) {
				$resbank = $paiementfourn->addPaymentToBank($user, 'payment_supplier', '(SupplierInvoicePayment)', (int) $this->fk_account, '', '');
				if ($resbank < 0) {
					$this->error = $paiementfourn->error ? $paiementfourn->error : "Echec de l'ecriture bancaire";
					$this->db->rollback();
					return -1;
				}
			}
			$createdPayments++;
		}

		$this->db->commit();
		return $createdPayments;
	}

	/**
	 * Change le statut du cheque en verifiant que la transition est autorisee (cycle de vie)
	 * ET que les regles metier sont respectees (montant, numero, compte, date d'echeance...)
	 *
	 * @param	User	$user		Utilisateur qui fait l'action
	 * @param	int		$newStatus	Nouveau statut demande
	 * @return	int					1 si OK, -1 si transition interdite / regle non respectee / erreur SQL
	 */
	public function changeStatus(User $user, $newStatus)
	{
		// Transitions autorisees depuis chaque statut (hors Brouillon, traite a part car il depend du type)
		$allowedTransitions = array(
			self::STATUS_PORTEFEUILLE        => array(self::STATUS_REMIS_ENCAISSEMENT),
			self::STATUS_REMIS_ENCAISSEMENT  => array(self::STATUS_ENCAISSE, self::STATUS_REJETE),
			self::STATUS_REJETE              => array(self::STATUS_RELANCE, self::STATUS_IMPAYE),
			self::STATUS_RELANCE             => array(self::STATUS_REMIS_ENCAISSEMENT),
			self::STATUS_EMIS                => array(self::STATUS_DEBITE, self::STATUS_REJETE_ANNULE),
		);

		$currentStatus = (int) $this->status;
		$newStatus = (int) $newStatus;

		// 1. Verification de la transition (cycle de vie)
		if ($newStatus == self::STATUS_DRAFT) {
			// Reinitialisation volontaire (bouton "Mettre par defaut") : autorisee depuis n'importe quel statut
			// On ne fait rien ici, la transition est toujours permise vers Brouillon.
		} elseif ($currentStatus == self::STATUS_DRAFT) {
			// Depuis Brouillon, la cible autorisee depend du type de cheque : 0=Recu, 1=Emis
			if ((int) $this->type == 0 && $newStatus != self::STATUS_PORTEFEUILLE) {
				$this->error = "Transition non autorisee depuis Brouillon pour un cheque recu (seule 'Mettre en portefeuille' est possible)";
				return -1;
			}
			if ((int) $this->type == 1 && $newStatus != self::STATUS_EMIS) {
				$this->error = "Transition non autorisee depuis Brouillon pour un cheque emis (seule 'Emettre' est possible)";
				return -1;
			}
		} elseif (!isset($allowedTransitions[$currentStatus]) || !in_array($newStatus, $allowedTransitions[$currentStatus])) {
			$currentLabel = isset($this->fields['status']['arrayofkeyval'][$currentStatus]) ? $this->fields['status']['arrayofkeyval'][$currentStatus] : $currentStatus;
			$newLabel = isset($this->fields['status']['arrayofkeyval'][$newStatus]) ? $this->fields['status']['arrayofkeyval'][$newStatus] : $newStatus;
			$this->error = "Transition non autorisee du statut '".$currentLabel."' vers '".$newLabel."'";
			return -1;
		}

		// 2. Verification des regles metier
		if (!$this->checkBusinessRules($newStatus)) {
			return -1;
		}

		// 3. Mise a jour en base
		$sql = "UPDATE ".$this->db->prefix().$this->table_element;
		$sql .= " SET status = ".$newStatus;
		if (!empty($this->fields['fk_user_modif'])) {
			$sql .= ", fk_user_modif = ".((int) $user->id);
		}
		$sql .= " WHERE rowid = ".((int) $this->id);

		dol_syslog(get_class($this)."::changeStatus()", LOG_DEBUG);
		$resql = $this->db->query($sql);

		if ($resql) {
			$this->status = $newStatus;
			return 1;
		} else {
			$this->error = $this->db->lasterror();
			return -1;
		}
	}

	/**
	 * getTooltipContentArray
	 *
	 * @param	array<string,string> 	$params 	Params to construct tooltip data
	 * @since 	v18
	 * @return	array{optimize?:string,picto?:string,ref?:string}
	 */
	public function getTooltipContentArray($params)
	{
		global $langs;

		$datas = [];

		if (getDolGlobalInt('MAIN_OPTIMIZEFORTEXTBROWSER')) {
			return ['optimize' => $langs->trans("ShowCheque")];
		}
		$datas['picto'] = img_picto('', $this->picto).' <u>'.$langs->trans("Cheque").'</u>';
		if (isset($this->status)) {
			$datas['picto'] .= ' '.$this->getLibStatut(5);
		}
		if (property_exists($this, 'ref')) {
			$datas['ref'] = '<br><b>'.$langs->trans('Ref').':</b> '.$this->ref;
		}
		if (property_exists($this, 'label')) {
			$datas['label'] = '<br>'.$langs->trans('Label').':</b> '.$this->label;
		}

		return $datas;
	}

	/**
	 *  Return a link to the object card (with optionally the picto)
	 *
	 *  @param	int     $withpicto                  Include picto in link (0=No picto, 1=Include picto into link, 2=Only picto)
	 *  @param	string  $option                     On what the link point to ('nolink', ...)
	 *  @param	int     $notooltip                  1=Disable tooltip
	 *  @param	string  $morecss                    Add more css on link
	 *  @param	int     $save_lastsearch_value      -1=Auto, 0=No save of lastsearch_values when clicking, 1=Save lastsearch_values whenclicking
	 *  @return	string                              String with URL
	 */
	public function getNomUrl($withpicto = 0, $option = '', $notooltip = 0, $morecss = '', $save_lastsearch_value = -1)
	{
		global $conf, $langs, $hookmanager;

		if (!empty($conf->dol_no_mouse_hover)) {
			$notooltip = 1; // Force disable tooltips
		}

		$result = '';
		$params = [
			'id' => (string) $this->id,
			'objecttype' => $this->element.($this->module ? '@'.$this->module : ''),
			'option' => $option,
		];
		$classfortooltip = 'classfortooltip';
		$dataparams = '';
		if (getDolGlobalInt('MAIN_ENABLE_AJAX_TOOLTIP')) {
			$classfortooltip = 'classforajaxtooltip';
			$dataparams = ' data-params="'.dol_escape_htmltag(json_encode($params)).'"';
			$label = '';
		} else {
			$label = implode($this->getTooltipContentArray($params));
		}

		$baseurl = dol_buildpath('/gestioncheques/cheque_card.php', 1);
		$query = ['id' => $this->id];
		if ($option !== 'nolink') {
			// Add param to save lastsearch_values or not
			$add_save_lastsearch_values = ($save_lastsearch_value == 1 ? 1 : 0);
			if ($save_lastsearch_value == -1 && isset($_SERVER["PHP_SELF"]) && preg_match('/list\.php/', $_SERVER["PHP_SELF"])) {
				$add_save_lastsearch_values = 1;
			}
			if ($add_save_lastsearch_values) {
				$query = array_merge($query, ['save_lastsearch_values' => 1]);
			}
		}
		$url = dolBuildUrl($baseurl, $query);

		$linkclose = '';
		if (empty($notooltip)) {
			if (getDolGlobalInt('MAIN_OPTIMIZEFORTEXTBROWSER')) {
				$label = $langs->trans("ShowCheque");
				$linkclose .= ' alt="'.dolPrintHTMLForAttribute($label).'"';
			}
			$linkclose .= ($label ? ' title="'.dolPrintHTMLForAttribute($label).'"' : ' title="tocomplete"');
			$linkclose .= $dataparams.' class="'.$classfortooltip.($morecss ? ' '.$morecss : '').'"';
		} else {
			$linkclose = ($morecss ? ' class="'.$morecss.'"' : '');
		}

		if ($option == 'nolink') {
			$linkstart = '<span';
		} else {
			$linkstart = '<a href="'.$url.'"';
		}
		$linkstart .= $linkclose.'>';
		if ($option == 'nolink') {
			$linkend = '</span>';
		} else {
			$linkend = '</a>';
		}

		$result .= $linkstart;

		if (empty($this->showphoto_on_popup)) {
			if ($withpicto) {
				$result .= img_object(($notooltip ? '' : $label), ($this->picto ? $this->picto : 'generic'), (($withpicto != 2) ? 'class="paddingright"' : ''), 0, 0, $notooltip ? 0 : 1);
			}
		} else {
			if ($withpicto) {
				require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

				list($class, $module) = explode('@', $this->picto);
				$upload_dir = $conf->$module->multidir_output[$conf->entity]."/$class/".dol_sanitizeFileName($this->ref);
				$filearray = dol_dir_list($upload_dir, "files");
				$filename = $filearray[0]['name'];
				if (!empty($filename)) {
					$pospoint = strpos($filearray[0]['name'], '.');

					$pathtophoto = $class.'/'.$this->ref.'/thumbs/'.substr($filename, 0, $pospoint).'_mini'.substr($filename, $pospoint);
					if (!getDolGlobalString(strtoupper($module.'_'.$class).'_FORMATLISTPHOTOSASUSERS')) {
						$result .= '<div class="floatleft inline-block valignmiddle divphotoref"><div class="photoref"><img class="photo'.$module.'" alt="No photo" border="0" src="'.DOL_URL_ROOT.'/viewimage.php?modulepart='.$module.'&entity='.$conf->entity.'&file='.urlencode($pathtophoto).'"></div></div>';
					} else {
						$result .= '<div class="floatleft inline-block valignmiddle divphotoref"><img class="photouserphoto userphoto" alt="No photo" border="0" src="'.DOL_URL_ROOT.'/viewimage.php?modulepart='.$module.'&entity='.$conf->entity.'&file='.urlencode($pathtophoto).'"></div>';
					}

					$result .= '</div>';
				} else {
					$result .= img_object(($notooltip ? '' : $label), ($this->picto ? $this->picto : 'generic'), ($notooltip ? (($withpicto != 2) ? 'class="paddingright"' : '') : 'class="'.(($withpicto != 2) ? 'paddingright ' : '').'"'), 0, 0, $notooltip ? 0 : 1);
				}
			}
		}

		if ($withpicto != 2) {
			$result .= $this->ref;
		}

		$result .= $linkend;
		//if ($withpicto != 2) $result.=(($addlabel && $this->label) ? $sep . dol_trunc($this->label, ($addlabel > 1 ? $addlabel : 0)) : '');

		global $action, $hookmanager;
		$hookmanager->initHooks(array($this->element.'dao'));
		$parameters = array('id' => $this->id, 'getnomurl' => &$result);
		$reshook = $hookmanager->executeHooks('getNomUrl', $parameters, $this, $action); // Note that $action and $object may have been modified by some hooks
		if ($reshook > 0) {
			$result = $hookmanager->resPrint;
		} else {
			$result .= $hookmanager->resPrint;
		}

		return $result;
	}

	/**
	 *	Return a thumb for kanban views
	 *
	 *	@param	string	    			$option		Where point the link (0=> main card, 1,2 => shipment, 'nolink'=>No link)
	 *  @param	?array<string,mixed>	$arraydata	Array of data
	 *  @return	string								HTML Code for Kanban thumb.
	 */
	public function getKanbanView($option = '', $arraydata = null)
	{
		global $conf, $langs;

		$selected = (empty($arraydata['selected']) ? 0 : $arraydata['selected']);

		$return = '<div class="box-flex-item box-flex-grow-zero">';
		$return .= '<div class="info-box info-box-sm">';
		$return .= '<span class="info-box-icon bg-infobox-action">';
		$return .= img_picto('', $this->picto);
		$return .= '</span>';
		$return .= '<div class="info-box-content">';
		$return .= '<span class="info-box-ref inline-block tdoverflowmax150 valignmiddle">'.(method_exists($this, 'getNomUrl') ? $this->getNomUrl() : $this->ref).'</span>';
		if ($selected >= 0) {
			$return .= '<input id="cb'.$this->id.'" class="flat checkforselect fright" type="checkbox" name="toselect[]" value="'.$this->id.'"'.($selected ? ' checked="checked"' : '').'>';
		}
		if (property_exists($this, 'label')) {
			$return .= ' <div class="inline-block opacitymedium valignmiddle tdoverflowmax100">'.$this->label.'</div>';
		}
		if (property_exists($this, 'thirdparty') && is_object($this->thirdparty)) {
			$return .= '<br><div class="info-box-ref tdoverflowmax150">'.$this->thirdparty->getNomUrl(1).'</div>';
		}
		if (property_exists($this, 'amount')) {
			$return .= '<br>';
			$return .= '<span class="info-box-label amount">'.price($this->amount, 0, $langs, 1, -1, -1, $conf->currency).'</span>';
		}
		if (method_exists($this, 'getLibStatut')) {
			$return .= '<br><div class="info-box-status">'.$this->getLibStatut(3).'</div>';
		}
		$return .= '</div>';
		$return .= '</div>';
		$return .= '</div>';

		return $return;
	}

	/**
	 *  Return the label of the status
	 *
	 *  @param	int<0,6>	$mode          0=long label, 1=short label, 2=Picto + short label, 3=Picto, 4=Picto + long label, 5=Short label + Picto, 6=Long label + Picto
	 *  @return	string 			       Label of status
	 */
	public function getLabelStatus($mode = 0)
	{
		return $this->LibStatut($this->status, $mode);
	}

	/**
	 *  Return the label of the status
	 *
	 *  @param	int<0,6>	$mode	0=long label, 1=short label, 2=Picto + short label, 3=Picto, 4=Picto + long label, 5=Short label + Picto, 6=Long label + Picto
	 *  @return	string				Label of status
	 */
	public function getLibStatut($mode = 0)
	{
		return $this->LibStatut($this->status, $mode);
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *  Return the label of a given status
	 *
	 *  @param	int			$status		Id status
	 *  @param	int<0,6>	$mode		0=long label, 1=short label, 2=Picto + short label, 3=Picto, 4=Picto + long label, 5=Short label + Picto, 6=Long label + Picto
	 *  @return	string					Label of status
	 */
	public function LibStatut($status, $mode = 0)
	{
		// phpcs:enable
		if (is_null($status)) {
			return '';
		}

		$paramsBadge = array('badgeParams' => array('attr' => array(
			'data-status-element' => $this->element,
			'data-status' => (int) $status
		)));

		if (empty($this->labelStatus) || empty($this->labelStatusShort)) {
			global $langs;
			$langs->load("gestioncheques@gestioncheques");

			// Hardcoded labels (used if the translation key below is missing from the .lang file)
			$fallback = array(
				self::STATUS_DRAFT              => 'Brouillon',
				self::STATUS_PORTEFEUILLE       => 'En portefeuille',
				self::STATUS_REMIS_ENCAISSEMENT => "Remis à l'encaissement",
				self::STATUS_ENCAISSE           => 'Encaissé',
				self::STATUS_REJETE             => 'Rejeté',
				self::STATUS_RELANCE            => 'Relancé',
				self::STATUS_IMPAYE             => 'Impayé',
				self::STATUS_CANCELED           => 'Rejeté/Annulé',
				self::STATUS_EMIS               => 'Émis',
				self::STATUS_DEBITE             => 'Débité',
				self::STATUS_REJETE_ANNULE      => 'Rejeté/Annulé',
			);
			$translationkeys = array(
				self::STATUS_DRAFT              => 'ChequeStatusDraft',
				self::STATUS_PORTEFEUILLE       => 'ChequeStatusPortefeuille',
				self::STATUS_REMIS_ENCAISSEMENT => 'ChequeStatusRemisEncaissement',
				self::STATUS_ENCAISSE           => 'ChequeStatusEncaisse',
				self::STATUS_REJETE             => 'ChequeStatusRejete',
				self::STATUS_RELANCE            => 'ChequeStatusRelance',
				self::STATUS_IMPAYE             => 'ChequeStatusImpaye',
				self::STATUS_CANCELED           => 'ChequeStatusRejeteAnnule',
				self::STATUS_EMIS               => 'ChequeStatusEmis',
				self::STATUS_DEBITE             => 'ChequeStatusDebite',
				self::STATUS_REJETE_ANNULE      => 'ChequeStatusRejeteAnnule',
			);
			foreach ($translationkeys as $st => $key) {
				$translated = $langs->transnoentitiesnoconv($key);
				// If the key is not found in the .lang file, Dolibarr's trans() returns the key itself
				$this->labelStatus[$st] = ($translated == $key) ? $fallback[$st] : $translated;
			}
			$this->labelStatusShort = $this->labelStatus;
		}

		// Map each custom status to one of Dolibarr's predefined status colors (status0 to status9)
		$statusTypeMap = array(
			self::STATUS_DRAFT              => 'status0', // grey
			self::STATUS_PORTEFEUILLE       => 'status1', // blue
			self::STATUS_REMIS_ENCAISSEMENT => 'status3', // orange / in progress
			self::STATUS_ENCAISSE           => 'status4', // green / success
			self::STATUS_REJETE             => 'status9', // red
			self::STATUS_RELANCE            => 'status3', // orange / in progress
			self::STATUS_IMPAYE             => 'status8', // red / warning
			self::STATUS_CANCELED           => 'status6',
			self::STATUS_EMIS               => 'status1', // blue
			self::STATUS_DEBITE             => 'status4', // green / success
			self::STATUS_REJETE_ANNULE      => 'status9', // red
		);
		$statusType = isset($statusTypeMap[$status]) ? $statusTypeMap[$status] : 'status0';

		return dolGetStatus((empty($this->labelStatus[$status]) ? '' : $this->labelStatus[$status]), (empty($this->labelStatusShort[$status]) ? '' : $this->labelStatusShort[$status]), '', $statusType, $mode, '', $paramsBadge);
	}

	/**
	 *	Load the info information in the object
	 *
	 *	@param	int		$id       Id of object
	 *	@return	void
	 */
	public function info($id)
	{
		$sql = "SELECT t.rowid, t.date_creation as datec";
		if (!empty($this->isextrafieldmanaged) && $this->isextrafieldmanaged == 1) {
			$sql .= ", GREATEST(t.tms, te.tms) as datem";
		} else {
			$sql .= ", t.tms as datem";
		}
		if (!empty($this->fields['date_validation'])) {
			$sql .= ", t.date_validation as datev";
		}
		if (!empty($this->fields['fk_user_creat'])) {
			$sql .= ", t.fk_user_creat";
		}
		if (!empty($this->fields['fk_user_modif'])) {
			$sql .= ", t.fk_user_modif";
		}
		if (!empty($this->fields['fk_user_valid'])) {
			$sql .= ", t.fk_user_valid";
		}
		$sql .= " FROM ".$this->db->prefix().$this->table_element." as t";
		if (!empty($this->isextrafieldmanaged) && $this->isextrafieldmanaged == 1) {
			$sql .= " LEFT JOIN ".$this->db->prefix().$this->table_element."_extrafields as te ON te.fk_object = t.rowid";
		}
		$sql .= " WHERE t.rowid = ".((int) $id);

		$result = $this->db->query($sql);
		if ($result) {
			if ($this->db->num_rows($result)) {
				$obj = $this->db->fetch_object($result);

				$this->id = $obj->rowid;

				if (!empty($this->fields['fk_user_creat'])) {
					$this->user_creation_id = $obj->fk_user_creat;
				}
				if (!empty($this->fields['fk_user_modif'])) {
					$this->user_modification_id = $obj->fk_user_modif;
				}
				if (!empty($this->fields['fk_user_valid'])) {
					$this->user_validation_id = $obj->fk_user_valid;
				}
				$this->date_creation = $this->db->jdate($obj->datec);
				$this->date_modification = empty($obj->datem) ? '' : $this->db->jdate($obj->datem);
				if (!empty($obj->datev)) {
					$this->date_validation = empty($obj->datev) ? '' : $this->db->jdate($obj->datev);
				}
			}

			$this->db->free($result);
		} else {
			dol_print_error($this->db);
		}
	}

	/**
	 * Initialize object with example values
	 * Id must be 0 if object instance is a specimen
	 *
	 * @return	int
	 */
	public function initAsSpecimen()
	{
		// Set here init that are not commonf fields
		// $this->property1 = ...
		// $this->property2 = ...

		return $this->initAsSpecimenCommon();
	}

	/**
	 * 	Create an array of lines
	 *
	 * 	@return	CommonObjectLine[]|int		array of lines if OK, <0 if KO
	 */
	public function getLinesArray()
	{
		$this->lines = array();

		$objectline = new ChequeLine($this->db);
		$result = $objectline->fetchAll('ASC', 'position', 0, 0, '(fk_cheque:=:'.((int) $this->id).')');

		if (is_numeric($result)) {
			$this->setErrorsFromObject($objectline);
			return $result;
		} else {
			$this->lines = $result;
			return $this->lines;
		}
	}

	/**
	 *  Returns the reference to the following non used object depending on the active numbering module.
	 *
	 *  @return	string      		Object free reference
	 */
	public function getNextNumRef()
	{
		global $langs, $conf;
		$langs->load("gestioncheques@gestioncheques");

		if (!getDolGlobalString('GESTIONCHEQUES_MYOBJECT_ADDON')) {
			$conf->global->GESTIONCHEQUES_MYOBJECT_ADDON = 'mod_cheque_standard';
		}

		if (getDolGlobalString('GESTIONCHEQUES_MYOBJECT_ADDON')) {
			$mybool = false;

			$file = getDolGlobalString('GESTIONCHEQUES_MYOBJECT_ADDON').".php";
			$classname = getDolGlobalString('GESTIONCHEQUES_MYOBJECT_ADDON');

			// Include file with class
			$dirmodels = array_merge(array('/'), (array) $conf->modules_parts['models']);
			foreach ($dirmodels as $reldir) {
				$dir = dol_buildpath($reldir."core/modules/gestioncheques/");

				// Load file with numbering class (if found)
				$mybool = $mybool || @include_once $dir.$file;
			}

			if (!$mybool) {
				dol_print_error(null, "Failed to include file ".$file);
				return '';
			}

			if (class_exists($classname)) {
				$obj = new $classname();
				'@phan-var-force ModeleNumRefCheque $obj';
				$numref = $obj->getNextValue($this);

				if ($numref != '' && $numref != '-1') {
					return $numref;
				} else {
					$this->error = $obj->error;
					//dol_print_error($this->db,get_class($this)."::getNextNumRef ".$obj->error);
					return "";
				}
			} else {
				print $langs->trans("Error")." ".$langs->trans("ClassNotFound").' '.$classname;
				return "";
			}
		} else {
			print $langs->trans("ErrorNumberingModuleNotSetup", $this->element);
			return "";
		}
	}

	/**
	 *  Create a document onto disk according to template module.
	 *
	 *  @param	string		$modele			Force template to use ('' to not force)
	 *  @param	Translate	$outputlangs	object lang a utiliser pour traduction
	 *  @param	int<0,1>	$hidedetails    Hide details of lines
	 *  @param	int<0,1>	$hidedesc       Hide description
	 *  @param	int<0,1>	$hideref        Hide ref
	 *  @param	?array<string,string>  $moreparams     Array to provide more information
	 *  @return	int         				0 if KO, 1 if OK
	 */
	public function generateDocument($modele, $outputlangs, $hidedetails = 0, $hidedesc = 0, $hideref = 0, $moreparams = null)
	{
		global $langs;

		$result = 0;
		$includedocgeneration = 0;

		$langs->load("gestioncheques@gestioncheques");

		if (!dol_strlen($modele)) {
			if (!empty($this->model_pdf)) {
				$modele = $this->model_pdf;
			} else {
				$modele = getDolGlobalString('MYOBJECT_ADDON_PDF', 'standard_cheque');
			}
		}

		$modelpath = "core/modules/gestioncheques/doc/";

		if ($includedocgeneration && !empty($modele)) {
			$result = $this->commonGenerateDocument($modelpath, $modele, $outputlangs, $hidedetails, $hidedesc, $hideref, $moreparams);
		}

		return $result;
	}

	/**
	 * Return validation test result for a field.
	 * Need MAIN_ACTIVATE_VALIDATION_RESULT to be called.
	 *
	 * @param   array<string,array{type:string,label:string,enabled:int<0,2>|string,position:int,notnull?:int,visible:int<-2,5>|string,noteditable?:int<0,1>,default?:int<0,1>|string,index?:int,foreignkey?:string,searchall?:int<0,1>,isameasure?:int<0,1>,css?:string,csslist?:string,help?:string,showoncombobox?:int<0,2>,disabled?:int<0,1>,arrayofkeyval?:array<int|string,string>,comment?:string,validate?:int<0,1>}>  $fields Array of properties of field to show
	 * @param	string  $fieldKey            Key of attribute
	 * @param	string  $fieldValue          value of attribute
	 * @return	bool 						Return false if fail, true on success, set $this->error for error message
	 */
	public function validateField($fields, $fieldKey, $fieldValue)
	{
		// Add your own validation rules here.
		// ...

		return parent::validateField($fields, $fieldKey, $fieldValue);
	}

	/**
	 * Action executed by scheduler
	 * CAN BE A CRON TASK. In such a case, parameters come from the schedule job setup field 'Parameters'
	 * Use public function doScheduledJob($param1, $param2, ...) to get parameters
	 *
	 * @return	int			0 if OK, <>0 if KO (this function is used also by cron so only 0 is OK)
	 */
	public function doScheduledJob()
	{
		//global $conf, $langs;

		//$conf->global->SYSLOG_FILE = 'DOL_DATA_ROOT/dolibarr_mydedicatedlogfile.log';

		$error = 0;
		$this->output = '';
		$this->error = '';

		dol_syslog(__METHOD__." start", LOG_INFO);

		$now = dol_now();

		$this->db->begin();

		// ...

		$this->db->commit();

		dol_syslog(__METHOD__." end", LOG_INFO);

		return $error;
	}
}


require_once DOL_DOCUMENT_ROOT.'/core/class/commonobjectline.class.php';

/**
 * Class ChequeLine. You can also remove this and generate a CRUD class for lines objects.
 */
class ChequeLine extends CommonObjectLine
{
	// To complete with content of an object ChequeLine
	// We should have a field rowid, fk_cheque and position

	/**
	 * To overload
	 * @see CommonObjectLine
	 */
	public $parent_element = '';		// Example: '' or 'cheque'

	/**
	 * To overload
	 * @see CommonObjectLine
	 */
	public $fk_parent_attribute = '';	// Example: '' or 'fk_cheque'

	/**
	 * @var int<0,1>	Does object support extrafields ? 0=No, 1=Yes
	 */
	public $isextrafieldmanaged = 0;

	/**
	 * @var int<0,1>|string|null  	Does this object support multicompany module ?
	 * 								0=No test on entity, 1=Test with field entity in local table, 'field@table'=Test entity into the field@table (example 'fk_soc@societe')
	 */
	public $ismultientitymanaged = 0;


	/**
	 * Constructor
	 *
	 * @param	DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}
}