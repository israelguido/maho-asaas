<?php

class Maho_Asaas_Block_Form_Subscription extends Mage_Payment_Block_Form
{
    protected function _construct()
    {
        parent::_construct();
        $this->setTemplate('maho/asaas/form/subscription.phtml');
    }

    public function getTerms(): array
    {
        $quote = Mage::getSingleton('checkout/session')->getQuote();
        $cycle = (string) Mage::getStoreConfig('payment/maho_asaas_subscription/cycle', $quote->getStoreId());
        $labels = array_column((new Maho_Asaas_Model_System_Config_Source_Cycle())->toOptionArray(), 'label', 'value');
        return [
            'amount' => number_format((float) $quote->getGrandTotal(), 2, '.', ''),
            'display_amount' => Mage::helper('core')->currency((float) $quote->getGrandTotal(), true, false),
            'cycle' => $cycle,
            'cycle_label' => $labels[$cycle] ?? '',
            'date' => Mage::app()->getLocale()->utcToStore()->format('Y-m-d'),
        ];
    }
}
