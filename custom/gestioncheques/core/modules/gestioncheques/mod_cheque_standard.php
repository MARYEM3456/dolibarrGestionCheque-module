<?php 
require_once '/var/www/html/dolibarr/custom/gestioncheques/core/modules/gestioncheques/modules_cheque.php';

class mod_cheque_standard extends ModeleNumRefCheque
{
   public $name = 'Standard';
   public function info($langs)
   {
      return $langs->trans('ChequeNumberingStandardDesc');
   }
   public function getExample()
   {
      return 'CHQ2601-0001';
   }
   public function getNextValue($objsoc, $object)
   {
      global $db;

      $prefix = 'CHQ';
      $yymm = dol_print_date(dol_now(), '%y%m');

      $sql = "SELECT MAX(CAST(SUBSTRING(ref, 9) AS SIGNED)) as max_num";
      $sql .= " FROM ".MAIN_DB_PREFIX."gestioncheques_cheque";
      $sql .= " WHERE ref LIKE '".$db->escape($prefix.$yymm)."-%'";

      $resql = $db->query($sql);
      $num = 1;
      if ($resql) {
         $obj = $db->fetch_object($resql);
         if (!empty($obj->max_num)) {
            $num = $obj->max_num + 1;
         }
      }

      return $prefix.$yymm.'-'.sprintf('%04d', $num);
   }
}
