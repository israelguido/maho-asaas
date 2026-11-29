<?php

class Maho_Asaas_CardController extends Mage_Core_Controller_Front_Action
{
    #[Maho\Config\Route('/maho_asaas/card/tokenize', name: 'maho.asaas.card.tokenize', methods: ['POST'])]
    public function tokenizeAction(): void
    {
        $this->getResponse()->setHeader('Content-Type', 'application/json', true)->setHeader('Cache-Control', 'no-store', true);
        $request = $this->getRequest();
        if (!$request->isSecure() || !$this->_validateFormKey()) {
            $this->respond(403, false);
            return;
        }
        $quote = Mage::getSingleton('checkout/session')->getQuote();
        $storeId = $quote->getStoreId();
        $ip = (string) $request->getClientIp();
        $count = (string) $request->getPost('installments', '');
        $max = (int) Mage::getStoreConfig('payment/maho_asaas_cc/max_installments', $storeId);
        if (!$quote->getId() || !$quote->getIsActive() || !$quote->getItemsCount() || !Mage::getStoreConfigFlag('payment/maho_asaas_cc/active', $storeId)
            || !filter_var($ip, FILTER_VALIDATE_IP) || !preg_match('/^[1-9]\d?$/D', $count) || (int) $count > max(1, $max)) {
            $this->respond(400, false);
            return;
        }
        try {
            $resource = Mage::getSingleton('core/resource');
            $connection = $resource->getConnection('core_write');
            $limiter = new Maho_Asaas_Model_Card_RateLimit($connection, $resource->getTableName('maho_asaas_card_attempt'), (string) Mage::getConfig()->getNode('global/crypt/key'));
            if (!$limiter->attempt($ip, (string) Mage::getSingleton('core/session')->getSessionId(), (string) $quote->getId())) {
                $this->getResponse()->setHeader('Retry-After', '3600', true);
                $this->respond(429, false);
                return;
            }
        } catch (Throwable $ignored) {
            $this->respond(503, false);
            return;
        }
        $lock = 'maho_asaas_quote_' . substr(hash('sha256', Mage::getBaseUrl() . '|' . $quote->getId()), 0, 35);
        if ((int) $connection->fetchOne('SELECT GET_LOCK(?, 10)', [$lock]) !== 1) {
            $this->respond(409, false);
            return;
        }
        try {
            $quote = Mage::getModel('sales/quote')->load($quote->getId());
            if (!$quote->getId() || !$quote->getIsActive() || !$quote->getItemsCount()) {
                $this->respond(409, false);
                return;
            }
            $payment = $quote->getPayment();
            $payment->unsAdditionalInformation('asaas_card_token_enc');
            $payment->unsAdditionalInformation('asaas_card_confirmation_hash');
            $payment->unsAdditionalInformation('asaas_customer_id');
            $payment->save();
            $address = $quote->getBillingAddress();
            $document = preg_replace('/\D/', '', (string) $request->getPost('document', ''));
            $reference = 'quote-' . substr(hash('sha256', Mage::getBaseUrl() . '|' . $storeId . '|' . $quote->getId()), 0, 32);
            $result = (new Maho_Asaas_Model_Card_Tokenization())->tokenize(Mage::helper('maho_asaas')->apiClient($storeId), [
                'name' => trim((string) $address->getFirstname() . ' ' . (string) $address->getLastname()),
                'cpfCnpj' => $document,
                'email' => (string) ($quote->getCustomerEmail() ?: $address->getEmail()),
                'phone' => preg_replace('/\D/', '', (string) $address->getTelephone()),
                'postalCode' => preg_replace('/\D/', '', (string) $address->getPostcode()),
                'address' => (string) $address->getStreet(1),
                'addressNumber' => (string) $address->getStreet(2),
                'province' => (string) $address->getStreet(3),
                'reference' => $reference,
            ], [
                'holderName' => (string) $request->getPost('holderName', ''),
                'number' => (string) $request->getPost('number', ''),
                'expiryMonth' => (string) $request->getPost('expiryMonth', ''),
                'expiryYear' => (string) $request->getPost('expiryYear', ''),
                'ccv' => (string) $request->getPost('ccv', ''),
            ], $ip);
            $payment->setAdditionalInformation('asaas_customer_id', $result['customer']);
            $payment->setAdditionalInformation('asaas_card_token_enc', Mage::helper('core')->encrypt($result['token']));
            $payment->setAdditionalInformation('asaas_doc_number', $document);
            $payment->setAdditionalInformation('asaas_installment_count', (int) $count);
            $payment->setAdditionalInformation('asaas_remote_ip', $ip);
            $confirmation = bin2hex(random_bytes(32));
            $payment->setAdditionalInformation('asaas_card_confirmation_hash', hash('sha256', $confirmation));
            $payment->save();
            $this->respond(200, true, $confirmation);
        } catch (Throwable $ignored) {
            $this->respond(400, false);
        } finally {
            $connection->fetchOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function respond(int $status, bool $success, ?string $confirmation = null): void
    {
        $this->getResponse()->setHttpResponseCode($status)->setBody(json_encode(['success' => $success, 'confirmation' => $confirmation]));
    }
}
