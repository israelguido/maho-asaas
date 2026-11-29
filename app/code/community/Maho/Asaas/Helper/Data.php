<?php

class Maho_Asaas_Helper_Data extends Mage_Core_Helper_Abstract
{
    public function environment($store = null): string
    {
        $environment = (string) Mage::getStoreConfig('payment/maho_asaas/environment', $store);
        if (!in_array($environment, ['sandbox', 'production'], true)) {
            throw new InvalidArgumentException('Invalid Asaas environment');
        }
        return $environment;
    }

    public function apiClient($store = null): Maho_Asaas_Model_Api_Client
    {
        return new Maho_Asaas_Model_Api_Client($this->apiKey($store), $this->environment($store) === 'sandbox');
    }

    public function apiKey($store = null): string
    {
        $environment = $this->environment($store);
        $value = getenv('ASAAS_' . strtoupper($environment) . '_API_KEY');
        if ($value !== false && $value !== '') return $value;
        $encrypted = (string) Mage::getStoreConfig('payment/maho_asaas/' . $environment . '_api_key', $store);
        return $encrypted !== '' ? (string) Mage::helper('core')->decrypt($encrypted) : '';
    }
}
