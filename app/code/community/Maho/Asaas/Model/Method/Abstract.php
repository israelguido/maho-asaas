<?php

abstract class Maho_Asaas_Model_Method_Abstract extends Mage_Payment_Model_Method_Abstract
{
    protected $_isGateway = true;
    protected $_canUseInternal = false;
    protected $_isInitializeNeeded = true;
    protected $_formBlockType = 'maho_asaas/form_document';
    protected $_infoBlockType = 'maho_asaas/info';

    public function canUseForCurrency($currencyCode)
    {
        return $currencyCode === 'BRL';
    }

    public function assignData($data)
    {
        $data = $data instanceof Maho\DataObject ? $data : new Maho\DataObject($data);
        if ($data->hasData('asaas_doc_number')) {
            $this->getInfoInstance()->setAdditionalInformation('asaas_doc_number', preg_replace('/\D/', '', (string) $data->getData('asaas_doc_number')));
        }
        return $this;
    }

    public function validate()
    {
        parent::validate();
        $document = (string) $this->getInfoInstance()->getAdditionalInformation('asaas_doc_number');
        if (!Maho_Asaas_Model_Document::valid($document)) Mage::throwException('Informe um CPF ou CNPJ válido.');
        return $this;
    }

    protected function api($order): Maho_Asaas_Model_Api_Client
    {
        return Mage::helper('maho_asaas')->apiClient($order->getStoreId());
    }

    protected function customer($order): string
    {
        $reference = (string) $order->getIncrementId();
        $api = $this->api($order);
        $result = $api->request('GET', '/customers?externalReference=' . rawurlencode('order-' . $reference) . '&limit=2');
        if (($result['totalCount'] ?? 0) > 1 || count($result['data'] ?? []) > 1) throw new RuntimeException('Ambiguous Asaas customer');
        $customer = $result['data'][0] ?? null;
        $doc = preg_replace('/\D/', '', (string) $order->getPayment()->getAdditionalInformation('asaas_doc_number'));
        if ($customer && (($customer['externalReference'] ?? '') !== 'order-' . $reference || preg_replace('/\D/', '', (string) ($customer['cpfCnpj'] ?? '')) !== $doc)) throw new RuntimeException('Existing Asaas customer mismatch');
        if (!$customer) {
            $address = $order->getBillingAddress();
            $doc = (string) $order->getPayment()->getAdditionalInformation('asaas_doc_number');
            if (!Maho_Asaas_Model_Document::valid($doc)) throw new InvalidArgumentException('Invalid customer document');
            $customer = $api->request('POST', '/customers', [
                'name' => trim((string) $address->getFirstname() . ' ' . (string) $address->getLastname()),
                'cpfCnpj' => preg_replace('/\D/', '', $doc),
                'email' => (string) $order->getCustomerEmail(),
                'phone' => preg_replace('/\D/', '', (string) $address->getTelephone()),
                'postalCode' => preg_replace('/\D/', '', (string) $address->getPostcode()),
                'address' => (string) $address->getStreet(1),
                'addressNumber' => (string) $address->getStreet(2),
                'province' => (string) $address->getStreet(3),
                'externalReference' => 'order-' . $reference,
            ]);
        }
        $id = (string) ($customer['id'] ?? '');
        if (!preg_match('/^cus_[a-zA-Z0-9_]+$/D', $id)) throw new UnexpectedValueException('Invalid Asaas customer ID');
        $order->getPayment()->setAdditionalInformation('asaas_customer_id', $id);
        return $id;
    }

    protected function withOrderLock($order, callable $callback)
    {
        $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
        $quoteId = (int) $order->getQuoteId();
        if ($quoteId <= 0 || !(int) $order->getId()) throw new RuntimeException('Order has no quote');
        $quoteLock = 'maho_asaas_quote_' . substr(hash('sha256', Mage::getBaseUrl() . '|' . $quoteId), 0, 35);
        $orderLock = 'asaas_' . substr(hash('sha256', (string) $order->getIncrementId()), 0, 48);
        if ((int) $connection->fetchOne('SELECT GET_LOCK(?, 10)', [$quoteLock]) !== 1) throw new RuntimeException('Quote lock unavailable');
        try {
            $others = Mage::getResourceModel('sales/order_collection')->addFieldToFilter('quote_id', $quoteId)->addFieldToFilter('entity_id', ['neq' => (int) $order->getId()])->getSize();
            if ($others) throw new RuntimeException('Another order exists for this quote');
            if ((int) $connection->fetchOne('SELECT GET_LOCK(?, 10)', [$orderLock]) !== 1) throw new RuntimeException('Order lock unavailable');
            try { return $callback(); } finally { $connection->fetchOne('SELECT RELEASE_LOCK(?)', [$orderLock]); }
        } finally {
            $connection->fetchOne('SELECT RELEASE_LOCK(?)', [$quoteLock]);
        }
    }
}
