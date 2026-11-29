<?php

class Maho_Asaas_NotificationController extends Mage_Core_Controller_Front_Action
{
    #[Maho\Config\Route('/maho_asaas/webhook', name: 'maho.asaas.notification', methods: ['POST'])]
    public function indexAction(): void
    {
        try {
            $request = $this->getRequest();
            $store = Mage::app()->getStore($request->getParam('store'));
            $encrypted = (string) Mage::getStoreConfig('payment/maho_asaas/webhook_token', $store->getId());
            $secret = $encrypted !== '' ? (string) Mage::helper('core')->decrypt($encrypted) : '';
            if (!(new Maho_Asaas_Model_Webhook_Validation())->authenticated($secret, (string) $request->getHeader('asaas-access-token'))) {
                $this->getResponse()->setHttpResponseCode(401)->setBody('unauthorized');
                return;
            }
            $raw = (string) $request->getRawBody();
            if (strlen($raw) > 1048576) throw new InvalidArgumentException('Webhook too large');
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($data) || !is_string($data['event'] ?? null) || !is_string($data['id'] ?? null)) throw new InvalidArgumentException('Invalid webhook');
            if (str_starts_with($data['event'], 'PAYMENT_')) {
                if (!is_string($data['payment']['id'] ?? null)) throw new InvalidArgumentException('Missing payment ID');
                $client = Mage::helper('maho_asaas')->apiClient($store->getId());
                (new Maho_Asaas_Model_Webhook_Processor($client))->process($data['id'], $data['payment']['id'], (int) $store->getId());
            }
            $this->getResponse()->setHttpResponseCode(200)->setBody('ok');
        } catch (InvalidArgumentException | JsonException $e) {
            $this->getResponse()->setHttpResponseCode(400)->setBody('invalid webhook');
        } catch (Throwable $e) {
            Mage::log('Asaas webhook processing failed', Mage::LOG_WARNING, 'asaas.log');
            $this->getResponse()->setHttpResponseCode(500)->setBody('retry');
        }
    }
}
