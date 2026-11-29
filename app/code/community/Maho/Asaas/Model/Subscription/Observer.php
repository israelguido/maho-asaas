<?php

class Maho_Asaas_Model_Subscription_Observer
{
    public function afterOrder($observer): void
    {
        $order = $observer->getEvent()->getOrder();
        if (!$order || !$order->getId() || !$order->getPayment() || $order->getPayment()->getMethod() !== 'maho_asaas_subscription') return;
        try {
            (new Maho_Asaas_Model_Method_Subscription())->createAfterOrder($order);
        } catch (Throwable $e) {
            Mage::log('Não foi possível concluir a criação da assinatura Asaas. Verifique a operação antes de tentar novamente.', Mage::LOG_ERROR, 'maho-asaas.log');
            try {
                Mage::getModel('sales/order_status_history')->setParentId($order->getId())->setStatus($order->getStatus())->setComment('Assinatura Asaas pendente de verificação manual.')->save();
            } catch (Throwable $ignored) {
                Mage::log('Não foi possível registrar a pendência da assinatura Asaas.', Mage::LOG_ERROR, 'maho-asaas.log');
            }
        }
    }
}
