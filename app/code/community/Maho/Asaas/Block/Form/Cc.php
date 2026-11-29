<?php

class Maho_Asaas_Block_Form_Cc extends Mage_Payment_Block_Form
{
    protected function _construct()
    {
        parent::_construct();
        $this->setTemplate('maho/asaas/form/cc.phtml');
    }
}
