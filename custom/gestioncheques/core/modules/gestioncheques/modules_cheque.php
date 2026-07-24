<?php

abstract class ModeleNumRefCheque
{
   public $error = '';

   abstract public function info($langs);
   abstract public function getExample();
   abstract public function getNextValue($objsoc, $object);
}
